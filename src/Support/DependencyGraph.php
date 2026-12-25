<?php

declare(strict_types=1);

namespace Modulate\Support;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpToken;
use Symfony\Component\Finder\Finder;

class DependencyGraph
{
    /**
     * @param  array<string, array<string, array<int, array{contract: string, file: string, line: int, column: int}>>>  $contractEdges
     * @param  array<string, array{
     *     fires: array<int, array{target: string, event: string, file: string, line: int, column: int}>,
     *     listens: array<int, array{target: string, event: string, file: string, line: int, column: int}>
     * }>  $eventEdges
     */
    private function __construct(
        private readonly array $contractEdges,
        private readonly array $eventEdges,
    ) {}

    public static function build(ModuleContext $context, ?bool $useAst = null): self
    {
        $shouldUseAst = $useAst ?? (bool) config('modulate.use_ast', true);
        $canUseAst = $shouldUseAst && class_exists(ParserFactory::class);

        $contractEdges = [];
        $eventEdges = [];

        if (! $context->exists()) {
            return new self([], []);
        }

        $contractsFolder = str_replace('\\', '/', $context->contractsFolder());
        $excludeDirs = $context->excludePaths();
        $parser = $canUseAst ? (new ParserFactory)->createForHostVersion() : null;
        $nodeFinder = $canUseAst ? new NodeFinder : null;

        foreach ($context->discoverModules() as $module) {
            $contractEdges[$module] = [];
            $eventEdges[$module] = ['fires' => [], 'listens' => []];

            $modulePath = $context->modulePath($module);
            if (! is_dir($modulePath)) {
                continue;
            }

            $finder = (new Finder)
                ->files()
                ->name('*.php')
                ->notName('*.blade.php')
                ->in($modulePath)
                ->sortByName();

            if ($excludeDirs !== []) {
                $finder->exclude($excludeDirs);
            }

            $seenContracts = [];
            $seenFires = [];
            $seenListens = [];

            foreach ($finder as $file) {
                $filePath = ModuleContext::normalizePath($file->getRealPath() ?: $file->getPathname());
                $content = $file->getContents();
                $isContractFile = str_ends_with($filePath, '/'.$contractsFolder)
                    || str_contains($filePath, '/'.$contractsFolder.'/')
                    || str_contains($filePath, '/'.$contractsFolder.'\\');

                $extracted = null;
                if ($parser !== null) {
                    $extracted = self::extractWithAst($parser, $nodeFinder, $context, $module, $filePath, $content, $isContractFile);
                }

                if ($extracted === null) {
                    $extracted = self::extractWithRegex($context, $module, $filePath, $content, $isContractFile);
                }

                foreach ($extracted['contracts'] as $edge) {
                    $target = $edge['target'];
                    $sig = $target.'|'.$edge['contract'];
                    if (isset($seenContracts[$sig])) {
                        continue;
                    }

                    $seenContracts[$sig] = true;
                    $contractEdges[$module][$target] ??= [];
                    $contractEdges[$module][$target][] = [
                        'contract' => $edge['contract'],
                        'file' => $filePath,
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                    ];
                }

                foreach ($extracted['fires'] as $edge) {
                    $sig = $edge['target'].'|'.$edge['event'];
                    if (isset($seenFires[$sig])) {
                        continue;
                    }

                    $seenFires[$sig] = true;
                    $eventEdges[$module]['fires'][] = [
                        'target' => $edge['target'],
                        'event' => $edge['event'],
                        'file' => $filePath,
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                    ];
                }

                foreach ($extracted['listens'] as $edge) {
                    $sig = $edge['target'].'|'.$edge['event'];
                    if (isset($seenListens[$sig])) {
                        continue;
                    }

                    $seenListens[$sig] = true;
                    $eventEdges[$module]['listens'][] = [
                        'target' => $edge['target'],
                        'event' => $edge['event'],
                        'file' => $filePath,
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                    ];
                }
            }

            foreach ($contractEdges[$module] as &$edges) {
                usort($edges, static fn (array $a, array $b): int => strcmp($a['contract'], $b['contract']));
            }
            unset($edges);

            ksort($contractEdges[$module]);
        }

        return new self($contractEdges, $eventEdges);
    }

    /**
     * @return array<string, array<int, array{contract: string, file: string, line: int, column: int}>>
     */
    public function contractEdges(string $module): array
    {
        return $this->contractEdges[$module] ?? [];
    }

    /**
     * @return array{
     *     fires: array<int, array{target: string, event: string, file: string, line: int, column: int}>,
     *     listens: array<int, array{target: string, event: string, file: string, line: int, column: int}>
     * }
     */
    public function eventEdges(string $module): array
    {
        return $this->eventEdges[$module] ?? ['fires' => [], 'listens' => []];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function contractDependencies(string $module): array
    {
        $dependencies = [];

        foreach ($this->contractEdges($module) as $target => $edges) {
            $contracts = array_values(array_unique(array_map(
                static fn (array $edge): string => $edge['contract'],
                $edges
            )));
            sort($contracts);
            $dependencies[$target] = $contracts;
        }

        ksort($dependencies);

        return $dependencies;
    }

    /**
     * @return array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}
     */
    public function eventDependencies(string $module): array
    {
        $edges = $this->eventEdges($module);

        return [
            'fires' => array_map(
                static fn (array $edge): array => ['target' => $edge['target'], 'event' => $edge['event']],
                $edges['fires']
            ),
            'listens' => array_map(
                static fn (array $edge): array => ['target' => $edge['target'], 'event' => $edge['event']],
                $edges['listens']
            ),
        ];
    }

    /**
     * @return array{
     *     contracts: array<int, array{target: string, contract: string, line: int, column: int}>,
     *     fires: array<int, array{target: string, event: string, line: int, column: int}>,
     *     listens: array<int, array{target: string, event: string, line: int, column: int}>
     * }|null
     */
    private static function extractWithAst(
        Parser $parser,
        NodeFinder $finder,
        ModuleContext $context,
        string $module,
        string $filePath,
        string $content,
        bool $isContractFile,
    ): ?array {
        try {
            $ast = $parser->parse($content);
            if (! is_array($ast)) {
                return null;
            }

            $traverser = new NodeTraverser(new NameResolver);
            $resolvedAst = $traverser->traverse($ast);
        } catch (\Throwable) {
            return null;
        }

        $contracts = [];
        $fires = [];
        $listens = [];

        if (! $isContractFile) {
            foreach ($finder->findInstanceOf($resolvedAst, Stmt\Use_::class) as $useStmt) {
                foreach ($useStmt->uses as $use) {
                    if (($use->type | $useStmt->type) !== Stmt\Use_::TYPE_NORMAL) {
                        continue;
                    }

                    $edge = self::contractEdgeFromClass($context, $module, (string) $use->name, $use, $content);
                    if ($edge !== null) {
                        $contracts[] = $edge;
                    }
                }
            }

            foreach ($finder->findInstanceOf($resolvedAst, Stmt\GroupUse::class) as $groupUse) {
                foreach ($groupUse->uses as $use) {
                    if (($use->type | $groupUse->type) !== Stmt\Use_::TYPE_NORMAL) {
                        continue;
                    }

                    $name = Name::concat($groupUse->prefix, $use->name);
                    if (! $name instanceof Name) {
                        continue;
                    }

                    $edge = self::contractEdgeFromClass($context, $module, (string) $name, $use, $content);
                    if ($edge !== null) {
                        $contracts[] = $edge;
                    }
                }
            }

            foreach ($finder->findInstanceOf($resolvedAst, FullyQualified::class) as $fqcnNode) {
                if ($fqcnNode->isSpecialClassName()) {
                    continue;
                }

                $edge = self::contractEdgeFromClass($context, $module, $fqcnNode->toString(), $fqcnNode, $content);
                if ($edge !== null) {
                    $contracts[] = $edge;
                }
            }
        }

        // Event dispatches: event(new EventClass(...))
        foreach ($finder->findInstanceOf($resolvedAst, Expr\FuncCall::class) as $funcCall) {
            if (! $funcCall->name instanceof Name || strtolower((string) $funcCall->name) !== 'event') {
                continue;
            }

            $firstArg = $funcCall->args[0]->value ?? null;
            if (! $firstArg instanceof Expr\New_ || ! $firstArg->class instanceof Name) {
                continue;
            }

            $edge = self::eventEdgeFromClass($context, $module, (string) $firstArg->class, $firstArg, $content);
            if ($edge !== null) {
                $fires[] = $edge;
            }
        }

        // Listeners: handle(EventClass $event) inside /Listeners/
        if (str_contains($filePath, '/Listeners/')) {
            foreach ($finder->findInstanceOf($resolvedAst, Stmt\ClassMethod::class) as $method) {
                if (strtolower($method->name->toString()) !== 'handle') {
                    continue;
                }

                foreach ($method->params as $param) {
                    if (! $param->type instanceof Name) {
                        continue;
                    }

                    $edge = self::eventEdgeFromClass($context, $module, (string) $param->type, $param->type, $content);
                    if ($edge !== null) {
                        $listens[] = $edge;
                    }
                }
            }
        }

        return [
            'contracts' => $contracts,
            'fires' => $fires,
            'listens' => $listens,
        ];
    }

    /**
     * @return array{
     *     contracts: array<int, array{target: string, contract: string, line: int, column: int}>,
     *     fires: array<int, array{target: string, event: string, line: int, column: int}>,
     *     listens: array<int, array{target: string, event: string, line: int, column: int}>
     * }
     */
    private static function extractWithRegex(
        ModuleContext $context,
        string $module,
        string $filePath,
        string $content,
        bool $isContractFile,
    ): array {
        $stripped = self::stripCommentsPreservingOffsets($content);
        $namespace = self::namespaceFromContent($stripped);
        $importEntries = self::importEntriesFromContent($stripped);
        $imports = [];
        foreach ($importEntries as $entry) {
            $imports[$entry['alias']] = $entry['fqcn'];
        }

        $contracts = [];
        $fires = [];
        $listens = [];

        if (! $isContractFile) {
            foreach ($importEntries as $entry) {
                $reference = $context->moduleReference($entry['fqcn'], $module);
                if ($reference === null || $reference->isSameModule || ! $reference->isContract()) {
                    continue;
                }

                $shortName = $reference->shortName();
                if (! str_ends_with($shortName, 'Interface')) {
                    continue;
                }

                $contracts[] = [
                    'target' => $reference->module,
                    'contract' => $shortName,
                    'line' => self::lineForOffset($stripped, $entry['offset']),
                    'column' => self::columnForOffset($stripped, $entry['offset']),
                ];
            }

            if (preg_match_all('/\\\\([A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+)/', $stripped, $fqcnMatches, PREG_OFFSET_CAPTURE)) {
                foreach ($fqcnMatches[1] as $match) {
                    $inlineFqcn = $match[0];
                    $offset = (int) $match[1];
                    $reference = $context->moduleReference($inlineFqcn, $module);
                    if ($reference === null || $reference->isSameModule || ! $reference->isContract()) {
                        continue;
                    }

                    $shortName = $reference->shortName();
                    if (! str_ends_with($shortName, 'Interface')) {
                        continue;
                    }

                    $contracts[] = [
                        'target' => $reference->module,
                        'contract' => $shortName,
                        'line' => self::lineForOffset($stripped, $offset),
                        'column' => self::columnForOffset($stripped, $offset),
                    ];
                }
            }
        }

        if (preg_match_all('/\bevent\s*\(\s*new\s+([\\\\A-Za-z_][\\\\A-Za-z0-9_]*)/m', $stripped, $dispatches, PREG_OFFSET_CAPTURE)) {
            foreach ($dispatches[1] as $match) {
                $fqcn = self::resolveClassName($match[0], $namespace, $imports);
                $reference = $context->moduleReference($fqcn, $module);
                if ($reference === null || $reference->isSameModule || ! $reference->isEvent()) {
                    continue;
                }

                $offset = (int) $match[1];
                $fires[] = [
                    'target' => $reference->module,
                    'event' => $reference->shortName(),
                    'line' => self::lineForOffset($stripped, $offset),
                    'column' => self::columnForOffset($stripped, $offset),
                ];
            }
        }

        if (str_contains($filePath, '/Listeners/') && preg_match_all(
            '/function\s+handle\s*\(\s*([\\\\A-Za-z_][\\\\A-Za-z0-9_]*)\s+\$[A-Za-z_][A-Za-z0-9_]*\s*\)/m',
            $stripped,
            $listenerMatches,
            PREG_OFFSET_CAPTURE
        )) {
            foreach ($listenerMatches[1] as $match) {
                $fqcn = self::resolveClassName($match[0], $namespace, $imports);
                $reference = $context->moduleReference($fqcn, $module);
                if ($reference === null || $reference->isSameModule || ! $reference->isEvent()) {
                    continue;
                }

                $offset = (int) $match[1];
                $listens[] = [
                    'target' => $reference->module,
                    'event' => $reference->shortName(),
                    'line' => self::lineForOffset($stripped, $offset),
                    'column' => self::columnForOffset($stripped, $offset),
                ];
            }
        }

        return [
            'contracts' => $contracts,
            'fires' => $fires,
            'listens' => $listens,
        ];
    }

    /**
     * @return array{target: string, contract: string, line: int, column: int}|null
     */
    private static function contractEdgeFromClass(
        ModuleContext $context,
        string $module,
        string $className,
        Node $node,
        string $content,
    ): ?array {
        $reference = $context->moduleReference($className, $module);
        if ($reference === null || $reference->isSameModule || ! $reference->isContract()) {
            return null;
        }

        $shortName = $reference->shortName();
        if (! str_ends_with($shortName, 'Interface')) {
            return null;
        }

        $pos = $node->getStartFilePos();

        return [
            'target' => $reference->module,
            'contract' => $shortName,
            'line' => max(1, $node->getStartLine()),
            'column' => $pos >= 0 ? self::columnForOffset($content, $pos) : 1,
        ];
    }

    /**
     * @return array{target: string, event: string, line: int, column: int}|null
     */
    private static function eventEdgeFromClass(
        ModuleContext $context,
        string $module,
        string $className,
        Node $node,
        string $content,
    ): ?array {
        $reference = $context->moduleReference($className, $module);
        if ($reference === null || $reference->isSameModule || ! $reference->isEvent()) {
            return null;
        }

        $pos = $node->getStartFilePos();

        return [
            'target' => $reference->module,
            'event' => $reference->shortName(),
            'line' => max(1, $node->getStartLine()),
            'column' => $pos >= 0 ? self::columnForOffset($content, $pos) : 1,
        ];
    }

    /**
     * Replace PHP comment tokens with spaces while preserving exact byte length and newlines
     * so regex scanning never sees commented-out imports and offsets stay accurate.
     */
    public static function stripCommentsPreservingOffsets(string $content): string
    {
        if (! str_contains($content, '/*') && ! str_contains($content, '//') && ! str_contains($content, '#')) {
            return $content;
        }

        $tokens = PhpToken::tokenize($content);
        $out = '';

        foreach ($tokens as $token) {
            if ($token->id === T_COMMENT || $token->id === T_DOC_COMMENT) {
                $out .= preg_replace('/[^\r\n]/', ' ', $token->text) ?? str_repeat(' ', strlen($token->text));

                continue;
            }

            $out .= $token->text;
        }

        return $out;
    }

    private static function namespaceFromContent(string $content): string
    {
        if (! preg_match('/^\s*namespace\s+([^;]+);/m', $content, $match)) {
            return '';
        }

        return trim($match[1]);
    }

    /**
     * @return array<int, array{alias: string, fqcn: string, offset: int}>
     */
    private static function importEntriesFromContent(string $content): array
    {
        $entries = [];
        preg_match_all('/^\s*use\s+([^;]+);/m', $content, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[1] as $match) {
            $rawImport = $match[0];
            $baseOffset = (int) $match[1];
            $leadingTrim = strlen($rawImport) - strlen(ltrim($rawImport));
            $import = trim($rawImport);

            if (str_starts_with($import, 'function ') || str_starts_with($import, 'const ')) {
                continue;
            }

            if (preg_match('/^([^\{]+)\{([^}]+)\}$/', $import, $groupMatch)) {
                $prefix = rtrim(ltrim(trim($groupMatch[1]), '\\'), '\\').'\\';
                foreach (explode(',', $groupMatch[2]) as $member) {
                    $member = trim($member);
                    if ($member === '' || str_starts_with($member, 'function ') || str_starts_with($member, 'const ')) {
                        continue;
                    }

                    $parts = preg_split('/\s+as\s+/i', $member) ?: [];
                    $fqcn = $prefix.ltrim(trim($parts[0]), '\\');
                    $alias = trim($parts[1] ?? '');
                    if ($alias === '') {
                        $segments = explode('\\', $fqcn);
                        $alias = end($segments);
                    }

                    $entries[] = [
                        'alias' => $alias,
                        'fqcn' => $fqcn,
                        'offset' => $baseOffset + $leadingTrim,
                    ];
                }

                continue;
            }

            $parts = preg_split('/\s+as\s+/i', $import) ?: [];
            $fqcn = ltrim(trim($parts[0]), '\\');
            if ($fqcn === '') {
                continue;
            }

            $alias = trim($parts[1] ?? '');
            if ($alias === '') {
                $segments = explode('\\', $fqcn);
                $alias = end($segments);
            }

            $entries[] = [
                'alias' => $alias,
                'fqcn' => $fqcn,
                'offset' => $baseOffset + $leadingTrim,
            ];
        }

        return $entries;
    }

    /**
     * @param  array<string, string>  $imports
     */
    private static function resolveClassName(string $className, string $namespace, array $imports): string
    {
        $className = trim($className);
        if ($className === '') {
            return '';
        }

        if (str_starts_with($className, '\\')) {
            return ltrim($className, '\\');
        }

        if (isset($imports[$className])) {
            return $imports[$className];
        }

        if (str_contains($className, '\\')) {
            [$firstSegment, $rest] = explode('\\', $className, 2);
            if (isset($imports[$firstSegment])) {
                return rtrim($imports[$firstSegment], '\\').'\\'.$rest;
            }

            return $namespace === '' ? $className : $namespace.'\\'.$className;
        }

        return $namespace === '' ? $className : $namespace.'\\'.$className;
    }

    public static function lineForOffset(string $content, int $offset): int
    {
        return substr_count(substr($content, 0, max(0, $offset)), "\n") + 1;
    }

    public static function columnForOffset(string $content, int $offset): int
    {
        $prefix = substr($content, 0, max(0, $offset));
        $lastNewline = strrpos($prefix, "\n");

        if ($lastNewline === false) {
            return strlen($prefix) + 1;
        }

        return strlen($prefix) - $lastNewline;
    }
}
