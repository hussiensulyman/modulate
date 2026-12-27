<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Modulate\Support\CompatibilityScanner;

class DoctorCommand extends Command
{
    protected $signature = 'modulate:doctor
        {--compatibility= : Path to compatibility JSON or markdown file}
        {--installed= : Comma-separated installed package list override}
        {--all : Scan all transitive Composer packages instead of direct composer.json dependencies}
        {--strict : Also fail when unknown packages are detected}
        {--json : Output machine-readable JSON}';

    protected $description = 'Scan installed Composer packages and report Modulate compatibility guidance.';

    public function handle(): int
    {
        $installed = $this->resolveInstalledPackages();
        $compatibilityPath = $this->resolveCompatibilityPath();

        if (! is_file($compatibilityPath)) {
            $this->components->error(sprintf('Compatibility file not found: %s', $compatibilityPath));

            return self::FAILURE;
        }

        $raw = (string) file_get_contents($compatibilityPath);
        $scanner = new CompatibilityScanner($this);
        $compatibility = str_ends_with(strtolower($compatibilityPath), '.json')
            ? $scanner->parseCompatibilityJson($raw)
            : $scanner->parseCompatibilityList($raw);
        $results = $scanner->checkInstalledPackages($installed, $compatibility);

        if ($results === []) {
            $this->components->warn('No installed packages detected to scan.');

            return self::SUCCESS;
        }

        $warnings = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'needs-setup'));
        $unknown = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'unknown'));
        $strict = (bool) $this->option('strict');
        $exitCode = ($warnings > 0 || ($strict && $unknown > 0))
            ? self::FAILURE
            : self::SUCCESS;

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $exitCode;
        }

        $scanner->renderTable($results);

        if ($warnings > 0 || $unknown > 0) {
            $this->components->warn(sprintf(
                'Doctor found %d warning(s) and %d unknown package(s).',
                $warnings,
                $unknown
            ));
        } else {
            $this->components->info('Doctor scan complete: all scanned packages are compatible.');
        }

        return $exitCode;
    }

    /**
     * @return array<int, string>
     */
    private function resolveInstalledPackages(): array
    {
        $override = $this->option('installed');

        if (! is_string($override) && ! is_array($override)) {
            $rawOption = $this->input->getParameterOption('--installed', null, true);
            if (is_string($rawOption) || is_array($rawOption)) {
                $override = $rawOption;
            }
        }

        if (is_array($override)) {
            $override = implode(',', array_filter($override, static fn (mixed $value): bool => is_string($value)));
        }

        if (is_string($override)) {
            if (trim($override) === '') {
                return [];
            }

            return array_values(array_unique(array_filter(array_map(
                static fn (string $package): string => strtolower(trim($package)),
                explode(',', $override)
            ))));
        }

        // Default to direct require dependencies from composer.json to avoid flooding output with 100+ transitive deps.
        if (! (bool) $this->option('all')) {
            $direct = $this->directComposerDependencies();
            if ($direct !== []) {
                return $direct;
            }
        }

        if (class_exists(InstalledVersions::class)) {
            /** @var array<int, string> $packages */
            $packages = InstalledVersions::getInstalledPackages();

            return array_values(array_unique(array_map('strtolower', $packages)));
        }

        $output = shell_exec('composer show --format=json 2>/dev/null');
        if (! is_string($output) || trim($output) === '') {
            return [];
        }

        $decoded = json_decode($output, true);
        if (! is_array($decoded) || ! isset($decoded['installed']) || ! is_array($decoded['installed'])) {
            return [];
        }

        $packages = [];

        foreach ($decoded['installed'] as $item) {
            if (! is_array($item) || ! isset($item['name']) || ! is_string($item['name'])) {
                continue;
            }

            $packages[] = strtolower($item['name']);
        }

        return array_values(array_unique($packages));
    }

    /**
     * @return array<int, string>
     */
    private function directComposerDependencies(): array
    {
        $composerPath = base_path('composer.json');
        if (! is_file($composerPath)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($composerPath), true);
        if (! is_array($decoded) || ! isset($decoded['require']) || ! is_array($decoded['require'])) {
            return [];
        }

        $packages = [];
        foreach (array_keys($decoded['require']) as $package) {
            if (! is_string($package)) {
                continue;
            }

            $normalized = strtolower(trim($package));
            if ($normalized === '' || $normalized === 'php' || str_starts_with($normalized, 'ext-') || str_starts_with($normalized, 'lib-')) {
                continue;
            }

            $packages[] = $normalized;
        }

        return array_values(array_unique($packages));
    }

    private function resolveCompatibilityPath(): string
    {
        $option = $this->option('compatibility');

        if (is_string($option) && trim($option) !== '') {
            return $option;
        }

        $projectJson = base_path('resources/compatibility.json');
        if (is_file($projectJson)) {
            return $projectJson;
        }

        $bundledJson = dirname(__DIR__, 2).'/resources/compatibility.json';
        if (is_file($bundledJson)) {
            return $bundledJson;
        }

        $projectPath = base_path('docs/compatibility.md');
        if (is_file($projectPath)) {
            return $projectPath;
        }

        return dirname(__DIR__, 2).'/docs/compatibility.md';
    }
}
