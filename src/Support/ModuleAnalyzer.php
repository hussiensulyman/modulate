<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Support\Str;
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
            if (preg_match('/\binterface\s+([A-Za-z0-9_]+)\b/', $file->getContents(), $match)) {
                $contracts[] = $match[1];
            }
        }

        return $contracts;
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
     * Detect directed circular contract dependencies across modules (e.g. A -> B -> A).
     *
     * @return array<int, array<int, string>>
     */
    public function detectCircularDependencies(): array
    {
        $modules = $this->discoverModules();
        $adjacency = [];

        foreach ($modules as $module) {
            $adjacency[$module] = array_keys($this->contractDependencies($module));
            sort($adjacency[$module]);
        }

        $cycles = [];
        $seenCycles = [];

        foreach ($modules as $start) {
            $this->dfsCycles($start, $start, [$start], [], $adjacency, $cycles, $seenCycles);
        }

        return $cycles;
    }

    /**
     * @param  array<int, string>  $path
     * @param  array<string, bool>  $visitedOnPath
     * @param  array<string, array<int, string>>  $adjacency
     * @param  array<int, array<int, string>>  $cycles
     * @param  array<string, bool>  $seenCycles
     */
    private function dfsCycles(
        string $start,
        string $current,
        array $path,
        array $visitedOnPath,
        array $adjacency,
        array &$cycles,
        array &$seenCycles
    ): void {
        $visitedOnPath[$current] = true;

        foreach ($adjacency[$current] ?? [] as $neighbor) {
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

            $nextPath = $path;
            $nextPath[] = $neighbor;
            $this->dfsCycles($start, $neighbor, $nextPath, $visitedOnPath, $adjacency, $cycles, $seenCycles);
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

        $contracts = [];

        foreach ($finder as $file) {
            $content = $file->getContents();
            if (! preg_match('/\binterface\s+([A-Za-z0-9_]+)\b/', $content, $interfaceMatch)) {
                continue;
            }

            $methods = [];
            preg_match_all(
                '/public\s+function\s+([A-Za-z0-9_]+)\s*\(([^)]*)\)\s*:\s*([^;{]+)\s*;/m',
                $content,
                $methodMatches,
                PREG_SET_ORDER
            );

            foreach ($methodMatches as $methodMatch) {
                $signature = sprintf(
                    '%s(%s): %s',
                    $methodMatch[1],
                    trim($methodMatch[2]),
                    trim($methodMatch[3])
                );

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
            $content = (string) file_get_contents($path);

            preg_match_all(
                "/foreignId\\('([A-Za-z0-9_]+)'\\)\\s*->\\s*constrained\\('([A-Za-z0-9_]+)'\\)/",
                $content,
                $matches,
                PREG_SET_ORDER
            );

            foreach ($matches as $match) {
                $candidates[] = sprintf('%s -> %s.id', $match[1], $match[2]);
            }

            preg_match_all(
                "/foreign\\('([A-Za-z0-9_]+)'\\).*?->on\\('([A-Za-z0-9_]+)'\\)/s",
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
