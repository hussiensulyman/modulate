<?php

declare(strict_types=1);

namespace Modulate\Commands\Concerns;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Modulate\Support\ModuleContext;
use Modulate\Support\StubPublisher;

trait InteractsWithModuleStubs
{
    private Filesystem $files;

    protected function files(): Filesystem
    {
        return $this->files ??= new Filesystem;
    }

    protected function moduleName(string $value): string
    {
        return Str::studly(trim($value));
    }

    protected function stringArgument(string $key): string
    {
        $value = $this->argument($key);

        return is_string($value) ? $value : '';
    }

    protected function stringOption(string $key, string $default = ''): string
    {
        $value = $this->option($key);

        return is_string($value) ? $value : $default;
    }

    /**
     * PHP reserved keywords that cannot be used as module or class identifiers.
     *
     * @var array<int, string>
     */
    private const RESERVED_KEYWORDS = [
        'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch',
        'class', 'clone', 'const', 'continue', 'declare', 'default', 'die', 'do', 'echo',
        'else', 'elseif', 'empty', 'enddeclare', 'endfor', 'endforeach', 'endif',
        'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends', 'false', 'final',
        'finally', 'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if',
        'implements', 'include', 'instanceof', 'insteadof', 'int', 'interface', 'isset',
        'list', 'match', 'mixed', 'namespace', 'never', 'new', 'null', 'object', 'or',
        'parent', 'print', 'private', 'protected', 'public', 'readonly', 'require',
        'return', 'self', 'static', 'string', 'switch', 'throw', 'trait', 'true', 'try',
        'unset', 'use', 'var', 'void', 'while', 'xor', 'yield',
    ];

    protected function validateIdentifier(string $value, string $label = 'Name'): ?string
    {
        if ($value === '') {
            return sprintf('%s cannot be empty.', $label);
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value) !== 1) {
            return sprintf('%s [%s] is not a valid PHP identifier.', $label, $value);
        }

        if (in_array(strtolower($value), self::RESERVED_KEYWORDS, true)) {
            return sprintf('%s [%s] is a reserved PHP keyword.', $label, $value);
        }

        return null;
    }

    protected function ensureWritableTarget(string $targetPath, bool $force): bool
    {
        if (is_file($targetPath) && ! $force) {
            $this->components->error(sprintf(
                'File [%s] already exists. Pass --force to overwrite it.',
                str_replace(base_path().'/', '', $targetPath)
            ));

            return false;
        }

        return true;
    }

    protected function moduleBasePath(string $moduleName): string
    {
        return ModuleContext::fromConfig()->modulePath($moduleName);
    }

    protected function moduleNamespace(string $moduleName): string
    {
        return ModuleContext::fromConfig()->moduleNamespace($moduleName);
    }

    /**
     * @return array<int, string>
     */
    protected function csvOptionList(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $parts = array_map(
            static fn (string $item): string => strtolower(trim($item)),
            explode(',', $value)
        );

        return array_values(array_unique(array_filter($parts)));
    }

    /**
     * @param  array<string, string>  $replacements
     */
    protected function writeFromStub(string $stubRelativePath, string $targetPath, array $replacements): void
    {
        $stubPath = $this->resolveStubPath($stubRelativePath);

        $content = (string) file_get_contents($stubPath);
        $rendered = StubPublisher::replacePlaceholders($content, $replacements);

        $this->files()->ensureDirectoryExists(dirname($targetPath));
        $this->files()->put($targetPath, $rendered);
    }

    protected function resolveStubPath(string $stubRelativePath): string
    {
        $relative = ltrim($stubRelativePath, '/');
        $published = base_path('stubs/modulate/'.$relative);
        if (is_file($published)) {
            return $published;
        }

        $package = dirname(__DIR__, 3).'/stubs/modulate/'.$relative;
        if (is_file($package)) {
            return $package;
        }

        throw new \RuntimeException(sprintf('Stub not found: %s', $stubRelativePath));
    }

    protected function contractsFolder(): string
    {
        return ModuleContext::fromConfig()->contractsFolder();
    }

    /**
     * @return array<string, string>
     */
    protected function baseReplacements(string $moduleName, ?string $className = null): array
    {
        $namespace = $this->moduleNamespace($moduleName);
        $structure = strtolower((string) config('modulate.controllers_structure', 'split'));

        if ($structure === 'flat') {
            $webController = $namespace.'\\Controllers\\'.$moduleName.'Controller';
            $apiController = $namespace.'\\Controllers\\'.$moduleName.'ApiController';
        } elseif ($structure === 'http') {
            $webController = $namespace.'\\Http\\Controllers\\'.$moduleName.'Controller';
            $apiController = $namespace.'\\Http\\Controllers\\'.$moduleName.'ApiController';
        } else {
            $webController = $namespace.'\\Controllers\\Web\\'.$moduleName.'WebController';
            $apiController = $namespace.'\\Controllers\\Api\\'.$moduleName.'ApiController';
        }

        return [
            'ModuleName' => $moduleName,
            'ModuleNameLower' => Str::snake($moduleName),
            'ModuleNameKebab' => Str::kebab($moduleName),
            'ModuleNamespace' => $namespace,
            'ClassName' => $className ?? $moduleName,
            'ContractsFolder' => $this->contractsFolder(),
            'WebControllerClass' => $webController,
            'ApiControllerClass' => $apiController,
            'ExtraProviderImports' => '',
            'ExtraProviderBindings' => '',
        ];
    }
}
