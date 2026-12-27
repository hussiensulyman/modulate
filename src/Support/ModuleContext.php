<?php

declare(strict_types=1);

namespace Modulate\Support;

use Symfony\Component\Finder\Finder;

final class ModuleContext
{
    /**
     * @var array<int, string>
     */
    public const DEFAULT_EXCLUDE_PATHS = ['Tests', 'Migrations', 'Resources'];

    /**
     * @var array<int, string>
     */
    public const DEFAULT_INFRASTRUCTURE_MODULES = ['Shared'];

    /**
     * @var array<int, string>
     */
    public const DEFAULT_INFRASTRUCTURE_ALLOWED_NAMESPACES = [
        'DTOs',
        'Enums',
        'Exceptions',
        'Traits',
        'Http',
        'Support',
        'ValueObjects',
    ];

    private readonly string $root;

    /**
     * @param  array<string, string>  $tableOwnership
     * @param  array<int, string>  $excludePaths
     * @param  array<int, string>  $infrastructureModules
     * @param  array<int, string>  $infrastructureAllowedNamespaces
     */
    public function __construct(
        private readonly string $rawRoot,
        private readonly string $namespace,
        private readonly string $contractsFolder,
        private readonly bool $isCustomPath,
        private readonly array $tableOwnership = [],
        private readonly array $excludePaths = self::DEFAULT_EXCLUDE_PATHS,
        private readonly array $infrastructureModules = self::DEFAULT_INFRASTRUCTURE_MODULES,
        private readonly array $infrastructureAllowedNamespaces = self::DEFAULT_INFRASTRUCTURE_ALLOWED_NAMESPACES,
    ) {
        $this->root = self::normalizePath($rawRoot);
    }

    public static function fromConfig(): self
    {
        $configuredPath = (string) config('modulate.path', 'Modules');
        $trimmedPath = trim($configuredPath, '/\\');
        $isCustomPath = $trimmedPath !== '' && $trimmedPath !== 'Modules';

        $rawRoot = self::isAbsolutePath($configuredPath)
            ? $configuredPath
            : app_path($configuredPath === '' ? 'Modules' : $configuredPath);

        $configuredNamespace = trim((string) config('modulate.namespace', 'App\\Modules'), '\\');
        $namespace = $configuredNamespace === '' ? 'App\\Modules' : $configuredNamespace;

        $configuredContracts = trim((string) config('modulate.contracts_folder', 'Contracts'), '/\\');
        $contractsFolder = $configuredContracts === '' ? 'Contracts' : $configuredContracts;

        $rawOwnership = config('modulate.table_ownership', []);
        $tableOwnership = [];
        if (is_array($rawOwnership)) {
            foreach ($rawOwnership as $table => $module) {
                if (! is_string($table) || ! is_string($module)) {
                    continue;
                }

                $normalizedTable = self::normalizeTableName($table);
                $trimmedModule = trim($module);
                if ($normalizedTable === '' || $trimmedModule === '') {
                    continue;
                }

                $tableOwnership[$normalizedTable] = $trimmedModule;
            }
        }

        $rawExclude = config('modulate.exclude_paths', self::DEFAULT_EXCLUDE_PATHS);
        if (is_array($rawExclude)) {
            $excludePaths = [];
            foreach ($rawExclude as $entry) {
                if (! is_string($entry)) {
                    continue;
                }

                $normalized = trim(str_replace('\\', '/', $entry), '/');
                if ($normalized === '') {
                    continue;
                }

                $excludePaths[] = $normalized;
            }
            $excludePaths = array_values(array_unique($excludePaths));
        } else {
            $excludePaths = self::DEFAULT_EXCLUDE_PATHS;
        }

        $rawInfra = config('modulate.infrastructure_modules', self::DEFAULT_INFRASTRUCTURE_MODULES);
        if (is_array($rawInfra)) {
            $infrastructureModules = [];
            foreach ($rawInfra as $entry) {
                if (! is_string($entry)) {
                    continue;
                }

                $trimmed = trim($entry);
                if ($trimmed === '') {
                    continue;
                }

                $infrastructureModules[] = $trimmed;
            }
            $infrastructureModules = array_values(array_unique($infrastructureModules));
        } else {
            $infrastructureModules = self::DEFAULT_INFRASTRUCTURE_MODULES;
        }

        $rawInfraAllowed = config('modulate.infrastructure_allowed_namespaces', self::DEFAULT_INFRASTRUCTURE_ALLOWED_NAMESPACES);
        if (is_array($rawInfraAllowed)) {
            $infrastructureAllowedNamespaces = [];
            foreach ($rawInfraAllowed as $entry) {
                if (! is_string($entry)) {
                    continue;
                }

                $trimmed = trim($entry, " \t\n\r\0\x0B\\/");
                if ($trimmed === '') {
                    continue;
                }

                $infrastructureAllowedNamespaces[] = $trimmed;
            }
            $infrastructureAllowedNamespaces = array_values(array_unique($infrastructureAllowedNamespaces));
        } else {
            $infrastructureAllowedNamespaces = self::DEFAULT_INFRASTRUCTURE_ALLOWED_NAMESPACES;
        }

        return new self(
            rawRoot: $rawRoot,
            namespace: $namespace,
            contractsFolder: $contractsFolder,
            isCustomPath: $isCustomPath,
            tableOwnership: $tableOwnership,
            excludePaths: $excludePaths,
            infrastructureModules: $infrastructureModules,
            infrastructureAllowedNamespaces: $infrastructureAllowedNamespaces,
        );
    }

    public static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '') {
            return '';
        }

        $real = @realpath($path);
        if ($real !== false) {
            $normalizedReal = str_replace('\\', '/', $real);

            return $normalizedReal === '/' ? '/' : rtrim($normalizedReal, '/');
        }

        $prefix = '';
        $remainder = $path;

        if (preg_match('/^[A-Za-z]:/', $remainder, $driveMatch) === 1) {
            $prefix = $driveMatch[0];
            $remainder = substr($remainder, 2);
            if (str_starts_with($remainder, '/')) {
                $prefix .= '/';
                $remainder = ltrim($remainder, '/');
            }
        } elseif (str_starts_with($remainder, '/')) {
            $prefix = '/';
            $remainder = ltrim($remainder, '/');
        }

        $segments = [];
        foreach (explode('/', $remainder) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($segments !== [] && end($segments) !== '..') {
                    array_pop($segments);
                } elseif ($prefix === '') {
                    $segments[] = '..';
                }

                continue;
            }

            $segments[] = $segment;
        }

        $resolved = $prefix.implode('/', $segments);

        if ($resolved === '') {
            return $prefix !== '' ? $prefix : '.';
        }

        // Resolve symlinked parent directories even when the target file does not yet exist.
        $current = $resolved;
        $tail = [];
        while ($current !== '/' && $current !== '\\' && preg_match('/^[A-Za-z]:\/?$/', $current) !== 1) {
            $parentReal = @realpath($current);
            if ($parentReal !== false) {
                $base = rtrim(str_replace('\\', '/', $parentReal), '/');

                return $tail === [] ? ($base === '' ? '/' : $base) : $base.'/'.implode('/', array_reverse($tail));
            }

            $next = str_replace('\\', '/', dirname($current));
            if ($next === $current) {
                break;
            }

            $tail[] = basename($current);
            $current = $next;
        }

        return $resolved === '/' ? '/' : rtrim($resolved, '/');
    }

    public static function normalizeTableName(string $table): string
    {
        $clean = strtolower(trim($table));
        if ($clean === '') {
            return '';
        }

        // Strip SQL aliases such as "payments as p" or "payments p".
        $clean = (string) preg_replace('/\s+as\s+[a-z0-9_]+$/i', '', $clean);
        $clean = (string) preg_replace('/\s+[a-z0-9_]+$/i', '', $clean);
        $clean = trim($clean, " \t\n\r\0\x0B`\"'");

        if ($clean === '') {
            return '';
        }

        $parts = explode('.', $clean);

        return end($parts);
    }

    public function withRoot(string $root): self
    {
        $normalizedCandidate = self::normalizePath($root);
        if ($normalizedCandidate === $this->root) {
            return $this;
        }

        return new self(
            rawRoot: $root,
            namespace: $this->namespace,
            contractsFolder: $this->contractsFolder,
            isCustomPath: $this->isCustomPath,
            tableOwnership: $this->tableOwnership,
            excludePaths: $this->excludePaths,
            infrastructureModules: $this->infrastructureModules,
            infrastructureAllowedNamespaces: $this->infrastructureAllowedNamespaces,
        );
    }

    public function root(): string
    {
        return $this->root;
    }

    public function rawRoot(): string
    {
        return $this->rawRoot;
    }

    public function exists(): bool
    {
        return $this->root !== '' && is_dir($this->root);
    }

    public function isCustomPath(): bool
    {
        return $this->isCustomPath;
    }

    public function namespace(): string
    {
        return $this->namespace;
    }

    public function contractsFolder(): string
    {
        return $this->contractsFolder;
    }

    /**
     * @return array<string, string>
     */
    public function tableOwnership(): array
    {
        return $this->tableOwnership;
    }

    /**
     * @return array<int, string>
     */
    public function excludePaths(): array
    {
        return $this->excludePaths;
    }

    /**
     * @return array<int, string>
     */
    public function infrastructureModules(): array
    {
        return $this->infrastructureModules;
    }

    public function isInfrastructureModule(string $module): bool
    {
        foreach ($this->infrastructureModules as $candidate) {
            if (strcasecmp($candidate, $module) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    public function infrastructureAllowedNamespaces(): array
    {
        return $this->infrastructureAllowedNamespaces;
    }

    /**
     * Single source of truth for v2 cross-module import legality:
     * - Same module: legal
     * - Contracts folder: legal
     * - Events namespace: legal
     * - Infrastructure modules (default: Shared): legal only for allowlisted sub-namespaces
     * - Everything else: violation
     */
    public function isLegalCrossModuleReference(ModuleReference $reference): bool
    {
        return $reference->isLegalCrossModuleReference(
            $this->infrastructureModules,
            $this->infrastructureAllowedNamespaces,
        );
    }

    public function modulePath(string $module): string
    {
        return $this->root.'/'.trim($module, '/\\');
    }

    public function moduleNamespace(string $module): string
    {
        return $this->namespace.'\\'.trim($module, '\\');
    }

    public function moduleProviderClass(string $module): string
    {
        $trimmed = trim($module, '\\');

        return $this->moduleNamespace($trimmed).'\\'.$trimmed.'ServiceProvider';
    }

    public function moduleProviderPath(string $module): string
    {
        $trimmed = trim($module, '/\\');

        return $this->modulePath($trimmed).'/'.$trimmed.'ServiceProvider.php';
    }

    /**
     * @return array<int, string>
     */
    public function discoverModules(): array
    {
        if (! $this->exists()) {
            return [];
        }

        $finder = (new Finder)
            ->directories()
            ->depth('== 0')
            ->in($this->root)
            ->sortByName();

        $modules = [];
        foreach ($finder as $directory) {
            $modules[] = $directory->getBasename();
        }

        return $modules;
    }

    public function moduleFromPath(string $path): ?string
    {
        $normalizedPath = self::normalizePath($path);
        $rootPrefix = rtrim($this->root, '/').'/';

        if (! str_starts_with($normalizedPath, $rootPrefix)) {
            return null;
        }

        $relative = substr($normalizedPath, strlen($rootPrefix));
        if ($relative === '') {
            return null;
        }

        $segments = explode('/', $relative);

        return $segments[0] !== '' ? $segments[0] : null;
    }

    public function moduleReference(string $class, ?string $currentModule = null): ?ModuleReference
    {
        $normalized = ltrim(trim($class), '\\');
        $prefix = $this->namespace.'\\';

        if (! str_starts_with($normalized, $prefix)) {
            return null;
        }

        $relative = substr($normalized, strlen($prefix));
        $segments = explode('\\', $relative);
        if (count($segments) < 2 || $segments[0] === '') {
            return null;
        }

        $module = $segments[0];
        $relativeClass = implode('\\', array_slice($segments, 1));
        $firstSubSegment = $segments[1];

        $contractsPrefix = str_replace('/', '\\', $this->contractsFolder);
        $contractsSegments = explode('\\', $contractsPrefix);

        if ($this->startsWithSegments(array_slice($segments, 1), $contractsSegments)) {
            $kind = 'contract';
        } elseif ($firstSubSegment === 'Events') {
            $kind = 'event';
        } elseif ($firstSubSegment === 'Models') {
            $kind = 'model';
        } elseif ($firstSubSegment === 'Services') {
            $kind = 'service';
        } else {
            $kind = 'other';
        }

        $isSameModule = $currentModule !== null
            && $currentModule !== ''
            && strcasecmp($module, $currentModule) === 0;

        return new ModuleReference(
            module: $module,
            kind: $kind,
            className: $normalized,
            relativeClass: $relativeClass,
            isSameModule: $isSameModule,
        );
    }

    private static function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    /**
     * @param  array<int, string>  $haystack
     * @param  array<int, string>  $needle
     */
    private function startsWithSegments(array $haystack, array $needle): bool
    {
        if (count($haystack) < count($needle)) {
            return false;
        }

        foreach ($needle as $index => $segment) {
            if ($haystack[$index] !== $segment) {
                return false;
            }
        }

        return true;
    }
}
