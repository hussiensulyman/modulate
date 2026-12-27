<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

class StubPublisher
{
    public function __construct(private readonly Filesystem $files = new Filesystem) {}

    /**
     * Publish package stubs into the application's stubs/modulate directory.
     *
     * @param  array<string, string>  $replacements
     */
    public function publishPackageStubs(array $replacements = [], ?string $destination = null): void
    {
        $source = dirname(__DIR__, 2).'/stubs/modulate';
        $target = $destination ?? base_path('stubs/modulate');

        $this->publishDirectory($source, $target, $replacements);
    }

    /**
     * Publish a source stub directory to a destination directory with replacement tokens.
     *
     * @param  array<string, string>  $replacements
     */
    public function publishDirectory(string $source, string $destination, array $replacements = []): void
    {
        if (! is_dir($source)) {
            return;
        }

        $this->files->ensureDirectoryExists($destination);

        $finder = (new Finder)
            ->files()
            ->in($source);

        foreach ($finder as $file) {
            $relativePath = $file->getRelativePathname();
            $targetPath = rtrim($destination, '/').'/'.$relativePath;

            $this->files->ensureDirectoryExists(dirname($targetPath));

            $content = $file->getContents();
            $this->files->put($targetPath, self::replacePlaceholders($content, $replacements));
        }
    }

    /**
     * Replace known placeholders in a stub content string.
     *
     * @param  array<string, string>  $replacements
     */
    public static function replacePlaceholders(string $content, array $replacements): string
    {
        $moduleName = $replacements['ModuleName'] ?? '';
        $moduleNamespace = $replacements['ModuleNamespace'] ?? '';
        $defaultKebab = $moduleName === '' ? '' : strtolower((string) preg_replace('/([a-z\d])([A-Z])/', '$1-$2', $moduleName));
        $defaultWebController = $moduleNamespace === '' ? '' : $moduleNamespace.'\\Controllers\\Web\\'.$moduleName.'WebController';
        $defaultApiController = $moduleNamespace === '' ? '' : $moduleNamespace.'\\Controllers\\Api\\'.$moduleName.'ApiController';

        $map = [
            '{{ ModuleName }}' => $moduleName,
            '{{ ModuleNameLower }}' => $replacements['ModuleNameLower'] ?? '',
            '{{ ModuleNameKebab }}' => $replacements['ModuleNameKebab'] ?? $defaultKebab,
            '{{ ModuleNamespace }}' => $moduleNamespace,
            '{{ ClassName }}' => $replacements['ClassName'] ?? '',
            '{{ ContractsFolder }}' => $replacements['ContractsFolder'] ?? 'Contracts',
            '{{ ControllerNamespace }}' => $replacements['ControllerNamespace'] ?? 'Controllers',
            '{{ WebControllerClass }}' => $replacements['WebControllerClass'] ?? $defaultWebController,
            '{{ ApiControllerClass }}' => $replacements['ApiControllerClass'] ?? $defaultApiController,
            '{{ ExtraProviderImports }}' => $replacements['ExtraProviderImports'] ?? '',
            '{{ ExtraProviderBindings }}' => $replacements['ExtraProviderBindings'] ?? '',
            '{{ Timestamp }}' => $replacements['Timestamp'] ?? date('Y_m_d_His'),
        ];

        return strtr($content, $map);
    }
}
