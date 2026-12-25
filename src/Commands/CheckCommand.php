<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Support\ModuleContext;
use Modulate\Support\ViolationBaseline;
use Modulate\Support\ViolationScanner;

class CheckCommand extends Command
{
    protected $signature = 'modulate:check
        {--ci : Emit GitHub Actions annotations alongside table output}
        {--use-ast : Enable AST-based scanning when available}
        {--json : Output machine-readable JSON for IDEs and tooling}
        {--format=table : Output format: table, json, sarif}
        {--generate-baseline : Save current violations to modulate-baseline.json}
        {--baseline= : Path to a baseline JSON file (auto-loads modulate-baseline.json if present)}
        {--no-baseline : Ignore any existing baseline file}';

    protected $description = 'Scan modules for architecture and coupling violations.';

    public function handle(): int
    {
        $this->applyEnvConfigOverride();

        if ((bool) $this->option('use-ast')) {
            config()->set('modulate.use_ast', true);
        }

        $format = (bool) $this->option('json')
            ? 'json'
            : strtolower((string) ($this->option('format') ?: 'table'));

        if (! in_array($format, ['table', 'json', 'sarif'], true)) {
            $this->components->error(sprintf('Invalid format [%s]. Allowed: table, json, sarif.', $format));

            return self::FAILURE;
        }

        $configuration = config('modulate.check_violations', true);

        if ($configuration === false) {
            if ($format === 'json') {
                $this->line((string) json_encode(['violations' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::SUCCESS;
            }

            if ($format === 'sarif') {
                $this->line($this->renderSarif([]));

                return self::SUCCESS;
            }

            $this->components->info('Violation checks are disabled by config: modulate.check_violations=false.');

            return self::SUCCESS;
        }

        $scanner = new ViolationScanner;
        $violations = $scanner->scan();
        $metadata = $scanner->lastScanMetadata();

        if (! $metadata['root_exists'] && $metadata['is_custom_path']) {
            $errorMessage = sprintf(
                'Configured modules path [%s] does not exist.',
                $metadata['root']
            );

            if ($format === 'json') {
                $this->line((string) json_encode(['violations' => [], 'error' => $errorMessage], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::FAILURE;
            }

            if ($format === 'sarif') {
                $this->line($this->renderSarif([]));
                $this->components->error($errorMessage);

                return self::FAILURE;
            }

            $this->components->error($errorMessage);

            return self::FAILURE;
        }

        if ($format === 'table' && $this->getOutput()->isVerbose()) {
            $this->renderScanMetadata($metadata);
        }

        if ($metadata['modules_count'] > 0 && $metadata['files_scanned'] > 0 && $metadata['matched_namespace_files'] === 0) {
            $diagnostic = sprintf(
                'Scanned %d PHP file(s) across %d module(s) under [%s], but none matched configured namespace [%s]. Verify modulate.namespace and modulate.path in config/modulate.php.',
                $metadata['files_scanned'],
                $metadata['modules_count'],
                $metadata['root'],
                $metadata['namespace']
            );

            if ($format === 'json') {
                $this->line((string) json_encode(['violations' => [], 'error' => $diagnostic], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::FAILURE;
            }

            if ($format === 'sarif') {
                $this->line($this->renderSarif([]));
                $this->components->error($diagnostic);

                return self::FAILURE;
            }

            $this->components->error($diagnostic);

            return self::FAILURE;
        }

        $normalized = array_map(function (array $violation): array {
            return [
                'type' => $violation['type'],
                'file' => $this->toRelativePath($violation['file']),
                'line' => (int) $violation['line'],
                'column' => (int) $violation['column'],
                'message' => $violation['message'],
                'fix' => $violation['fix'],
            ];
        }, $violations);

        $baselineHelper = new ViolationBaseline;
        $baselineOption = $this->option('baseline');
        $explicitBaseline = is_string($baselineOption) && trim($baselineOption) !== '' ? trim($baselineOption) : null;
        $baselinePath = $this->resolveBaselinePath($explicitBaseline);

        if ((bool) $this->option('generate-baseline')) {
            $saved = $baselineHelper->write($normalized, $baselinePath);
            $relativeBaseline = $this->toRelativePath($baselinePath);
            $this->components->info(sprintf('Saved %d violation(s) to baseline [%s].', $saved, $relativeBaseline));

            return self::SUCCESS;
        }

        $suppressedCount = 0;
        if (! (bool) $this->option('no-baseline')) {
            if ($explicitBaseline !== null && ! is_file($baselinePath)) {
                $this->components->error(sprintf('Baseline file not found: %s', $explicitBaseline));

                return self::FAILURE;
            }

            if (is_file($baselinePath)) {
                $filtered = $baselineHelper->filter($normalized, $baselinePath);
                $normalized = $filtered['violations'];
                $suppressedCount = $filtered['suppressed'];
            }
        }

        $heuristicWarnings = array_map(function (array $warning): array {
            $warning['file'] = $this->toRelativePath($warning['file']);

            return $warning;
        }, $metadata['heuristic_warnings']);

        if ($format === 'json') {
            $payload = ['violations' => $normalized];
            if ($heuristicWarnings !== []) {
                $payload['warnings'] = $heuristicWarnings;
            }

            $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $normalized === [] ? self::SUCCESS : self::FAILURE;
        }

        if ($format === 'sarif') {
            $this->line($this->renderSarif($normalized));

            return $normalized === [] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($heuristicWarnings as $warning) {
            $this->components->warn(sprintf('%s (%s:%d)', $warning['message'], $warning['file'], $warning['line']));
        }

        if ($normalized === []) {
            if ($suppressedCount > 0) {
                $this->components->info(sprintf('No new violations detected (%d baselined violation(s) suppressed).', $suppressedCount));
            } else {
                $this->components->info('No violations detected.');
            }

            return self::SUCCESS;
        }

        if ((bool) $this->option('ci')) {
            foreach ($normalized as $violation) {
                $this->line(sprintf(
                    '::error file=%s,line=%d,col=%d::[%s] %s',
                    $violation['file'],
                    $violation['line'],
                    $violation['column'],
                    $violation['type'],
                    $violation['message']
                ));
            }
        }

        $rows = array_map(static function (array $violation): array {
            return [
                $violation['type'],
                $violation['file'],
                (string) $violation['line'],
                $violation['message'],
            ];
        }, $normalized);

        $this->table(['Type', 'File', 'Line', 'Message'], $rows);

        if ($suppressedCount > 0) {
            $this->line(sprintf('Suppressed %d baselined violation(s).', $suppressedCount));
        }

        $this->components->error(sprintf('Found %d violation(s).', count($normalized)));

        return self::FAILURE;
    }

    private function toRelativePath(string $path): string
    {
        $normalizedPath = ModuleContext::normalizePath($path);
        $normalizedBase = rtrim(ModuleContext::normalizePath(base_path()), '/').'/';

        return str_starts_with($normalizedPath, $normalizedBase)
            ? substr($normalizedPath, strlen($normalizedBase))
            : $normalizedPath;
    }

    private function resolveBaselinePath(?string $explicit): string
    {
        if ($explicit === null) {
            return base_path(ViolationBaseline::DEFAULT_FILENAME);
        }

        if (str_starts_with($explicit, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $explicit) === 1) {
            return $explicit;
        }

        return base_path($explicit);
    }

    /**
     * @param  array<int, array{type: string, file: string, line: int, column: int, message: string, fix: ?string}>  $violations
     */
    private function renderSarif(array $violations): string
    {
        $ruleIds = [];
        $results = [];

        foreach ($violations as $violation) {
            $ruleIds[$violation['type']] = true;

            $result = [
                'ruleId' => $violation['type'],
                'level' => 'error',
                'message' => [
                    'text' => $violation['message'],
                ],
                'locations' => [
                    [
                        'physicalLocation' => [
                            'artifactLocation' => [
                                'uri' => $violation['file'],
                            ],
                            'region' => [
                                'startLine' => max(1, $violation['line']),
                                'startColumn' => max(1, $violation['column']),
                            ],
                        ],
                    ],
                ],
            ];

            if ($violation['fix'] !== null && $violation['fix'] !== '') {
                $result['properties'] = ['fix' => $violation['fix']];
            }

            $results[] = $result;
        }

        $rules = array_map(static fn (string $id): array => [
            'id' => $id,
            'shortDescription' => ['text' => str_replace('_', ' ', ucfirst($id))],
        ], array_keys($ruleIds));

        $payload = [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [
                [
                    'tool' => [
                        'driver' => [
                            'name' => 'Modulate',
                            'informationUri' => 'https://github.com/hussiensulyman/modulate',
                            'rules' => $rules,
                        ],
                    ],
                    'results' => $results,
                ],
            ],
        ];

        return (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array{
     *   root: string,
     *   root_exists: bool,
     *   is_custom_path: bool,
     *   namespace: string,
     *   modules_count: int,
     *   files_scanned: int,
     *   matched_namespace_files: int,
     *   parsed_files: int,
     *   failed_files: int,
     *   heuristic_warnings: array<int, array{file: string, line: int, table: string, owner: string, reason: string, message: string}>
     * }  $metadata
     */
    private function renderScanMetadata(array $metadata): void
    {
        $this->line(sprintf('Scan root: %s', $metadata['root']));
        $this->line(sprintf('Namespace: %s', $metadata['namespace']));
        $this->line(sprintf('Modules discovered: %d', $metadata['modules_count']));
        $this->line(sprintf('PHP files scanned: %d (matched namespace: %d)', $metadata['files_scanned'], $metadata['matched_namespace_files']));
        if ($metadata['parsed_files'] > 0 || $metadata['failed_files'] > 0) {
            $this->line(sprintf('AST parsed files: %d (failed: %d)', $metadata['parsed_files'], $metadata['failed_files']));
        }
    }

    private function applyEnvConfigOverride(): void
    {
        $envPath = getenv('MODULATE_CONFIG');
        if (! is_string($envPath) || trim($envPath) === '') {
            return;
        }

        $candidate = str_starts_with($envPath, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $envPath) === 1
            ? $envPath
            : base_path($envPath);

        if (! is_file($candidate)) {
            return;
        }

        $loaded = require $candidate;
        if (! is_array($loaded)) {
            return;
        }

        config()->set('modulate', array_merge((array) config('modulate', []), $loaded));
    }
}
