<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Modulate\Support\ModuleContext;
use Modulate\Support\ViolationBaseline;
use Symfony\Component\Finder\Finder;

class RenameCommand extends Command
{
    protected $signature = 'modulate:rename
        {from : Existing module name}
        {to : New module name}
        {--dry-run : Preview all changes without writing files}';

    protected $description = 'Rename a module and rewrite namespaces/imports across app files.';

    public function handle(): int
    {
        $rawFrom = $this->argument('from');
        $rawTo = $this->argument('to');
        $from = Str::studly(is_string($rawFrom) ? $rawFrom : '');
        $to = Str::studly(is_string($rawTo) ? $rawTo : '');
        $dryRun = (bool) $this->option('dry-run');

        if ($from === '' || $to === '' || $from === $to) {
            $this->components->error('Provide different non-empty source and target module names.');

            return self::FAILURE;
        }

        $sourcePath = $this->modulesRoot().'/'.$from;
        $targetPath = $this->modulesRoot().'/'.$to;

        if (! is_dir($sourcePath)) {
            $this->components->error(sprintf('Module [%s] was not found.', $from));

            return self::FAILURE;
        }

        if (is_dir($targetPath)) {
            $this->components->error(sprintf('Target module [%s] already exists.', $to));

            return self::FAILURE;
        }

        if (! $dryRun && ! $this->confirm('This will rename module files and rewrite imports. Continue?', false)) {
            $this->components->warn('Aborted. Use --dry-run to preview changes first.');

            return self::FAILURE;
        }

        $patterns = $this->replacementPatterns($from, $to);
        $filesToRewrite = $this->filesNeedingRewrite($patterns);

        $basePrefix = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $this->components->info(sprintf('Files to rewrite: %d', count($filesToRewrite)));
        foreach ($filesToRewrite as $path) {
            $this->line('- '.str_replace($basePrefix, '', str_replace('\\', '/', $path)));
        }

        if ($dryRun) {
            $this->line(sprintf('- would move %s -> %s', $sourcePath, $targetPath));
            if (is_file(base_path(ViolationBaseline::DEFAULT_FILENAME))) {
                $this->components->warn('Note: modulate-baseline.json exists — regenerate or update its paths after renaming.');
            }
            $this->components->info('Dry-run complete. No changes were applied.');

            return self::SUCCESS;
        }

        $filesystem = new Filesystem;
        if (! $filesystem->moveDirectory($sourcePath, $targetPath)) {
            $this->components->error('Unable to move renamed module directory.');

            return self::FAILURE;
        }

        $oldProvider = $targetPath.'/'.$from.'ServiceProvider.php';
        $newProvider = $targetPath.'/'.$to.'ServiceProvider.php';
        if (is_file($oldProvider)) {
            $filesystem->move($oldProvider, $newProvider);
        }

        $normalizedSource = rtrim(ModuleContext::normalizePath($sourcePath), '/').'/';
        $normalizedTarget = rtrim(ModuleContext::normalizePath($targetPath), '/');
        $remappedFiles = array_map(static function (string $path) use ($normalizedSource, $normalizedTarget, $from, $to): string {
            $norm = ModuleContext::normalizePath($path);
            if (str_starts_with($norm, $normalizedSource)) {
                $relative = substr($norm, strlen($normalizedSource));
                if ($relative === $from.'ServiceProvider.php') {
                    $relative = $to.'ServiceProvider.php';
                }

                return $normalizedTarget.'/'.$relative;
            }

            return $path;
        }, $filesToRewrite);

        $this->applyRewritesWithRollback($remappedFiles, $patterns, $filesystem);

        if (is_file(base_path(ViolationBaseline::DEFAULT_FILENAME))) {
            $this->components->warn('Note: modulate-baseline.json exists — review or regenerate it after renaming.');
        }

        $this->components->info(sprintf('Module [%s] renamed to [%s].', $from, $to));

        return self::SUCCESS;
    }

    /**
     * Build boundary-safe regex replacement pairs so renaming `Order` never corrupts `OrderItem`.
     *
     * @return array<string, string>
     */
    private function replacementPatterns(string $from, string $to): array
    {
        $oldNamespace = $this->moduleNamespace($from);
        $newNamespace = $this->moduleNamespace($to);
        $modulesDir = trim((string) config('modulate.path', 'Modules'), '/\\');
        $oldPath = str_replace('\\', '/', $modulesDir).'/'.$from;
        $newPath = str_replace('\\', '/', $modulesDir).'/'.$to;

        return [
            '/(?<![A-Za-z0-9_])'.preg_quote($oldNamespace, '/').'(?=[\\\\;:\s\)\],\'"]|$)/' => $newNamespace,
            '/(?<![A-Za-z0-9_\/\-])'.preg_quote($oldPath, '/').'(?=[\/\'"]|$)/' => $newPath,
            '/\b'.preg_quote($from.'ServiceProvider', '/').'\b/' => $to.'ServiceProvider',
        ];
    }

    /**
     * @param  array<string, string>  $patterns
     * @return array<int, string>
     */
    private function filesNeedingRewrite(array $patterns): array
    {
        $files = [];
        $searchRoots = $this->searchDirectories();

        if ($searchRoots === []) {
            return [];
        }

        $finder = (new Finder)
            ->files()
            ->name('*.php')
            ->in($searchRoots);

        foreach ($finder as $file) {
            $path = $file->getRealPath() ?: $file->getPathname();
            $content = $file->getContents();

            foreach ($patterns as $regex => $replacement) {
                if (preg_match($regex, $content) === 1) {
                    $files[] = $path;
                    break;
                }
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * @return array<int, string>
     */
    private function searchDirectories(): array
    {
        $candidates = [
            app_path(),
            ModuleContext::fromConfig()->root(),
            config_path(),
            base_path('routes'),
            base_path('tests'),
            database_path(),
        ];

        return array_values(array_unique(array_filter($candidates, static fn (string $dir): bool => $dir !== '' && is_dir($dir))));
    }

    /**
     * @param  array<int, string>  $files
     * @param  array<string, string>  $patterns
     */
    private function applyRewritesWithRollback(array $files, array $patterns, Filesystem $filesystem): void
    {
        $backups = [];

        try {
            foreach ($files as $path) {
                if (! is_file($path)) {
                    continue;
                }

                $content = (string) $filesystem->get($path);
                $updated = $content;

                foreach ($patterns as $regex => $replacement) {
                    $updated = preg_replace_callback($regex, static fn (): string => $replacement, $updated) ?? $updated;
                }

                if ($updated !== $content) {
                    $backups[$path] = $content;
                    $filesystem->put($path, $updated);
                }
            }
        } catch (\Throwable $error) {
            foreach ($backups as $path => $original) {
                $filesystem->put($path, $original);
            }

            throw $error;
        }
    }

    private function modulesRoot(): string
    {
        return ModuleContext::fromConfig()->root();
    }

    private function moduleNamespace(string $moduleName): string
    {
        return ModuleContext::fromConfig()->moduleNamespace($moduleName);
    }
}
