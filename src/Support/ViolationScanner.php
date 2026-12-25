<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Finder\Finder;

class ViolationScanner
{
    private readonly ModuleContext $context;

    /**
     * @var array{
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
     * }
     */
    private array $lastScanMetadata = [
        'root' => '',
        'root_exists' => false,
        'is_custom_path' => false,
        'namespace' => 'App\\Modules',
        'modules_count' => 0,
        'files_scanned' => 0,
        'matched_namespace_files' => 0,
        'parsed_files' => 0,
        'failed_files' => 0,
        'heuristic_warnings' => [],
    ];

    public function __construct(?ModuleContext $context = null)
    {
        $this->context = $context ?? ModuleContext::fromConfig();
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, message: string, fix: string}>
     */
    public function scan(): array
    {
        $configuration = config('modulate.check_violations', true);
        $modulesRoot = $this->context->root();
        $modules = $this->context->discoverModules();

        $this->lastScanMetadata = [
            'root' => $modulesRoot,
            'root_exists' => $this->context->exists(),
            'is_custom_path' => $this->context->isCustomPath(),
            'namespace' => $this->context->namespace(),
            'modules_count' => count($modules),
            'files_scanned' => 0,
            'matched_namespace_files' => 0,
            'parsed_files' => 0,
            'failed_files' => 0,
            'heuristic_warnings' => [],
        ];

        if ($configuration === false) {
            return [];
        }

        if (! $this->context->exists()) {
            return [];
        }

        $patterns = $this->resolvePatterns($configuration);

        if ($this->useAst()) {
            $astViolations = $this->scanWithAst($modulesRoot, $patterns);
            if ($astViolations !== null) {
                return array_merge(
                    $astViolations,
                    $this->findMissingBindings($modulesRoot),
                    $this->findCircularDependencies(),
                    $this->findDisallowedDependencies()
                );
            }
        }

        return array_merge(
            $this->scanWithRegex($modulesRoot, $patterns),
            $this->findMissingBindings($modulesRoot),
            $this->findCircularDependencies(),
            $this->findDisallowedDependencies()
        );
    }

    /**
     * @return array{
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
     * }
     */
    public function lastScanMetadata(): array
    {
        return $this->lastScanMetadata;
    }

    protected function useAst(): bool
    {
        return (bool) config('modulate.use_ast', false);
    }

    /**
     * @param  array<int, array{type: string, pattern: string, message: string}>  $patterns
     * @return array<int, array{type: string, file: string, line: int, column: int, message: string, fix: string}>|null
     */
    protected function scanWithAst(string $modulesRoot, array $patterns): ?array
    {
        if (! class_exists(AstViolationScanner::class)) {
            Log::warning('AST scanner is unavailable. Falling back to regex violation scanning.');

            return null;
        }

        try {
            $scanner = $this->createAstScanner();
            $astViolations = $scanner->scan($modulesRoot);

            foreach ($scanner->warnings() as $warning) {
                Log::warning($warning);
            }

            $failedFiles = $scanner->failedFiles();
            $this->lastScanMetadata['files_scanned'] = $scanner->filesScanned();
            $this->lastScanMetadata['parsed_files'] = $scanner->parsedFiles();
            $this->lastScanMetadata['matched_namespace_files'] = $scanner->matchedNamespaceFiles();
            $this->lastScanMetadata['failed_files'] = count($failedFiles);
            $this->lastScanMetadata['heuristic_warnings'] = $scanner->heuristicWarnings();

            if ($failedFiles === []) {
                return $astViolations;
            }

            $fallbackViolations = $this->scanWithRegex($modulesRoot, $patterns, $failedFiles, true);

            return array_merge($astViolations, $fallbackViolations);
        } catch (\Throwable $error) {
            Log::warning(sprintf(
                'AST violation scanner failed: %s. Falling back to regex scanning.',
                $error->getMessage()
            ));

            return null;
        }
    }

    protected function createAstScanner(): AstViolationScanner
    {
        return new AstViolationScanner($this->context);
    }

    /**
     * @param  array<int, array{type: string, pattern: string, message: string}>  $patterns
     * @param  array<int, string>  $onlyFiles
     * @return array<int, array{type: string, file: string, line: int, column: int, message: string, fix: string}>
     */
    private function scanWithRegex(string $modulesRoot, array $patterns, array $onlyFiles = [], bool $isFallback = false): array
    {
        $violations = [];
        $restrictTo = $this->buildPathIndex($onlyFiles);
        $moduleNames = $this->context->discoverModules();
        $tableOwnership = new TableOwnershipResolver($this->context, $moduleNames);
        $namespacePrefix = $this->context->namespace().'\\';

        $excludeDirs = $this->context->excludePaths();

        $finder = (new Finder)
            ->files()
            ->name('*.php')
            ->notName('*.blade.php')
            ->in($modulesRoot)
            ->sortByName();

        if ($excludeDirs !== []) {
            $finder->exclude($excludeDirs);
        }

        foreach ($finder as $file) {
            $path = ModuleContext::normalizePath($file->getRealPath() ?: $file->getPathname());

            if ($restrictTo !== [] && ! isset($restrictTo[$path])) {
                continue;
            }

            $content = $file->getContents();
            $module = $this->context->moduleFromPath($path) ?? '';

            if (! $isFallback) {
                $this->lastScanMetadata['files_scanned']++;
                if ($this->fileMatchesNamespace($content, $namespacePrefix)) {
                    $this->lastScanMetadata['matched_namespace_files']++;
                }
            }

            foreach ($patterns as $definition) {
                if (! preg_match_all($definition['pattern'], $content, $matches, PREG_OFFSET_CAPTURE)) {
                    continue;
                }

                foreach ($matches[0] as $match) {
                    [$text, $offset] = $match;
                    $line = $this->lineNumberForOffset($content, (int) $offset);
                    $column = $this->columnForOffset($content, (int) $offset);

                    if ($definition['type'] === 'cross_module_db_query') {
                        $dbResult = $this->evaluateDbQueryMatch($module, $text, $path, $line, $tableOwnership);
                        if ($dbResult === null) {
                            continue;
                        }

                        if ($dbResult['certainty'] === 'heuristic') {
                            $this->lastScanMetadata['heuristic_warnings'][] = [
                                'file' => $path,
                                'line' => $line,
                                'table' => $dbResult['table'],
                                'owner' => $dbResult['owner'],
                                'reason' => $dbResult['reason'],
                                'message' => $dbResult['message'],
                            ];

                            continue;
                        }

                        $violations[] = [
                            'type' => 'cross_module_db_query',
                            'file' => $path,
                            'line' => $line,
                            'column' => $column,
                            'message' => $dbResult['message'],
                            'fix' => $this->fixHintForType('cross_module_db_query'),
                        ];

                        continue;
                    }

                    if ($this->shouldSkipMatch($definition['type'], $module, $text, $moduleNames)) {
                        continue;
                    }

                    $violations[] = [
                        'type' => $definition['type'],
                        'file' => $path,
                        'line' => $line,
                        'column' => $column,
                        'message' => $this->messageForMatch($definition['message'], $text),
                        'fix' => $this->fixHintForType($definition['type']),
                    ];
                }
            }
        }

        return $violations;
    }

    private function fileMatchesNamespace(string $content, string $namespacePrefix): bool
    {
        if (! preg_match('/^\s*namespace\s+([^;]+);/m', $content, $match)) {
            return false;
        }

        $declared = ltrim(trim($match[1]), '\\');

        return $declared === $this->context->namespace() || str_starts_with($declared, $namespacePrefix);
    }

    /**
     * @return array{certainty: 'certain'|'heuristic', table: string, owner: string, reason: string, message: string}|null
     */
    private function evaluateDbQueryMatch(
        string $currentModule,
        string $match,
        string $file,
        int $line,
        TableOwnershipResolver $tableOwnership,
    ): ?array {
        if (! preg_match('/DB::table\(\s*[\"\']([a-z0-9_\.]+)[\"\']/i', $match, $parts)) {
            return null;
        }

        $table = ModuleContext::normalizeTableName($parts[1]);
        $resolution = $tableOwnership->resolve($table, $currentModule);
        if ($resolution === null) {
            return null;
        }

        $message = $resolution['certainty'] === 'certain'
            ? sprintf(
                'Cross-module DB query detected against table "%s" (owner: %s; reason: %s).',
                $table,
                $resolution['owner'],
                $resolution['reason']
            )
            : sprintf(
                'Possible cross-module DB query against table "%s" (inferred owner: %s; reason: %s).',
                $table,
                $resolution['owner'],
                $resolution['reason']
            );

        return [
            'certainty' => $resolution['certainty'],
            'table' => $table,
            'owner' => $resolution['owner'],
            'reason' => $resolution['reason'],
            'message' => $message,
        ];
    }

    /**
     * @return array<int, array{type: string, pattern: string, message: string}>
     */
    private function resolvePatterns(mixed $configuration): array
    {
        if ($configuration === true) {
            return $this->defaultPatterns();
        }

        if (! is_array($configuration)) {
            return $this->defaultPatterns();
        }

        $patterns = [];

        foreach ($configuration as $key => $value) {
            if (is_string($value)) {
                $patterns[] = [
                    'type' => is_string($key) ? $key : 'custom_pattern',
                    'pattern' => $value,
                    'message' => sprintf('Pattern matched: %s', is_string($key) ? $key : 'custom_pattern'),
                ];

                continue;
            }

            if (! is_array($value) || ! isset($value['pattern']) || ! is_string($value['pattern'])) {
                continue;
            }

            $patterns[] = [
                'type' => isset($value['type']) && is_string($value['type'])
                    ? $value['type']
                    : (is_string($key) ? $key : 'custom_pattern'),
                'pattern' => $value['pattern'],
                'message' => isset($value['message']) && is_string($value['message'])
                    ? $value['message']
                    : sprintf('Pattern matched: %s', is_string($key) ? $key : 'custom_pattern'),
            ];
        }

        return $patterns === [] ? $this->defaultPatterns() : $patterns;
    }

    /**
     * @return array<int, array{type: string, pattern: string, message: string}>
     */
    private function defaultPatterns(): array
    {
        $baseNamespace = preg_quote($this->context->namespace(), '/');
        $contractsFolder = $this->context->contractsFolder();
        $contractsPattern = preg_quote(str_replace('/', '\\', $contractsFolder), '/');

        return [
            [
                'type' => 'cross_module_import',
                'pattern' => '/^\s*use\s+'.$baseNamespace.'\\\\[A-Za-z0-9_]+\\\\(?!'.$contractsPattern.'(?:\\\\|\s*;|[\s,}]|$))[^;]+;/m',
                'message' => 'Cross-module import detected outside '.$contractsFolder.'.',
            ],
            [
                'type' => 'facade_bypass',
                'pattern' => '/\bAuth::[A-Za-z_][A-Za-z0-9_]*\s*\(/',
                'message' => 'Facade bypass detected: Auth facade used directly.',
            ],
            [
                'type' => 'cross_module_config',
                'pattern' => '/\bconfig\(\s*[\"\']([a-z0-9_\-]+)\.[^\"\']*[\"\']\s*\)/i',
                'message' => 'Cross-module config access detected.',
            ],
            [
                'type' => 'cross_module_db_query',
                'pattern' => '/\bDB::table\(\s*[\"\']([a-z0-9_\.]+)[\"\']\s*\)/i',
                'message' => 'Cross-module DB query detected via DB::table().',
            ],
        ];
    }

    private function messageForMatch(string $template, string $match): string
    {
        if (str_contains($template, '{match}')) {
            return str_replace('{match}', trim($match), $template);
        }

        return $template;
    }

    /**
     * @param  array<int, string>  $moduleNames
     */
    private function shouldSkipMatch(string $type, string $currentModule, string $match, array $moduleNames): bool
    {
        if ($type === 'cross_module_import') {
            return $this->shouldSkipCrossModuleImport($currentModule, $match);
        }

        if ($type === 'facade_bypass') {
            return $currentModule !== '' && strcasecmp($currentModule, 'Auth') === 0;
        }

        if ($type === 'cross_module_config') {
            return $this->shouldSkipCrossModuleConfig($currentModule, $match, $moduleNames);
        }

        return false;
    }

    private function shouldSkipCrossModuleImport(string $currentModule, string $match): bool
    {
        if (! preg_match('/^\s*use\s+([^;]+);/m', $match, $parts)) {
            return false;
        }

        $importBody = trim($parts[1]);
        if (str_starts_with($importBody, 'function ') || str_starts_with($importBody, 'const ')) {
            return true;
        }

        // Expand PHP group use statements so contracts inside groups stay legal.
        if (preg_match('/^([^\{]+)\{([^}]+)\}$/', $importBody, $groupMatch)) {
            $prefix = ltrim(trim($groupMatch[1]), '\\');
            $items = explode(',', $groupMatch[2]);

            foreach ($items as $item) {
                $clean = trim($item);
                if ($clean === '' || str_starts_with($clean, 'function ') || str_starts_with($clean, 'const ')) {
                    continue;
                }

                $classPart = trim(explode(' as ', (string) preg_replace('/\s+as\s+/i', ' as ', $clean), 2)[0]);
                $reference = $this->context->moduleReference($prefix.$classPart, $currentModule);
                if ($reference !== null && ! $reference->isSameModule && ! $reference->isContract()) {
                    return false;
                }
            }

            return true;
        }

        $classPart = trim(explode(' as ', (string) preg_replace('/\s+as\s+/i', ' as ', $importBody), 2)[0]);
        $reference = $this->context->moduleReference($classPart, $currentModule);

        if ($reference === null) {
            return false;
        }

        return $reference->isSameModule || $reference->isContract();
    }

    /**
     * @param  array<int, string>  $moduleNames
     */
    private function shouldSkipCrossModuleConfig(string $currentModule, string $match, array $moduleNames): bool
    {
        if (! preg_match('/config\(\s*[\"\']([a-z0-9_\-]+)\./i', $match, $parts)) {
            return true;
        }

        $configPrefix = strtolower($parts[1]);
        $targetModule = $this->moduleFromConfigPrefix($configPrefix, $moduleNames);

        if ($targetModule === null) {
            return true;
        }

        return strcasecmp($targetModule, $currentModule) === 0;
    }

    /**
     * @param  array<int, string>  $moduleNames
     */
    private function moduleFromConfigPrefix(string $prefix, array $moduleNames): ?string
    {
        $normalized = str_replace('-', '_', strtolower($prefix));

        foreach ($moduleNames as $moduleName) {
            $snake = $this->snakeCase($moduleName);
            if ($normalized === $snake || $normalized === strtolower($moduleName)) {
                return $moduleName;
            }
        }

        return null;
    }

    private function snakeCase(string $value): string
    {
        $snake = preg_replace('/(?<!^)[A-Z]/', '_$0', $value);

        return strtolower($snake ?? $value);
    }

    private function lineNumberForOffset(string $content, int $offset): int
    {
        return substr_count(substr($content, 0, max(0, $offset)), "\n") + 1;
    }

    private function columnForOffset(string $content, int $offset): int
    {
        $prefix = substr($content, 0, max(0, $offset));
        $lastNewline = strrpos($prefix, "\n");

        if ($lastNewline === false) {
            return strlen($prefix) + 1;
        }

        return strlen($prefix) - $lastNewline;
    }

    private function fixHintForType(string $type): string
    {
        return match ($type) {
            'cross_module_import', 'direct_model_import', 'direct_service_import' => 'Depend on the target module Contract interface instead of importing its internals.',
            'facade_bypass' => 'Inject an Auth module Contract interface instead of calling the Auth facade directly.',
            'cross_module_config' => 'Expose configuration values through a Contract method instead of reading another module config.',
            'cross_module_db_query' => 'Query another module data through its published Contract interface instead of direct DB access.',
            'missing_binding' => 'Bind the Contract interface to its concrete implementation in the module ServiceProvider register() method.',
            default => 'Refactor to respect module boundaries.',
        };
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<string, true>
     */
    private function buildPathIndex(array $paths): array
    {
        $index = [];

        foreach ($paths as $path) {
            $index[ModuleContext::normalizePath($path)] = true;
        }

        return $index;
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, message: string, fix: string}>
     */
    private function findMissingBindings(string $modulesRoot): array
    {
        $violations = [];
        $contractsFolder = $this->context->contractsFolder();

        $moduleFinder = (new Finder)
            ->directories()
            ->depth('== 0')
            ->in($modulesRoot)
            ->sortByName();

        foreach ($moduleFinder as $moduleDirectory) {
            $moduleName = $moduleDirectory->getBasename();
            $contractsDir = $moduleDirectory->getPathname().'/'.$contractsFolder;
            $providerPath = $moduleDirectory->getPathname().'/'.$moduleName.'ServiceProvider.php';

            if (! is_dir($contractsDir) || ! is_file($providerPath)) {
                continue;
            }

            $providerContent = (string) file_get_contents($providerPath);

            $contractFinder = (new Finder)
                ->files()
                ->name('*Interface.php')
                ->in($contractsDir)
                ->sortByName();

            foreach ($contractFinder as $contractFile) {
                $contractContent = $contractFile->getContents();

                if (! preg_match('/interface\s+([A-Za-z0-9_]+Interface)\b/', $contractContent, $interfaceMatch)) {
                    continue;
                }

                $interfaceName = $interfaceMatch[1];

                if (
                    str_contains($providerContent, $interfaceName.'::class')
                    || str_contains($providerContent, '\\'.$contractsFolder.'\\'.$interfaceName)
                ) {
                    continue;
                }

                $violations[] = [
                    'type' => 'missing_binding',
                    'file' => ModuleContext::normalizePath($providerPath),
                    'line' => 1,
                    'column' => 1,
                    'message' => sprintf(
                        'Missing binding for contract %s in module %s provider.',
                        $interfaceName,
                        $moduleName
                    ),
                    'fix' => sprintf('Bind %s::class to its implementation inside %sServiceProvider::register().', $interfaceName, $moduleName),
                ];
            }
        }

        return $violations;
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, message: string, fix: string}>
     */
    private function findCircularDependencies(): array
    {
        $analyzer = new ModuleAnalyzer($this->context);
        $cycles = $analyzer->detectCircularDependencies();
        $violations = [];

        foreach ($cycles as $cycle) {
            $leadModule = $cycle[0];
            $providerPath = $analyzer->moduleProviderPath($leadModule);
            $file = is_file($providerPath) ? $providerPath : $analyzer->modulePath($leadModule);

            $violations[] = [
                'type' => 'circular_dependency',
                'file' => $file,
                'line' => 1,
                'column' => 1,
                'message' => sprintf('Circular module dependency detected: %s.', implode(' -> ', $cycle)),
                'fix' => 'Break the cycle by extracting shared contracts or replacing one direction with an asynchronous domain event.',
            ];
        }

        return $violations;
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, message: string, fix: string}>
     */
    private function findDisallowedDependencies(): array
    {
        $policies = config('modulate.allowed_dependencies', []);
        if (! is_array($policies) || $policies === []) {
            return [];
        }

        $normalizedPolicies = [];
        foreach ($policies as $moduleName => $allowedList) {
            if (! is_string($moduleName) || ! is_array($allowedList)) {
                continue;
            }

            $normalizedPolicies[strtolower(trim($moduleName))] = array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? trim($item) : '',
                $allowedList
            )));
        }

        if ($normalizedPolicies === []) {
            return [];
        }

        $analyzer = new ModuleAnalyzer($this->context);
        $violations = [];

        foreach ($analyzer->discoverModules() as $module) {
            $key = strtolower($module);
            if (! array_key_exists($key, $normalizedPolicies)) {
                continue;
            }

            $allowedOriginal = $normalizedPolicies[$key];
            $allowedLower = array_map('strtolower', $allowedOriginal);
            $allowedLabel = $allowedOriginal === [] ? 'none' : implode(', ', $allowedOriginal);

            $providerPath = $analyzer->moduleProviderPath($module);
            $file = is_file($providerPath) ? $providerPath : $analyzer->modulePath($module);

            foreach ($analyzer->contractDependencies($module) as $target => $contracts) {
                if (in_array(strtolower($target), $allowedLower, true)) {
                    continue;
                }

                $violations[] = [
                    'type' => 'disallowed_dependency',
                    'file' => $file,
                    'line' => 1,
                    'column' => 1,
                    'message' => sprintf(
                        'Module [%s] is not allowed to depend on [%s] via contract (%s). Allowed: %s.',
                        $module,
                        $target,
                        implode(', ', $contracts),
                        $allowedLabel
                    ),
                    'fix' => sprintf(
                        'Remove the dependency from [%s] to [%s] or allow [%s] under allowed_dependencies.%s in config/modulate.php.',
                        $module,
                        $target,
                        $target,
                        $module
                    ),
                ];
            }

            $events = $analyzer->eventDependencies($module);
            foreach (['fires', 'listens'] as $direction) {
                foreach ($events[$direction] as $edge) {
                    $target = $edge['target'];
                    if (in_array(strtolower($target), $allowedLower, true)) {
                        continue;
                    }

                    $violations[] = [
                        'type' => 'disallowed_dependency',
                        'file' => $file,
                        'line' => 1,
                        'column' => 1,
                        'message' => sprintf(
                            'Module [%s] is not allowed to depend on [%s] via event (%s %s). Allowed: %s.',
                            $module,
                            $target,
                            $direction,
                            $edge['event'],
                            $allowedLabel
                        ),
                        'fix' => sprintf(
                            'Remove the event dependency from [%s] to [%s] or allow [%s] under allowed_dependencies.%s in config/modulate.php.',
                            $module,
                            $target,
                            $target,
                            $module
                        ),
                    ];
                }
            }
        }

        return $violations;
    }
}
