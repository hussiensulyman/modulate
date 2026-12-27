<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

final class TableOwnershipResolver
{
    /**
     * @var array<string, array<int, string>>
     */
    private array $modelTables = [];

    /**
     * @var array<string, array<int, string>>
     */
    private array $implicitModelTables = [];

    /**
     * @param  array<int, string>  $moduleNames
     */
    public function __construct(
        private readonly ModuleContext $context,
        private readonly array $moduleNames,
    ) {
        $this->discoverModelTables();
    }

    /**
     * @return array{owner: string, certainty: 'certain'|'heuristic', reason: string}|null
     */
    public function resolve(string $table, ?string $currentModule): ?array
    {
        $normalized = ModuleContext::normalizeTableName($table);
        if ($normalized === '') {
            return null;
        }

        $configuredOwnership = $this->context->tableOwnership();
        if (isset($configuredOwnership[$normalized])) {
            $owner = $configuredOwnership[$normalized];
            if ($currentModule !== null && strcasecmp($owner, $currentModule) === 0) {
                return null;
            }

            return [
                'owner' => $owner,
                'certainty' => 'certain',
                'reason' => 'explicit table_ownership config',
            ];
        }

        $modelOwners = $this->modelTables[$normalized] ?? [];
        if ($modelOwners !== []) {
            if ($this->containsModule($modelOwners, $currentModule)) {
                return null;
            }

            if (count($modelOwners) === 1) {
                return [
                    'owner' => $modelOwners[0],
                    'certainty' => 'certain',
                    'reason' => 'model $table declaration',
                ];
            }

            return [
                'owner' => implode(', ', $modelOwners),
                'certainty' => 'heuristic',
                'reason' => 'multiple modules declare this $table',
            ];
        }

        $implicitOwners = $this->implicitModelTables[$normalized] ?? [];
        if ($implicitOwners !== []) {
            if ($this->containsModule($implicitOwners, $currentModule)) {
                return null;
            }

            if (count($implicitOwners) === 1) {
                return [
                    'owner' => $implicitOwners[0],
                    'certainty' => 'certain',
                    'reason' => 'implicit Eloquent model table',
                ];
            }

            return [
                'owner' => implode(', ', $implicitOwners),
                'certainty' => 'heuristic',
                'reason' => 'multiple models infer this table name',
            ];
        }

        $exactMatches = [];
        $prefixMatches = [];

        foreach ($this->moduleNames as $moduleName) {
            $snake = $this->snakeCase($moduleName);
            $plural = Str::plural($snake);
            if ($normalized === $snake || $normalized === $plural || $normalized === $snake.'s') {
                $exactMatches[] = $moduleName;
            } elseif (
                str_starts_with($normalized, $snake.'_')
                || str_starts_with($normalized, $plural.'_')
                || str_starts_with($normalized, $snake.'s_')
            ) {
                $prefixMatches[] = $moduleName;
            }
        }

        if ($exactMatches !== []) {
            if ($this->containsModule($exactMatches, $currentModule)) {
                return null;
            }

            if (count($exactMatches) === 1) {
                return [
                    'owner' => $exactMatches[0],
                    'certainty' => 'certain',
                    'reason' => 'module naming convention',
                ];
            }

            return [
                'owner' => implode(', ', $exactMatches),
                'certainty' => 'heuristic',
                'reason' => 'ambiguous module naming match',
            ];
        }

        if ($prefixMatches !== []) {
            if ($this->containsModule($prefixMatches, $currentModule)) {
                return null;
            }

            return [
                'owner' => implode(', ', $prefixMatches),
                'certainty' => 'heuristic',
                'reason' => 'table prefix heuristic (ambiguous)',
            ];
        }

        return null;
    }

    private function discoverModelTables(): void
    {
        $explicit = [];
        $implicit = [];

        foreach ($this->moduleNames as $moduleName) {
            $modelsPath = $this->context->modulePath($moduleName).'/Models';
            if (! is_dir($modelsPath)) {
                continue;
            }

            $finder = (new Finder)
                ->files()
                ->name('*.php')
                ->notName('*.blade.php')
                ->in($modelsPath)
                ->sortByName();

            foreach ($finder as $file) {
                $rawContent = $file->getContents();
                $content = DependencyGraph::stripCommentsPreservingOffsets($rawContent);

                if (preg_match('/protected\s+(?:\??string\s+)?\$table\s*=\s*[\'"]([a-zA-Z0-9_\.]+)[\'"]\s*;/', $content, $match)) {
                    $table = ModuleContext::normalizeTableName($match[1]);
                    if ($table !== '') {
                        $explicit[$table] ??= [];
                        if (! in_array($moduleName, $explicit[$table], true)) {
                            $explicit[$table][] = $moduleName;
                        }
                    }

                    continue;
                }

                // Infer standard Eloquent table name when class explicitly extends an Eloquent base.
                if (preg_match('/\bclass\s+([A-Za-z_][A-Za-z0-9_]*)\s+extends\s+([\\\\A-Za-z_][\\\\A-Za-z0-9_]*)/', $content, $classMatch)) {
                    $baseParts = explode('\\', $classMatch[2]);
                    $baseShort = end($baseParts);
                    if (in_array($baseShort, ['Model', 'Authenticatable', 'Pivot', 'BaseModel'], true)) {
                        $inferred = Str::snake(Str::pluralStudly($classMatch[1]));
                        if ($inferred !== '') {
                            $implicit[$inferred] ??= [];
                            if (! in_array($moduleName, $implicit[$inferred], true)) {
                                $implicit[$inferred][] = $moduleName;
                            }
                        }
                    }
                }
            }
        }

        $this->modelTables = $explicit;
        $this->implicitModelTables = $implicit;
    }

    /**
     * @param  array<int, string>  $owners
     */
    private function containsModule(array $owners, ?string $currentModule): bool
    {
        if ($currentModule === null || $currentModule === '') {
            return false;
        }

        foreach ($owners as $owner) {
            if (strcasecmp($owner, $currentModule) === 0) {
                return true;
            }
        }

        return false;
    }

    private function snakeCase(string $value): string
    {
        $snake = preg_replace('/(?<!^)[A-Z]/', '_$0', $value);

        return strtolower($snake ?? $value);
    }
}
