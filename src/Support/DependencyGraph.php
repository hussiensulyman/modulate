<?php

declare(strict_types=1);

namespace Modulate\Support;

use Modulate\Support\Ast\DependencyGraphNodeVisitor;
use PhpParser\NodeTraverser;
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
     * @param  array<string, array<int, array{event: string, class: string, file: string, line: int, column: int}>>  $ownedEvents
     */
    private function __construct(
        private readonly array $contractEdges,
        private readonly array $eventEdges,
        private readonly array $ownedEvents = [],
    ) {}

    /**
     * Construct a graph directly from pre-extracted edge maps (used by ModuleScanPipeline).
     *
     * @param  array<string, array<string, array<int, array{contract: string, file: string, line: int, column: int}>>>  $contractEdges
     * @param  array<string, array{
     *     fires: array<int, array{target: string, event: string, file: string, line: int, column: int}>,
     *     listens: array<int, array{target: string, event: string, file: string, line: int, column: int}>
     * }>  $eventEdges
     * @param  array<string, array<int, array{event: string, class: string, file: string, line: int, column: int}>>  $ownedEvents
     */
    public static function fromRaw(array $contractEdges, array $eventEdges, array $ownedEvents = []): self
    {
        return new self($contractEdges, $eventEdges, $ownedEvents);
    }

    public static function build(ModuleContext $context, ?bool $useAst = null, ?PhpFileParser $fileParser = null): self
    {
        $shouldUseAst = $useAst ?? (bool) config('modulate.use_ast', true);
        $canUseAst = $shouldUseAst && class_exists(ParserFactory::class);

        $contractEdges = [];
        $eventEdges = [];
        $ownedEvents = [];

        if (! $context->exists()) {
            return new self([], [], []);
        }

        $excludeDirs = $context->excludePaths();
        $parser = $canUseAst ? ($fileParser ?? new PhpFileParser) : null;

        foreach ($context->discoverModules() as $module) {
            $contractEdges[$module] = [];
            $eventEdges[$module] = ['fires' => [], 'listens' => []];
            $ownedEvents[$module] = [];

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
            $seenOwned = [];

            foreach ($finder as $file) {
                $filePath = ModuleContext::normalizePath($file->getRealPath() ?: $file->getPathname());
                $content = $file->getContents();

                $extracted = null;
                if ($parser !== null) {
                    $extracted = self::extractWithAst($parser, $context, $module, $filePath, $content);
                }

                if ($extracted === null) {
                    $extracted = self::extractWithRegex($context, $module, $filePath, $content);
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

                foreach ($extracted['owned'] as $edge) {
                    $sig = $edge['class'];
                    if (isset($seenOwned[$sig])) {
                        continue;
                    }

                    $seenOwned[$sig] = true;
                    $ownedEvents[$module][] = [
                        'event' => $edge['event'],
                        'class' => $edge['class'],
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

        return new self($contractEdges, $eventEdges, $ownedEvents);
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
     * Same-module domain events dispatched by $module (for microservices extraction).
     *
     * @return array<int, array{event: string, class: string, file: string, line: int, column: int}>
     */
    public function ownedDispatchedEvents(string $module): array
    {
        return $this->ownedEvents[$module] ?? [];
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
     *     listens: array<int, array{target: string, event: string, line: int, column: int}>,
     *     owned: array<int, array{event: string, class: string, line: int, column: int}>
     * }|null
     */
    private static function extractWithAst(
        PhpFileParser $parser,
        ModuleContext $context,
        string $module,
        string $filePath,
        string $content,
    ): ?array {
        $parsed = $parser->parse($filePath, $content);
        if (! is_array($parsed['ast'])) {
            return null;
        }

        $visitor = new DependencyGraphNodeVisitor($context, $filePath, $module, $content);
        $traverser = new NodeTraverser($visitor);
        $traverser->traverse($parsed['ast']);

        return [
            'contracts' => $visitor->contracts,
            'fires' => $visitor->fires,
            'listens' => $visitor->listens,
            'owned' => $visitor->ownedEvents,
        ];
    }

    /**
     * @return array{
     *     contracts: array<int, array{target: string, contract: string, line: int, column: int}>,
     *     fires: array<int, array{target: string, event: string, line: int, column: int}>,
     *     listens: array<int, array{target: string, event: string, line: int, column: int}>,
     *     owned: array<int, array{event: string, class: string, line: int, column: int}>
     * }
     */
    private static function extractWithRegex(
        ModuleContext $context,
        string $module,
        string $filePath,
        string $content,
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
        $owned = [];

        foreach ($importEntries as $entry) {
            $reference = $context->moduleReference($entry['fqcn'], $module);
            if ($reference === null || $reference->isSameModule || ! $reference->isContract()) {
                continue;
            }

            $contracts[] = [
                'target' => $reference->module,
                'contract' => $reference->shortName(),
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

                $contracts[] = [
                    'target' => $reference->module,
                    'contract' => $reference->shortName(),
                    'line' => self::lineForOffset($stripped, $offset),
                    'column' => self::columnForOffset($stripped, $offset),
                ];
            }
        }

        // event(new EventClass(...)) and Event::dispatch(new EventClass(...))
        if (preg_match_all('/\b(?:event|Event::dispatch)\s*\(\s*new\s+([\\\\A-Za-z_][\\\\A-Za-z0-9_]*)/m', $stripped, $dispatches, PREG_OFFSET_CAPTURE)) {
            foreach ($dispatches[1] as $match) {
                $fqcn = self::resolveClassName($match[0], $namespace, $imports);
                $reference = $context->moduleReference($fqcn, $module);
                if ($reference === null || ! $reference->isEvent()) {
                    continue;
                }

                $offset = (int) $match[1];
                $line = self::lineForOffset($stripped, $offset);
                $column = self::columnForOffset($stripped, $offset);

                if ($reference->isSameModule) {
                    $owned[] = ['event' => $reference->shortName(), 'class' => $reference->className, 'line' => $line, 'column' => $column];
                } else {
                    $fires[] = ['target' => $reference->module, 'event' => $reference->shortName(), 'line' => $line, 'column' => $column];
                }
            }
        }

        // EventClass::dispatch*(...)
        if (preg_match_all('/([\\\\A-Za-z_][\\\\A-Za-z0-9_]*)::(?:dispatch|dispatchIf|dispatchUnless|dispatchSync|dispatchAfterResponse)\s*\(/i', $stripped, $staticDispatches, PREG_OFFSET_CAPTURE)) {
            foreach ($staticDispatches[1] as $match) {
                $fqcn = self::resolveClassName($match[0], $namespace, $imports);
                $reference = $context->moduleReference($fqcn, $module);
                if ($reference === null || ! $reference->isEvent()) {
                    continue;
                }

                $offset = (int) $match[1];
                $line = self::lineForOffset($stripped, $offset);
                $column = self::columnForOffset($stripped, $offset);

                if ($reference->isSameModule) {
                    $owned[] = ['event' => $reference->shortName(), 'class' => $reference->className, 'line' => $line, 'column' => $column];
                } else {
                    $fires[] = ['target' => $reference->module, 'event' => $reference->shortName(), 'line' => $line, 'column' => $column];
                }
            }
        }

        // Listeners: handle(...) or __invoke(...) including union types
        if (str_contains($filePath, '/Listeners/') && preg_match_all(
            '/function\s+(?:handle|__invoke)\s*\(\s*([\\\\A-Za-z_][\\\\A-Za-z0-9_|]*)\s+\$[A-Za-z_][A-Za-z0-9_]*/m',
            $stripped,
            $listenerMatches,
            PREG_OFFSET_CAPTURE
        )) {
            foreach ($listenerMatches[1] as $match) {
                $offset = (int) $match[1];
                foreach (explode('|', $match[0]) as $typePart) {
                    $fqcn = self::resolveClassName($typePart, $namespace, $imports);
                    $reference = $context->moduleReference($fqcn, $module);
                    if ($reference === null || $reference->isSameModule || ! $reference->isEvent()) {
                        continue;
                    }

                    $listens[] = [
                        'target' => $reference->module,
                        'event' => $reference->shortName(),
                        'line' => self::lineForOffset($stripped, $offset),
                        'column' => self::columnForOffset($stripped, $offset),
                    ];
                }
            }
        }

        return [
            'contracts' => $contracts,
            'fires' => $fires,
            'listens' => $listens,
            'owned' => $owned,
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
