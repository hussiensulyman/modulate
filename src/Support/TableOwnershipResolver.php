<?php

declare(strict_types=1);

namespace Modulate\Support;

use Symfony\Component\Finder\Finder;

final class TableOwnershipResolver
{
    /**
     * @var array<string, array<int, string>>
     */
    private array $modelTables = [];

    /**
     * @param  array<int, string>  $moduleNames
     */
    public function __construct(
        private readonly ModuleContext $context,
        private readonly array $moduleNames,
    ) {
        $this->modelTables = $this->discoverModelTables();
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

        $exactMatches = [];
        $prefixMatches = [];

        foreach ($this->moduleNames as $moduleName) {
            $snake = $this->snakeCase($moduleName);
            if ($normalized === $snake || $normalized === $snake.'s') {
                $exactMatches[] = $moduleName;
            } elseif (
                str_starts_with($normalized, $snake.'_')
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

    /**
     * @return array<string, array<int, string>>
     */
    private function discoverModelTables(): array
    {
        $map = [];

        foreach ($this->moduleNames as $moduleName) {
            $modelsPath = $this->context->modulePath($moduleName).'/Models';
            if (! is_dir($modelsPath)) {
                continue;
            }

            $finder = (new Finder)
                ->files()
                ->name('*.php')
                ->in($modelsPath)
                ->sortByName();

            foreach ($finder as $file) {
                $content = $file->getContents();
                if (! preg_match('/protected\s+(?:\??string\s+)?\$table\s*=\s*[\'"]([a-zA-Z0-9_\.]+)[\'"]\s*;/', $content, $match)) {
                    continue;
                }

                $table = ModuleContext::normalizeTableName($match[1]);
                if ($table === '') {
                    continue;
                }

                $map[$table] ??= [];
                if (! in_array($moduleName, $map[$table], true)) {
                    $map[$table][] = $moduleName;
                }
            }
        }

        return $map;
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
