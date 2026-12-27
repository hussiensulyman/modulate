<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Modulate\Support\ModuleContext;
use Modulate\Support\ViolationBaseline;
use Symfony\Component\Finder\Finder;

class MoveCommand extends Command
{
    protected $signature = 'modulate:move
        {name : Module name}
        {target : Target directory path}
        {--dry-run : Preview move and rewrite changes without writing files}';

    protected $description = 'Move a module to another path and rewrite namespaces/imports.';

    public function handle(): int
    {
        $rawName = $this->argument('name');
        $rawTarget = $this->argument('target');
        $module = Str::studly(is_string($rawName) ? $rawName : '');
        $targetArgument = trim(is_string($rawTarget) ? $rawTarget : '');
        $dryRun = (bool) $this->option('dry-run');

        if ($module === '' || $targetArgument === '') {
            $this->components->error('Module name and target are required.');

            return self::FAILURE;
        }

        $context = ModuleContext::fromConfig();
        $sourcePath = $context->root().'/'.$module;
        if (! is_dir($sourcePath)) {
            $this->components->error(sprintf('Module [%s] was not found.', $module));

            return self::FAILURE;
        }

        $targetPath = $this->normalizeTargetPath($targetArgument, $module);
        if (is_dir($targetPath)) {
            $this->components->error('Target path already exists.');

            return self::FAILURE;
        }

        if (! $dryRun && ! $this->confirm('This will move the module and rewrite namespaces/imports. Continue?', false)) {
            $this->components->warn('Aborted. Use --dry-run to preview changes first.');

            return self::FAILURE;
        }

        $basePrefix = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $oldNamespace = $context->moduleNamespace($module);
        $newNamespace = $this->namespaceFromPath($targetPath);
        $oldRelPath = ltrim(str_replace($basePrefix, '', str_replace('\\', '/', $sourcePath)), '/');
        $newRelPath = ltrim(str_replace($basePrefix, '', str_replace('\\', '/', $targetPath)), '/');

        $patterns = $this->replacementPatterns($oldNamespace, $newNamespace, $oldRelPath, $newRelPath);
        $rewriteFiles = $this->filesNeedingRewrite($patterns);

        $this->components->info(sprintf('Files to rewrite: %d', count($rewriteFiles)));
        foreach ($rewriteFiles as $path) {
            $this->line('- '.str_replace($basePrefix, '', str_replace('\\', '/', $path)));
        }

        $this->line(sprintf('- move %s -> %s', $sourcePath, $targetPath));

        $normalizedTargetParent = rtrim(ModuleContext::normalizePath(dirname($targetPath)), '/');
        $normalizedRoot = rtrim($context->root(), '/');
        $movesOutsideRoot = $normalizedTargetParent !== $normalizedRoot;

        if ($dryRun) {
            if ($movesOutsideRoot) {
                $this->components->warn(sprintf('Note: destination is outside auto-discovery root (%s). Add %s\\%sServiceProvider::class to config/modulate.php providers.', $normalizedRoot, $newNamespace, $module));
            }
            if (is_file(base_path(ViolationBaseline::DEFAULT_FILENAME))) {
                $this->components->warn('Note: modulate-baseline.json exists — regenerate or update its paths after moving.');
            }
            $this->components->info('Dry-run complete. No changes were applied.');

            return self::SUCCESS;
        }

        $filesystem = new Filesystem;
        $filesystem->ensureDirectoryExists(dirname($targetPath));

        if (! $filesystem->moveDirectory($sourcePath, $targetPath)) {
            $this->components->error('Unable to move module directory.');

            return self::FAILURE;
        }

        $normalizedSource = rtrim(ModuleContext::normalizePath($sourcePath), '/').'/';
        $normalizedTarget = rtrim(ModuleContext::normalizePath($targetPath), '/');
        $remappedFiles = array_map(static function (string $path) use ($normalizedSource, $normalizedTarget): string {
            $norm = ModuleContext::normalizePath($path);
            if (str_starts_with($norm, $normalizedSource)) {
                return $normalizedTarget.'/'.substr($norm, strlen($normalizedSource));
            }

            return $path;
        }, $rewriteFiles);

        $this->applyRewritesWithRollback($remappedFiles, $patterns, $filesystem);

        if ($movesOutsideRoot) {
            $this->components->warn(sprintf('Moved outside auto-discovery root. Register %s\\%sServiceProvider::class in config/modulate.php providers.', $newNamespace, $module));
        }
        if (is_file(base_path(ViolationBaseline::DEFAULT_FILENAME))) {
            $this->components->warn('Note: modulate-baseline.json exists — review or regenerate it after moving.');
        }

        $this->components->info(sprintf('Module [%s] moved to [%s].', $module, $targetPath));

        return self::SUCCESS;
    }

    /**
     * Build boundary-safe regex replacement pairs so moving `Order` never corrupts `OrderItem`.
     *
     * @return array<string, string>
     */
    private function replacementPatterns(string $oldNamespace, string $newNamespace, string $oldRelPath, string $newRelPath): array
    {
        $patterns = [];

        if ($oldNamespace !== $newNamespace) {
            $patterns['/(?<![A-Za-z0-9_])'.preg_quote($oldNamespace, '/').'(?=[\\\\;:\s\)\],\'"]|$)/'] = $newNamespace;
        }

        if ($oldRelPath !== $newRelPath && $oldRelPath !== '') {
            $patterns['/(?<![A-Za-z0-9_\/\-])'.preg_quote(str_replace('\\', '/', $oldRelPath), '/').'(?=[\/\'"]|$)/'] = str_replace('\\', '/', $newRelPath);
        }

        return $patterns;
    }

    /**
     * @param  array<string, string>  $patterns
     * @return array<int, string>
     */
    private function filesNeedingRewrite(array $patterns): array
    {
        if ($patterns === []) {
            return [];
        }

        $paths = [];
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

            foreach ($patterns as $regex => $replace) {
                if (preg_match($regex, $content) === 1) {
                    $paths[] = $path;
                    break;
                }
            }
        }

        return array_values(array_unique($paths));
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

    private function normalizeTargetPath(string $target, string $module): string
    {
        $path = $this->isAbsolutePath($target) ? $target : base_path($target);
        $trimmed = rtrim($path, DIRECTORY_SEPARATOR);

        if (basename($trimmed) !== $module) {
            $trimmed .= DIRECTORY_SEPARATOR.$module;
        }

        return $trimmed;
    }

    private function namespaceFromPath(string $absolutePath): string
    {
        $normalized = rtrim(str_replace('\\', '/', $absolutePath), '/');

        $psr4 = $this->composerPsr4Mappings();
        $bestNamespace = null;
        $bestLength = -1;

        foreach ($psr4 as $namespacePrefix => $dirPath) {
            $normalizedDir = rtrim(str_replace('\\', '/', $dirPath), '/');
            if ($normalizedDir === '') {
                continue;
            }

            if ($normalized === $normalizedDir || str_starts_with($normalized, $normalizedDir.'/')) {
                $length = strlen($normalizedDir);
                if ($length > $bestLength) {
                    $bestLength = $length;
                    $relative = trim(substr($normalized, $length), '/');
                    $prefix = trim($namespacePrefix, '\\');
                    $suffix = $relative === '' ? '' : '\\'.str_replace('/', '\\', $relative);
                    $bestNamespace = $prefix.$suffix;
                }
            }
        }

        if ($bestNamespace !== null && $bestNamespace !== '') {
            return $bestNamespace;
        }

        $appRoot = rtrim(str_replace('\\', '/', app_path()), '/');

        if (str_starts_with($normalized, $appRoot.'/')) {
            $relative = trim(substr($normalized, strlen($appRoot)), '/');

            return 'App'.($relative === '' ? '' : '\\'.str_replace('/', '\\', $relative));
        }

        return ModuleContext::fromConfig()->moduleNamespace(Str::studly(basename($absolutePath)));
    }

    /**
     * @return array<string, string>
     */
    private function composerPsr4Mappings(): array
    {
        $composerPath = base_path('composer.json');
        if (! is_file($composerPath)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($composerPath), true);
        if (! is_array($decoded)) {
            return [];
        }

        $mappings = [];
        foreach (['autoload', 'autoload-dev'] as $section) {
            $psr4 = $decoded[$section]['psr-4'] ?? null;
            if (! is_array($psr4)) {
                continue;
            }

            foreach ($psr4 as $namespace => $paths) {
                $pathList = is_array($paths) ? $paths : [$paths];
                foreach ($pathList as $relativePath) {
                    if (! is_string($relativePath) || $relativePath === '') {
                        continue;
                    }

                    $mappings[(string) $namespace] = base_path(trim($relativePath, '/\\'));
                }
            }
        }

        return $mappings;
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1;
    }
}
