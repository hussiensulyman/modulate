<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Support\Facades\Log;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

class ViolationScanner
{
    private readonly ModuleContext $context;

    private readonly ?PhpFileParser $fileParser;

    private ?PhpFileParser $activeFileParser = null;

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

    public function __construct(?ModuleContext $context = null, ?PhpFileParser $fileParser = null)
    {
        $this->context = $context ?? ModuleContext::fromConfig();
        $this->fileParser = $fileParser;
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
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

        $defaultPatterns = $this->defaultPatterns();
        $hasCustomRegexPatterns = is_array($configuration);
        $customPatterns = $hasCustomRegexPatterns ? $this->resolvePatterns($configuration) : [];
        $usingAst = $this->useAst();

        if ($usingAst) {
            if ($this->fileParser === null && class_exists(ParserFactory::class)) {
                try {
                    $pipeline = new ModuleScanPipeline;
                    $result = $pipeline->run($this->context, retainContents: $hasCustomRegexPatterns);
                    foreach ($result['warnings'] as $warning) {
                        Log::warning($warning);
                    }

                    $this->lastScanMetadata['files_scanned'] = $result['files_scanned'];
                    $this->lastScanMetadata['parsed_files'] = $result['parsed_files'];
                    $this->lastScanMetadata['matched_namespace_files'] = $result['matched_namespace_files'];
                    $this->lastScanMetadata['failed_files'] = count($result['failed_files']);
                    $this->lastScanMetadata['heuristic_warnings'] = $result['heuristic_warnings'];

                    $astViolations = $result['violations'];
                    if ($result['failed_files'] !== []) {
                        $astViolations = array_merge(
                            $astViolations,
                            $this->scanWithRegex($modulesRoot, $defaultPatterns, $result['failed_files'], true)
                        );
                    }

                    $customViolations = $hasCustomRegexPatterns
                        ? $this->scanContentsWithRegex($result['contents'], $customPatterns, $modules)
                        : [];

                    return $this->deduplicateViolations(array_merge(
                        $astViolations,
                        $customViolations,
                        $this->findMissingBindings($modulesRoot),
                        $this->findCircularDependencies($result['graph']),
                        $this->findDisallowedDependencies($result['graph'])
                    ));
                } catch (\Throwable $error) {
                    Log::warning(sprintf(
                        'AST scan pipeline failed: %s. Falling back to regex scanning.',
                        $error->getMessage()
                    ));
                }
            } else {
                $this->activeFileParser = $this->fileParser ?? new PhpFileParser;
                $astViolations = $this->scanWithAst($modulesRoot, $defaultPatterns);
                if ($astViolations !== null) {
                    $customViolations = $hasCustomRegexPatterns
                        ? $this->scanWithRegex($modulesRoot, $customPatterns, [], true)
                        : [];
                    $graph = DependencyGraph::build($this->context, true, $this->activeFileParser);
                    $this->activeFileParser = null;

                    return $this->deduplicateViolations(array_merge(
                        $astViolations,
                        $customViolations,
                        $this->findMissingBindings($modulesRoot),
                        $this->findCircularDependencies($graph),
                        $this->findDisallowedDependencies($graph)
                    ));
                }
                $this->activeFileParser = null;
            }
        }

        $regexPatterns = $hasCustomRegexPatterns
            ? array_merge($defaultPatterns, $customPatterns)
            : $defaultPatterns;
        $graph = DependencyGraph::build($this->context, false);

        return $this->deduplicateViolations(array_merge(
            $this->scanWithRegex($modulesRoot, $regexPatterns),
            $this->findMissingBindings($modulesRoot),
            $this->findCircularDependencies($graph),
            $this->findDisallowedDependencies($graph)
        ));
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
        return (bool) config('modulate.use_ast', true);
    }

    /**
     * @param  array<int, array{type: string, pattern: string, message: string}>  $patterns
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>|null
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
        return new AstViolationScanner($this->context, $this->activeFileParser);
    }

    /**
     * @param  array<int, array{type: string, pattern: string, message: string}>  $patterns
     * @param  array<int, string>  $onlyFiles
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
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

            foreach ($this->applyRegexPatternsToContent($path, $module, $content, $patterns, $moduleNames, $tableOwnership) as $violation) {
                $violations[] = $violation;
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
     * Evaluate custom regex patterns against already-loaded file contents (zero extra disk reads).
     *
     * @param  array<string, string>  $contentsByPath
     * @param  array<int, array{type: string, pattern: string, message: string}>  $patterns
     * @param  array<int, string>  $moduleNames
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    private function scanContentsWithRegex(array $contentsByPath, array $patterns, array $moduleNames): array
    {
        $violations = [];
        $tableOwnership = new TableOwnershipResolver($this->context, $moduleNames);

        foreach ($contentsByPath as $path => $content) {
            $module = $this->context->moduleFromPath($path) ?? '';
            $violations = array_merge(
                $violations,
                $this->applyRegexPatternsToContent($path, $module, $content, $patterns, $moduleNames, $tableOwnership)
            );
        }

        return $violations;
    }

    /**
     * @param  array<int, array{type: string, pattern: string, message: string}>  $patterns
     * @param  array<int, string>  $moduleNames
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    private function applyRegexPatternsToContent(
        string $path,
        string $module,
        string $content,
        array $patterns,
        array $moduleNames,
        TableOwnershipResolver $tableOwnership,
    ): array {
        $violations = [];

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
                        'target' => $dbResult['table'],
                        'message' => $dbResult['message'],
                        'fix' => $this->fixHintForType('cross_module_db_query'),
                    ];

                    continue;
                }

                if ($definition['type'] === 'cross_module_import') {
                    $illegalRefs = $this->illegalImportReferences($module, $text);
                    if ($illegalRefs === []) {
                        continue;
                    }

                    foreach ($illegalRefs as $reference) {
                        [$violationType, $violationMessage] = $this->classifyIllegalReference($reference);
                        $violations[] = [
                            'type' => $violationType,
                            'file' => $path,
                            'line' => $line,
                            'column' => $column,
                            'target' => $reference->className,
                            'message' => $violationMessage,
                            'fix' => $this->fixHintForType($violationType),
                        ];
                    }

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
                    'target' => $this->targetForRegexMatch($definition['type'], $text),
                    'message' => $this->messageForMatch($definition['message'], $text),
                    'fix' => $this->fixHintForType($definition['type']),
                ];
            }
        }

        return $violations;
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
        if (! preg_match('/(?:DB|Schema)::table\(\s*[\"\']([^\"\']+)[\"\']/i', $match, $parts)) {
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
                'pattern' => '/^\s*use\s+(?:(?:function|const)\s+)?'.$baseNamespace.'\\\\[A-Za-z0-9_]+\\\\(?!'.$contractsPattern.'(?:\\\\|\s*;|[\s,}]|$))[^;]+;/m',
                'message' => 'Cross-module import detected outside '.$contractsFolder.'.',
            ],
            [
                'type' => 'facade_bypass',
                'pattern' => '/\b(?:Auth::[A-Za-z_][A-Za-z0-9_]*|auth)\s*\(/',
                'message' => 'Facade bypass detected: Auth facade or auth() helper used directly.',
            ],
            [
                'type' => 'cross_module_config',
                'pattern' => '/\b(?:config\(\s*[\"\']([a-z0-9_\-]+)\.[^\"\']*[\"\']\s*\)|config\(\s*\[\s*[\"\']([a-z0-9_\-]+)\.[^\"\']*[\"\']\s*=>|Config::(?:get|string|integer|float|boolean|array|has|set)\(\s*[\"\']([a-z0-9_\-]+)\.[^\"\']*[\"\'])/i',
                'message' => 'Cross-module config access detected.',
            ],
            [
                'type' => 'cross_module_db_query',
                'pattern' => '/\b(?:DB|Schema)::table\(\s*[\"\']([^\"\']+)[\"\']/i',
                'message' => 'Cross-module DB query detected via DB::table() / Schema::table().',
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
     * Extract illegal cross-module ModuleReferences from a matched `use` statement
     * using the single shared legality predicate on ModuleContext.
     *
     * @return array<int, ModuleReference>
     */
    private function illegalImportReferences(string $currentModule, string $match): array
    {
        if (! preg_match('/^\s*use\s+([^;]+);/m', $match, $parts)) {
            return [];
        }

        $importBody = trim($parts[1]);
        $importBody = (string) preg_replace('/^(?:function|const)\s+/i', '', $importBody);

        $illegal = [];

        // Expand PHP group use statements so contracts/events/shared primitives stay legal.
        if (preg_match('/^([^\{]+)\{([^}]+)\}$/', $importBody, $groupMatch)) {
            $prefix = ltrim(trim($groupMatch[1]), '\\');
            $items = explode(',', $groupMatch[2]);

            foreach ($items as $item) {
                $clean = (string) preg_replace('/^(?:function|const)\s+/i', '', trim($item));
                if ($clean === '') {
                    continue;
                }

                $classPart = trim(explode(' as ', (string) preg_replace('/\s+as\s+/i', ' as ', $clean), 2)[0]);
                $fqcn = ltrim($prefix.$classPart, '\\');
                $reference = $this->context->moduleReference($fqcn, $currentModule);
                if ($reference !== null && ! $this->context->isLegalCrossModuleReference($reference)) {
                    $illegal[$reference->className] = $reference;
                }
            }

            return array_values($illegal);
        }

        $classPart = trim(explode(' as ', (string) preg_replace('/\s+as\s+/i', ' as ', $importBody), 2)[0]);
        $reference = $this->context->moduleReference($classPart, $currentModule);

        if ($reference === null) {
            return [];
        }

        if (! $this->context->isLegalCrossModuleReference($reference)) {
            return [$reference];
        }

        return [];
    }

    /**
     * Map an illegal ModuleReference to the exact same rule ID and message format
     * emitted by AstViolationScanner.
     *
     * @return array{0: string, 1: string}
     */
    private function classifyIllegalReference(ModuleReference $reference): array
    {
        if ($reference->isModel()) {
            return [
                'direct_model_import',
                sprintf('Direct model import detected from module %s: %s.', $reference->module, $reference->className),
            ];
        }

        if ($reference->isService()) {
            return [
                'direct_service_import',
                sprintf('Direct service import detected from module %s: %s.', $reference->module, $reference->className),
            ];
        }

        return [
            'cross_module_import',
            sprintf('Cross-module import detected outside %s: %s.', $this->context->contractsFolder(), $reference->className),
        ];
    }

    /**
     * Suppress cross_module_db_query when the same file, line, and target already
     * carries direct_model_import or direct_service_import, then de-duplicate by
     * type|file|line|target.
     *
     * @param  array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>  $violations
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    private function deduplicateViolations(array $violations): array
    {
        $importKeys = [];

        foreach ($violations as $violation) {
            if ($violation['type'] === 'direct_model_import' || $violation['type'] === 'direct_service_import') {
                $importKey = sprintf('%s|%d|%s', $violation['file'], $violation['line'], $violation['target']);
                $importKeys[$importKey] = true;
            }
        }

        $unique = [];

        foreach ($violations as $violation) {
            if ($violation['type'] === 'cross_module_db_query') {
                $importKey = sprintf('%s|%d|%s', $violation['file'], $violation['line'], $violation['target']);
                if (isset($importKeys[$importKey])) {
                    continue;
                }
            }

            $key = sprintf('%s|%s|%d|%s', $violation['type'], $violation['file'], $violation['line'], $violation['target']);
            if (isset($unique[$key])) {
                continue;
            }

            $unique[$key] = $violation;
        }

        return array_values($unique);
    }

    private function targetForRegexMatch(string $type, string $match): string
    {
        if ($type === 'facade_bypass') {
            return 'Auth';
        }

        if ($type === 'cross_module_config' && preg_match('/[\"\']([a-z0-9_\-]+\.[^\"\']*)[\"\']/i', $match, $parts)) {
            return $parts[1];
        }

        return trim($match);
    }

    /**
     * @param  array<int, string>  $moduleNames
     */
    private function shouldSkipMatch(string $type, string $currentModule, string $match, array $moduleNames): bool
    {
        if ($type === 'facade_bypass') {
            return $currentModule !== '' && strcasecmp($currentModule, 'Auth') === 0;
        }

        if ($type === 'cross_module_config') {
            return $this->shouldSkipCrossModuleConfig($currentModule, $match, $moduleNames);
        }

        return false;
    }

    /**
     * @param  array<int, string>  $moduleNames
     */
    private function shouldSkipCrossModuleConfig(string $currentModule, string $match, array $moduleNames): bool
    {
        if (! preg_match('/[\"\']([a-z0-9_\-]+)\./i', $match, $parts)) {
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
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    private function findMissingBindings(string $modulesRoot): array
    {
        $violations = [];
        $contractsFolder = $this->context->contractsFolder();
        $parser = $this->activeFileParser ?? (class_exists(ParserFactory::class) ? new PhpFileParser : null);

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
            $boundInterfaces = $this->extractBoundInterfaces($providerPath, $providerContent, $parser);
            [$registerLine, $registerColumn] = $this->locateRegisterMethod($providerContent);

            $contractFinder = (new Finder)
                ->files()
                ->name('*.php')
                ->notName('*.blade.php')
                ->in($contractsDir)
                ->sortByName();

            foreach ($contractFinder as $contractFile) {
                $contractPath = ModuleContext::normalizePath($contractFile->getRealPath() ?: $contractFile->getPathname());
                $interfaces = $this->extractInterfaceNames($contractPath, $contractFile->getContents(), $parser);

                foreach ($interfaces as $interfaceName) {
                    if (isset($boundInterfaces[strtolower($interfaceName)])) {
                        continue;
                    }

                    $violations[] = [
                        'type' => 'missing_binding',
                        'file' => ModuleContext::normalizePath($providerPath),
                        'line' => $registerLine,
                        'column' => $registerColumn,
                        'target' => $interfaceName,
                        'message' => sprintf(
                            'Missing binding for contract %s in module %s provider.',
                            $interfaceName,
                            $moduleName
                        ),
                        'fix' => sprintf('Bind %s::class to its implementation inside %sServiceProvider::register().', $interfaceName, $moduleName),
                    ];
                }
            }
        }

        return $violations;
    }

    /**
     * Extract interface short names bound in a module ServiceProvider via AST
     * (ignoring comments and bare `use` imports), with comment-stripped regex fallback.
     *
     * @return array<string, true>
     */
    private function extractBoundInterfaces(string $providerPath, string $providerContent, ?PhpFileParser $parser): array
    {
        $bound = [];
        $bindingMethods = ['bind', 'singleton', 'scoped', 'bindif', 'singletonif', 'scopedif', 'instance', 'extend'];

        if ($parser !== null) {
            $parsed = $parser->parse($providerPath, $providerContent);
            if (is_array($parsed['ast'])) {
                $finder = new NodeFinder;

                // Method calls: $this->app->bind(FooInterface::class, ...), singleton(...), etc.
                foreach ($finder->findInstanceOf($parsed['ast'], Expr\MethodCall::class) as $call) {
                    if (! $call->name instanceof Identifier) {
                        continue;
                    }

                    if (! in_array(strtolower($call->name->toString()), $bindingMethods, true)) {
                        continue;
                    }

                    $firstArg = $call->args[0] ?? null;
                    if (! $firstArg instanceof Arg) {
                        continue;
                    }

                    $name = $this->interfaceShortNameFromExpr($firstArg->value);
                    if ($name !== null) {
                        $bound[strtolower($name)] = true;
                    }
                }

                // Provider properties: public array $bindings = [...]; / $singletons = [...];
                foreach ($finder->findInstanceOf($parsed['ast'], Stmt\Property::class) as $property) {
                    foreach ($property->props as $prop) {
                        if (! in_array(strtolower($prop->name->toString()), ['bindings', 'singletons'], true)) {
                            continue;
                        }

                        if (! $prop->default instanceof Expr\Array_) {
                            continue;
                        }

                        foreach ($prop->default->items as $item) {
                            if ($item->key === null) {
                                continue;
                            }

                            $name = $this->interfaceShortNameFromExpr($item->key);
                            if ($name !== null) {
                                $bound[strtolower($name)] = true;
                            }
                        }
                    }
                }

                return $bound;
            }
        }

        // Fallback: strip comments and match explicit binding calls / property maps.
        $stripped = DependencyGraph::stripCommentsPreservingOffsets($providerContent);
        if (preg_match_all('/\b(?:bind|singleton|scoped|bindIf|singletonIf|scopedIf|instance|extend)\s*\(\s*([\\\\A-Za-z0-9_]+)::class/i', $stripped, $matches)) {
            foreach ($matches[1] as $className) {
                $parts = explode('\\', $className);
                $bound[strtolower(end($parts))] = true;
            }
        }

        if (preg_match_all('/([\\\\A-Za-z0-9_]+)::class\s*=>/i', $stripped, $mapMatches)) {
            foreach ($mapMatches[1] as $className) {
                $parts = explode('\\', $className);
                $bound[strtolower(end($parts))] = true;
            }
        }

        return $bound;
    }

    private function interfaceShortNameFromExpr(Expr $expr): ?string
    {
        if ($expr instanceof Expr\ClassConstFetch && $expr->class instanceof Name) {
            $name = $expr->name instanceof Identifier ? strtolower($expr->name->toString()) : '';
            if ($name === 'class') {
                return $expr->class->getLast();
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function extractInterfaceNames(string $path, string $content, ?PhpFileParser $parser): array
    {
        if ($parser !== null) {
            $parsed = $parser->parse($path, $content);
            if (is_array($parsed['ast'])) {
                $finder = new NodeFinder;
                $names = [];
                foreach ($finder->findInstanceOf($parsed['ast'], Stmt\Interface_::class) as $iface) {
                    if ($iface->name instanceof Identifier) {
                        $names[] = $iface->name->toString();
                    }
                }

                return $names;
            }
        }

        $stripped = DependencyGraph::stripCommentsPreservingOffsets($content);
        if (preg_match_all('/\binterface\s+([A-Za-z0-9_]+)\b/', $stripped, $matches)) {
            return $matches[1];
        }

        return [];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function locateRegisterMethod(string $providerContent): array
    {
        if (preg_match('/function\s+register\s*\(/', $providerContent, $match, PREG_OFFSET_CAPTURE)) {
            $offset = (int) $match[0][1];

            return [
                $this->lineNumberForOffset($providerContent, $offset),
                $this->columnForOffset($providerContent, $offset),
            ];
        }

        return [1, 1];
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    private function findCircularDependencies(DependencyGraph $graph): array
    {
        $analyzer = new ModuleAnalyzer($this->context, $graph);
        $cycles = $analyzer->detectCircularDependencies();
        $violations = [];

        foreach ($cycles as $cycle) {
            $leadModule = $cycle[0];
            $nextModule = $cycle[1] ?? $leadModule;
            $providerPath = $analyzer->moduleProviderPath($leadModule);
            $file = is_file($providerPath) ? $providerPath : $analyzer->modulePath($leadModule);
            $line = 1;
            $column = 1;

            $closingEdges = $graph->contractEdges($leadModule)[$nextModule] ?? [];
            if ($closingEdges !== []) {
                $firstEdge = $closingEdges[0];
                $file = $firstEdge['file'];
                $line = $firstEdge['line'];
                $column = $firstEdge['column'];
            }

            $cycleLabel = implode(' -> ', $cycle);

            $violations[] = [
                'type' => 'circular_dependency',
                'file' => $file,
                'line' => $line,
                'column' => $column,
                'target' => $cycleLabel,
                'message' => sprintf('Circular module dependency detected: %s.', $cycleLabel),
                'fix' => 'Break the cycle by extracting shared contracts or replacing one direction with an asynchronous domain event.',
            ];
        }

        return $violations;
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    private function findDisallowedDependencies(DependencyGraph $graph): array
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

        $analyzer = new ModuleAnalyzer($this->context, $graph);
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
            $defaultFile = is_file($providerPath) ? $providerPath : $analyzer->modulePath($module);

            foreach ($graph->contractEdges($module) as $target => $edges) {
                if (in_array(strtolower($target), $allowedLower, true)) {
                    continue;
                }

                $contracts = array_values(array_unique(array_map(
                    static fn (array $edge): string => $edge['contract'],
                    $edges
                )));
                $firstEdge = $edges[0] ?? null;

                $violations[] = [
                    'type' => 'disallowed_dependency',
                    'file' => $firstEdge['file'] ?? $defaultFile,
                    'line' => $firstEdge['line'] ?? 1,
                    'column' => $firstEdge['column'] ?? 1,
                    'target' => $target.':'.implode(',', $contracts),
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

            $events = $graph->eventEdges($module);
            foreach (['fires', 'listens'] as $direction) {
                foreach ($events[$direction] as $edge) {
                    $target = $edge['target'];
                    if (in_array(strtolower($target), $allowedLower, true)) {
                        continue;
                    }

                    $violations[] = [
                        'type' => 'disallowed_dependency',
                        'file' => $edge['file'],
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                        'target' => $target.':'.$edge['event'],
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
