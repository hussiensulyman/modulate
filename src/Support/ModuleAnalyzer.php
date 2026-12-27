<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Support\Str;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard as PrettyPrinter;
use Symfony\Component\Finder\Finder;

class ModuleAnalyzer
{
    private readonly ModuleContext $context;

    private ?DependencyGraph $graph;

    private readonly ?PhpFileParser $fileParser;

    public function __construct(?ModuleContext $context = null, ?DependencyGraph $graph = null, ?PhpFileParser $fileParser = null)
    {
        $this->context = $context ?? ModuleContext::fromConfig();
        $this->graph = $graph;
        $this->fileParser = $fileParser;
    }

    public function dependencyGraph(): DependencyGraph
    {
        if ($this->graph === null) {
            $this->graph = DependencyGraph::build($this->context, null, $this->fileParser);
        }

        return $this->graph;
    }

    /**
     * @return array<int, string>
     */
    public function discoverModules(): array
    {
        return $this->context->discoverModules();
    }

    public function context(): ModuleContext
    {
        return $this->context;
    }

    public function modulesRoot(): string
    {
        return $this->context->root();
    }

    public function modulePath(string $module): string
    {
        return $this->context->modulePath($module);
    }

    public function moduleNamespace(string $module): string
    {
        return $this->context->moduleNamespace($module);
    }

    public function moduleProviderClass(string $module): string
    {
        return $this->context->moduleProviderClass($module);
    }

    public function moduleProviderPath(string $module): string
    {
        return $this->context->moduleProviderPath($module);
    }

    public function contractsFolder(): string
    {
        return $this->context->contractsFolder();
    }

    /**
     * Return contract interface short names discovered in the module's contracts folder.
     *
     * @return array<int, string>
     */
    public function moduleContracts(string $module): array
    {
        $contractsPath = $this->modulePath($module).'/'.$this->contractsFolder();
        if (! is_dir($contractsPath)) {
            return [];
        }

        $finder = (new Finder)
            ->files()
            ->name('*.php')
            ->notName('*.blade.php')
            ->in($contractsPath)
            ->sortByName();

        $contracts = [];

        foreach ($finder as $file) {
            $stripped = DependencyGraph::stripCommentsPreservingOffsets($file->getContents());
            if (preg_match_all('/\binterface\s+([A-Za-z0-9_]+)\b/', $stripped, $matches)) {
                foreach ($matches[1] as $name) {
                    $contracts[] = $name;
                }
            }
        }

        return array_values(array_unique($contracts));
    }

    /**
     * Return full contract FQCNs (including nested sub-namespaces inside Contracts/).
     *
     * @return array<int, array{short: string, fqcn: string}>
     */
    public function moduleContractClasses(string $module): array
    {
        $contractsPath = $this->modulePath($module).'/'.$this->contractsFolder();
        if (! is_dir($contractsPath)) {
            return [];
        }

        $defaultNs = $this->moduleNamespace($module).'\\'.str_replace('/', '\\', $this->contractsFolder());
        $finder = (new Finder)
            ->files()
            ->name('*.php')
            ->notName('*.blade.php')
            ->in($contractsPath)
            ->sortByName();

        $classes = [];
        $seen = [];

        foreach ($finder as $file) {
            $stripped = DependencyGraph::stripCommentsPreservingOffsets($file->getContents());
            $ns = $defaultNs;
            if (preg_match('/^\s*namespace\s+([^;]+);/m', $stripped, $nsMatch)) {
                $ns = ltrim(trim($nsMatch[1]), '\\');
            }

            if (preg_match_all('/\binterface\s+([A-Za-z0-9_]+)\b/', $stripped, $matches)) {
                foreach ($matches[1] as $short) {
                    $fqcn = $ns.'\\'.$short;
                    if (isset($seen[$fqcn])) {
                        continue;
                    }
                    $seen[$fqcn] = true;
                    $classes[] = ['short' => $short, 'fqcn' => $fqcn];
                }
            }
        }

        return $classes;
    }

    /**
     * Same-module domain events dispatched by $module (needed for broker publishing during extraction).
     *
     * @return array<int, array{event: string, class: string, file: string, line: int, column: int}>
     */
    public function ownedDispatchedEvents(string $module): array
    {
        return $this->dependencyGraph()->ownedDispatchedEvents($module);
    }

    /**
     * Other modules that depend on $module's published contracts.
     *
     * @return array<string, array<int, string>>
     */
    public function inboundContractConsumers(string $module): array
    {
        $consumers = [];

        foreach ($this->discoverModules() as $other) {
            if (strcasecmp($other, $module) === 0) {
                continue;
            }

            $deps = $this->contractDependencies($other);
            foreach ($deps as $target => $contracts) {
                if (strcasecmp($target, $module) === 0 && $contracts !== []) {
                    $consumers[$other] = $contracts;
                }
            }
        }

        ksort($consumers);

        return $consumers;
    }

    /**
     * Other modules that listen to domain events owned by $module.
     *
     * @return array<string, array<int, string>>
     */
    public function inboundEventListeners(string $module): array
    {
        $subscribers = [];

        foreach ($this->discoverModules() as $other) {
            if (strcasecmp($other, $module) === 0) {
                continue;
            }

            $events = $this->eventDependencies($other);
            $matched = [];
            foreach ($events['listens'] as $edge) {
                if (strcasecmp($edge['target'], $module) === 0) {
                    $matched[] = $edge['event'];
                }
            }

            if ($matched !== []) {
                sort($matched);
                $subscribers[$other] = array_values(array_unique($matched));
            }
        }

        ksort($subscribers);

        return $subscribers;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function contractDependencies(string $module): array
    {
        return $this->dependencyGraph()->contractDependencies($module);
    }

    /**
     * @return array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}
     */
    public function eventDependencies(string $module): array
    {
        return $this->dependencyGraph()->eventDependencies($module);
    }

    /**
     * Detect directed circular contract dependencies across modules using Tarjan's
     * O(V + E) strongly connected components algorithm followed by capped elementary
     * cycle extraction per SCC (preventing exponential blowup on dense legacy graphs).
     *
     * @return array<int, array<int, string>>
     */
    public function detectCircularDependencies(int $maxCycles = 50): array
    {
        $modules = $this->discoverModules();
        $adjacency = [];

        foreach ($modules as $module) {
            $adjacency[$module] = array_keys($this->contractDependencies($module));
            sort($adjacency[$module]);
        }

        $sccs = $this->tarjanStronglyConnectedComponents($modules, $adjacency);
        $cycles = [];
        $seenCycles = [];

        foreach ($sccs as $component) {
            if (count($component) < 2) {
                continue;
            }

            sort($component);
            $componentSet = array_fill_keys($component, true);
            $subAdjacency = [];
            foreach ($component as $node) {
                $subAdjacency[$node] = array_values(array_filter(
                    $adjacency[$node] ?? [],
                    static fn (string $n): bool => isset($componentSet[$n])
                ));
            }

            foreach ($component as $start) {
                if (count($cycles) >= $maxCycles) {
                    break 2;
                }

                $this->dfsCyclesCapped($start, $start, [$start], [], $subAdjacency, $cycles, $seenCycles, $maxCycles);
            }
        }

        return $cycles;
    }

    /**
     * Compute strongly connected components in O(V + E) using Tarjan's algorithm.
     *
     * @param  array<int, string>  $nodes
     * @param  array<string, array<int, string>>  $adjacency
     * @return array<int, array<int, string>>
     */
    private function tarjanStronglyConnectedComponents(array $nodes, array $adjacency): array
    {
        $index = 0;
        /** @var array<string, int> $indices */
        $indices = [];
        /** @var array<string, int> $lowlink */
        $lowlink = [];
        /** @var array<int, string> $stack */
        $stack = [];
        /** @var array<string, bool> $onStack */
        $onStack = [];
        /** @var array<int, array<int, string>> $components */
        $components = [];

        $strongConnect = static function (string $v) use (
            &$strongConnect,
            &$index,
            &$indices,
            &$lowlink,
            &$stack,
            &$onStack,
            &$components,
            $adjacency
        ): void {
            $indices[$v] = $index;
            $lowlink[$v] = $index;
            $index++;
            $stack[] = $v;
            $onStack[$v] = true;

            foreach ($adjacency[$v] ?? [] as $w) {
                if (! isset($indices[$w])) {
                    $strongConnect($w);
                    $lowlink[$v] = min($lowlink[$v], $lowlink[$w]);
                } elseif (($onStack[$w] ?? false) === true) {
                    $lowlink[$v] = min($lowlink[$v], $indices[$w]);
                }
            }

            if ($lowlink[$v] === $indices[$v]) {
                $component = [];
                do {
                    $w = array_pop($stack);
                    if ($w === null) {
                        break;
                    }
                    $onStack[$w] = false;
                    $component[] = $w;
                } while ($w !== $v);

                $components[] = $component;
            }
        };

        foreach ($nodes as $node) {
            if (! isset($indices[$node])) {
                $strongConnect($node);
            }
        }

        return $components;
    }

    /**
     * @param  array<int, string>  $path
     * @param  array<string, bool>  $visitedOnPath
     * @param  array<string, array<int, string>>  $adjacency
     * @param  array<int, array<int, string>>  $cycles
     * @param  array<string, bool>  $seenCycles
     */
    private function dfsCyclesCapped(
        string $start,
        string $current,
        array $path,
        array $visitedOnPath,
        array $adjacency,
        array &$cycles,
        array &$seenCycles,
        int $maxCycles,
    ): void {
        if (count($cycles) >= $maxCycles) {
            return;
        }

        $visitedOnPath[$current] = true;

        foreach ($adjacency[$current] ?? [] as $neighbor) {
            if (count($cycles) >= $maxCycles) {
                return;
            }

            if ($neighbor === $start && count($path) >= 2) {
                $canonical = $this->canonicalizeCycle($path);
                $signature = implode(' -> ', $canonical);
                if (! isset($seenCycles[$signature])) {
                    $seenCycles[$signature] = true;
                    $cycles[] = $canonical;
                }

                continue;
            }

            if (isset($visitedOnPath[$neighbor])) {
                continue;
            }

            // Only follow nodes lexicographically >= $start to avoid redundant rotations.
            if (strcmp($neighbor, $start) < 0) {
                continue;
            }

            $nextPath = $path;
            $nextPath[] = $neighbor;
            $this->dfsCyclesCapped($start, $neighbor, $nextPath, $visitedOnPath, $adjacency, $cycles, $seenCycles, $maxCycles);
        }
    }

    /**
     * Rotate cycle so lexicographically smallest module appears first and close the loop.
     *
     * @param  array<int, string>  $nodes
     * @return array<int, string>
     */
    private function canonicalizeCycle(array $nodes): array
    {
        $minIndex = 0;
        $count = count($nodes);

        for ($i = 1; $i < $count; $i++) {
            if (strcmp($nodes[$i], $nodes[$minIndex]) < 0) {
                $minIndex = $i;
            }
        }

        $rotated = array_merge(array_slice($nodes, $minIndex), array_slice($nodes, 0, $minIndex));
        $rotated[] = $rotated[0];

        return $rotated;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function exposedContractsWithMethods(string $module): array
    {
        $contractsPath = $this->modulePath($module).'/'.$this->contractsFolder();
        if (! is_dir($contractsPath)) {
            return [];
        }

        $finder = (new Finder)
            ->files()
            ->name('*.php')
            ->notName('*.blade.php')
            ->in($contractsPath)
            ->sortByName();

        $parser = class_exists(ParserFactory::class) ? ($this->fileParser ?? new PhpFileParser) : null;
        $printer = $parser !== null ? new PrettyPrinter : null;
        $nodeFinder = $parser !== null ? new NodeFinder : null;
        $contracts = [];

        foreach ($finder as $file) {
            $path = ModuleContext::normalizePath($file->getRealPath() ?: $file->getPathname());
            $content = $file->getContents();

            if ($parser !== null) {
                $parsed = $parser->parse($path, $content);
                if (is_array($parsed['ast'])) {
                    foreach ($nodeFinder->findInstanceOf($parsed['ast'], Stmt\Interface_::class) as $iface) {
                        if (! $iface->name instanceof Identifier) {
                            continue;
                        }

                        $methods = [];
                        foreach ($iface->getMethods() as $method) {
                            $params = array_map(
                                static fn ($param): string => $printer->prettyPrint([$param]),
                                $method->params
                            );
                            $returnType = $method->returnType !== null
                                ? ': '.$printer->prettyPrint([$method->returnType])
                                : '';
                            $sig = sprintf('%s(%s)%s', $method->name->toString(), implode(', ', $params), $returnType);
                            $methods[] = preg_replace('/\s+/', ' ', $sig) ?? $sig;
                        }

                        $contracts[$iface->name->toString()] = $methods;
                    }

                    continue;
                }
            }

            $stripped = DependencyGraph::stripCommentsPreservingOffsets($content);
            if (! preg_match('/\binterface\s+([A-Za-z0-9_]+)\b/', $stripped, $interfaceMatch)) {
                continue;
            }

            $methods = [];
            preg_match_all(
                '/(?:public\s+)?function\s+([A-Za-z0-9_]+)\s*\(([^)]*)\)(?:\s*:\s*([^;{]+))?\s*;/ms',
                $stripped,
                $methodMatches,
                PREG_SET_ORDER
            );

            foreach ($methodMatches as $methodMatch) {
                $returnPart = isset($methodMatch[3]) && trim($methodMatch[3]) !== '' ? ': '.trim($methodMatch[3]) : '';
                $signature = sprintf('%s(%s)%s', $methodMatch[1], trim($methodMatch[2]), $returnPart);
                $methods[] = preg_replace('/\s+/', ' ', $signature) ?? $signature;
            }

            $contracts[$interfaceMatch[1]] = $methods;
        }

        return $contracts;
    }

    /**
     * @return array<int, string>
     */
    public function migrationFiles(string $module): array
    {
        $migrationsPath = $this->modulePath($module).'/Migrations';
        if (! is_dir($migrationsPath)) {
            return [];
        }

        $finder = (new Finder)
            ->files()
            ->name('*.php')
            ->in($migrationsPath)
            ->sortByName();

        $files = [];
        foreach ($finder as $file) {
            $files[] = $file->getRealPath() ?: $file->getPathname();
        }

        return $files;
    }

    /**
     * @return array<int, string>
     */
    public function foreignKeyCandidates(string $module): array
    {
        $candidates = [];

        foreach ($this->migrationFiles($module) as $path) {
            $content = DependencyGraph::stripCommentsPreservingOffsets((string) file_get_contents($path));

            // foreignId/foreignUuid/foreignUlid('col')->constrained('table'?)
            preg_match_all(
                '/(?:foreignId|foreignUuid|foreignUlid)\(\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*\)\s*->\s*constrained\(\s*(?:[\'"]([A-Za-z0-9_]+)[\'"])?\s*\)/',
                $content,
                $matches,
                PREG_SET_ORDER
            );

            foreach ($matches as $match) {
                $column = $match[1];
                $table = isset($match[2])
                    ? $match[2]
                    : Str::plural((string) preg_replace('/_id$/', '', $column));
                $candidates[] = sprintf('%s -> %s.id', $column, $table);
            }

            // foreignIdFor(User::class)
            preg_match_all(
                '/foreignIdFor\(\s*([\\\\A-Za-z0-9_]+)::class(?:\s*,\s*[\'"]([A-Za-z0-9_]+)[\'"])?\s*\)/',
                $content,
                $idForMatches,
                PREG_SET_ORDER
            );

            foreach ($idForMatches as $match) {
                $parts = explode('\\', $match[1]);
                $modelShort = end($parts);
                $column = $match[2] ?? Str::snake($modelShort).'_id';
                $table = Str::snake(Str::pluralStudly($modelShort));
                $candidates[] = sprintf('%s -> %s.id', $column, $table);
            }

            // Legacy foreign('col')->references('id')->on('table')
            preg_match_all(
                '/foreign\(\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*\).*?->on\(\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*\)/s',
                $content,
                $legacyMatches,
                PREG_SET_ORDER
            );

            foreach ($legacyMatches as $match) {
                $candidates[] = sprintf('%s -> %s.id', $match[1], $match[2]);
            }
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @return array<int, string>
     */
    public function moduleTestDirectories(string $module): array
    {
        $base = $this->modulePath($module).'/Tests';
        $dirs = [];

        foreach (['Unit', 'Feature', 'E2E'] as $type) {
            if (is_dir($base.'/'.$type)) {
                $dirs[] = $base.'/'.$type;
            }
        }

        return $dirs;
    }

    public function contractEndpointSuggestion(string $module, string $signature): string
    {
        preg_match('/^([A-Za-z0-9_]+)/', $signature, $method);
        preg_match('/\(([^)]*)\)/', $signature, $params);

        $methodName = strtolower($method[1] ?? 'call');
        $paramsString = strtolower(trim($params[1] ?? ''));

        $moduleSlug = Str::kebab(Str::pluralStudly($module));

        $httpVerb = str_starts_with($methodName, 'find')
            || str_starts_with($methodName, 'get')
            || str_starts_with($methodName, 'list')
            ? 'GET'
            : 'POST';

        $path = '/api/'.$moduleSlug;

        if (str_contains($paramsString, '$id')) {
            $path .= '/{id}';
        } elseif (str_contains($paramsString, '$userid')) {
            $path = '/api/users/{userId}/'.$moduleSlug;
        }

        return sprintf('%s %s', $httpVerb, $path);
    }
}
