<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Log;
use Modulate\Support\ModuleContext;
use Modulate\Support\ViolationBaseline;
use Modulate\Support\ViolationScanner;

class CheckCommand extends Command
{
    protected $signature = 'modulate:check
        {--ci : Emit GitHub Actions annotations alongside table output}
        {--use-ast : Enable AST-based scanning when available}
        {--no-ast : Disable AST-based scanning and force regex mode}
        {--json : Output machine-readable JSON for IDEs and tooling}
        {--format=table : Output format: table, json, sarif}
        {--generate-baseline : Save current violations to modulate-baseline.json}
        {--prune-baseline : Remove stale entries that no longer match any violation}
        {--fail-on-stale-baseline : Fail when baseline contains entries that no longer match any violation}
        {--baseline= : Path to a baseline JSON file (auto-loads modulate-baseline.json if present)}
        {--no-baseline : Ignore any existing baseline file}';

    protected $description = 'Scan modules for architecture and coupling violations.';

    public function handle(): int
    {
        $rawFormat = $this->option('format');
        $format = (bool) $this->option('json')
            ? 'json'
            : strtolower(is_string($rawFormat) && $rawFormat !== '' ? $rawFormat : 'table');

        if (! in_array($format, ['table', 'json', 'sarif'], true)) {
            $this->components->error(sprintf('Invalid format [%s]. Allowed: table, json, sarif.', $format));

            return self::FAILURE;
        }

        $useAst = (bool) $this->option('use-ast');
        $noAst = (bool) $this->option('no-ast');
        if ($useAst && $noAst) {
            $conflict = 'Cannot combine --use-ast and --no-ast.';
            if ($format === 'json') {
                $this->line((string) json_encode(['violations' => [], 'error' => $conflict], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            } elseif ($format === 'sarif') {
                $this->line($this->renderSarif([], $conflict));
            } else {
                $this->components->error($conflict);
            }

            return self::FAILURE;
        }

        $envError = $this->applyEnvConfigOverride();
        if ($envError !== null) {
            if ($format === 'json') {
                $this->line((string) json_encode(['violations' => [], 'error' => $envError], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::FAILURE;
            }

            if ($format === 'sarif') {
                $this->line($this->renderSarif([], $envError));

                return self::FAILURE;
            }

            $this->components->error($envError);

            return self::FAILURE;
        }

        if ($noAst) {
            config()->set('modulate.use_ast', false);
        } elseif ($useAst) {
            config()->set('modulate.use_ast', true);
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
                $this->line($this->renderSarif([], $errorMessage));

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
                $this->line($this->renderSarif([], $diagnostic));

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
                'target' => $violation['target'],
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
        $staleEntries = [];
        if (! (bool) $this->option('no-baseline')) {
            if ($explicitBaseline !== null && ! is_file($baselinePath)) {
                $missingMsg = sprintf('Baseline file not found: %s', $explicitBaseline);
                if ($format === 'json') {
                    $this->line((string) json_encode(['violations' => [], 'error' => $missingMsg], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                } elseif ($format === 'sarif') {
                    $this->line($this->renderSarif([], $missingMsg));
                } else {
                    $this->components->error($missingMsg);
                }

                return self::FAILURE;
            }

            if (is_file($baselinePath)) {
                try {
                    if ((bool) $this->option('prune-baseline')) {
                        $pruned = $baselineHelper->prune($normalized, $baselinePath);
                        $this->components->info(sprintf(
                            'Pruned %d stale baseline entry/entries (%d violation(s) kept) in [%s].',
                            $pruned['pruned'],
                            $pruned['kept'],
                            $this->toRelativePath($baselinePath)
                        ));
                    }

                    $filtered = $baselineHelper->filter($normalized, $baselinePath);
                    $normalized = $filtered['violations'];
                    $suppressedCount = $filtered['suppressed'];
                    $staleEntries = $filtered['stale'];
                } catch (\RuntimeException $error) {
                    if ($format === 'json') {
                        $this->line((string) json_encode(['violations' => [], 'error' => $error->getMessage()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    } elseif ($format === 'sarif') {
                        $this->line($this->renderSarif([], $error->getMessage()));
                    } else {
                        $this->components->error($error->getMessage());
                    }

                    return self::FAILURE;
                }
            }
        }

        $failOnStale = (bool) $this->option('fail-on-stale-baseline');
        $hasStaleFailure = $failOnStale && $staleEntries !== [];

        $heuristicWarnings = array_map(function (array $warning): array {
            $warning['file'] = $this->toRelativePath($warning['file']);

            return $warning;
        }, $metadata['heuristic_warnings']);

        if ($format === 'json') {
            $payload = ['violations' => $normalized];
            if ($heuristicWarnings !== []) {
                $payload['warnings'] = $heuristicWarnings;
            }
            if ($staleEntries !== []) {
                $payload['stale_baseline'] = $staleEntries;
            }

            $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return ($normalized === [] && ! $hasStaleFailure) ? self::SUCCESS : self::FAILURE;
        }

        if ($format === 'sarif') {
            $this->line($this->renderSarif($normalized));

            return ($normalized === [] && ! $hasStaleFailure) ? self::SUCCESS : self::FAILURE;
        }

        foreach ($heuristicWarnings as $warning) {
            $this->components->warn(sprintf('%s (%s:%d)', $warning['message'], $warning['file'], $warning['line']));
        }

        if ($staleEntries !== []) {
            $staleCount = array_sum(array_map(static fn (array $item): int => $item['count'], $staleEntries));
            $staleMsg = sprintf('%d stale baseline entry/entries no longer match any violation. Run with --prune-baseline to clean up.', $staleCount);
            if ($hasStaleFailure) {
                $this->components->error($staleMsg);
            } else {
                $this->components->warn($staleMsg);
            }
        }

        if ($normalized === []) {
            if ($hasStaleFailure) {
                return self::FAILURE;
            }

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
        $normalizedBase = rtrim(ModuleContext::normalizePath(base_path()), '/');

        if ($normalizedPath === $normalizedBase) {
            return '.';
        }

        if (str_starts_with($normalizedPath, $normalizedBase.'/')) {
            return substr($normalizedPath, strlen($normalizedBase) + 1);
        }

        // Compute a POSIX relative path with ../ segments for files genuinely outside base_path().
        $fromParts = explode('/', ltrim($normalizedBase, '/'));
        $toParts = explode('/', ltrim($normalizedPath, '/'));

        $fromDrive = preg_match('/^([A-Za-z]:)/', $normalizedBase, $m1) === 1 ? strtolower($m1[1]) : '';
        $toDrive = preg_match('/^([A-Za-z]:)/', $normalizedPath, $m2) === 1 ? strtolower($m2[1]) : '';
        if ($fromDrive !== $toDrive) {
            return $normalizedPath;
        }

        $common = 0;
        $max = min(count($fromParts), count($toParts));
        while ($common < $max && $fromParts[$common] === $toParts[$common]) {
            $common++;
        }

        $upSegments = array_fill(0, max(0, count($fromParts) - $common), '..');
        $downSegments = array_slice($toParts, $common);
        $relative = implode('/', array_merge($upSegments, $downSegments));

        return $relative === '' ? '.' : $relative;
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
     * @param  array<int, array{type: string, file: string, line: int, column: int, target?: string, message: string, fix: ?string}>  $violations
     */
    private function renderSarif(array $violations, ?string $errorMessage = null): string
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
                'partialFingerprints' => [
                    'modulateViolation/v1' => hash('sha256', sprintf(
                        '%s|%s|%d|%s',
                        $violation['type'],
                        $violation['file'],
                        max(1, $violation['line']),
                        $violation['target'] ?? $violation['message']
                    )),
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

        $run = [
            'tool' => [
                'driver' => [
                    'name' => 'Modulate',
                    'informationUri' => 'https://github.com/hussiensulyman/modulate',
                    'rules' => $rules,
                ],
            ],
            'results' => $results,
        ];

        if ($errorMessage !== null && $errorMessage !== '') {
            $run['invocations'] = [
                [
                    'executionSuccessful' => false,
                    'toolExecutionNotifications' => [
                        [
                            'level' => 'error',
                            'message' => ['text' => $errorMessage],
                        ],
                    ],
                ],
            ];
        }

        $payload = [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [$run],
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

    private function applyEnvConfigOverride(): ?string
    {
        $envPath = getenv('MODULATE_CONFIG');
        if (! is_string($envPath) || trim($envPath) === '') {
            return null;
        }

        $trimmed = trim($envPath);
        $candidate = str_starts_with($trimmed, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $trimmed) === 1
            ? $trimmed
            : base_path($trimmed);

        $realCandidate = @realpath($candidate);
        $realBase = @realpath(base_path());

        if ($realCandidate === false || ! is_file($realCandidate)) {
            $reason = sprintf('MODULATE_CONFIG file [%s] does not exist or is outside the project root.', $trimmed);
            Log::warning($reason);

            return $reason;
        }

        if ($realBase === false) {
            $reason = 'Unable to resolve project root to validate MODULATE_CONFIG.';
            Log::warning($reason);

            return $reason;
        }

        $normalizedCandidate = str_replace('\\', '/', $realCandidate);
        $normalizedBase = rtrim(str_replace('\\', '/', $realBase), '/').'/';

        if (! str_starts_with($normalizedCandidate, $normalizedBase)) {
            $reason = sprintf('Refusing to load MODULATE_CONFIG [%s]: path must be inside the project root.', $trimmed);
            Log::warning($reason);

            return $reason;
        }

        if (strtolower(pathinfo($normalizedCandidate, PATHINFO_EXTENSION)) !== 'php') {
            $reason = sprintf('Refusing to load MODULATE_CONFIG [%s]: file must have a .php extension.', $trimmed);
            Log::warning($reason);

            return $reason;
        }

        $relativeCandidate = ltrim(substr($normalizedCandidate, strlen($normalizedBase)), '/');
        foreach (['storage/', 'public/', 'vendor/', 'node_modules/'] as $forbiddenPrefix) {
            if (str_starts_with($relativeCandidate, $forbiddenPrefix)) {
                $reason = sprintf('Refusing to load MODULATE_CONFIG [%s]: config cannot be loaded from %s.', $trimmed, rtrim($forbiddenPrefix, '/'));
                Log::warning($reason);

                return $reason;
            }
        }

        $loaded = require $realCandidate;
        if (! is_array($loaded)) {
            return null;
        }

        config()->set('modulate', array_merge((array) config('modulate', []), $loaded));
        if ($this->laravel instanceof Container) {
            $this->laravel->forgetInstance(ModuleContext::class);
        }

        return null;
    }
}
