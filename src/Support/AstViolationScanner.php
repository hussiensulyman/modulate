<?php

declare(strict_types=1);

namespace Modulate\Support;

use Modulate\Support\Ast\ViolationNodeVisitor;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

class AstViolationScanner
{
    private readonly ModuleContext $context;

    /**
     * @var array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    private array $violations = [];

    /**
     * @var array<int, string>
     */
    private array $failedFiles = [];

    /**
     * @var array<int, string>
     */
    private array $warnings = [];

    /**
     * @var array<int, array{file: string, line: int, table: string, owner: string, reason: string, message: string}>
     */
    private array $heuristicWarnings = [];

    private int $filesScanned = 0;

    private int $parsedFiles = 0;

    private int $matchedNamespaceFiles = 0;

    private ?PhpFileParser $fileParser;

    public function __construct(?ModuleContext $context = null, ?PhpFileParser $fileParser = null)
    {
        $this->context = $context ?? ModuleContext::fromConfig();
        $this->fileParser = $fileParser;
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    public function scan(string $modulesRoot): array
    {
        $this->violations = [];
        $this->failedFiles = [];
        $this->warnings = [];
        $this->heuristicWarnings = [];
        $this->filesScanned = 0;
        $this->parsedFiles = 0;
        $this->matchedNamespaceFiles = 0;

        if (! class_exists(ParserFactory::class)) {
            throw new \RuntimeException('nikic/php-parser is not installed.');
        }

        $context = $this->context->withRoot($modulesRoot);
        if (! $context->exists()) {
            return [];
        }

        $moduleNames = $context->discoverModules();
        $tableOwnership = new TableOwnershipResolver($context, $moduleNames);
        $fileParser = $this->fileParser ?? new PhpFileParser;
        $excludeDirs = $context->excludePaths();

        $files = (new Finder)
            ->files()
            ->name('*.php')
            ->notName('*.blade.php')
            ->in($context->root())
            ->sortByName();

        if ($excludeDirs !== []) {
            $files->exclude($excludeDirs);
        }

        foreach ($files as $file) {
            $path = ModuleContext::normalizePath($file->getRealPath() ?: $file->getPathname());
            $content = $file->getContents();
            $module = $context->moduleFromPath($path) ?? '';
            $this->filesScanned++;

            $parsed = $fileParser->parse($path, $content);
            if ($parsed['error'] !== null) {
                $this->failedFiles[] = $path;
                $this->warnings[] = sprintf('AST parsing failed for %s: %s', $path, $parsed['error']);

                continue;
            }

            if (! is_array($parsed['ast'])) {
                continue;
            }

            $this->parsedFiles++;

            $visitor = new ViolationNodeVisitor(
                $context,
                $tableOwnership,
                $moduleNames,
                $path,
                $module,
                $content,
            );

            $traverser = new NodeTraverser($visitor);
            $traverser->traverse($parsed['ast']);

            if ($visitor->matchedNamespace) {
                $this->matchedNamespaceFiles++;
            }

            foreach ($visitor->violations as $violation) {
                $this->violations[] = $violation;
            }

            foreach ($visitor->heuristicWarnings as $warning) {
                $this->heuristicWarnings[] = $warning;
            }
        }

        return $this->violations;
    }

    /**
     * @return array<int, string>
     */
    public function failedFiles(): array
    {
        return array_values(array_unique($this->failedFiles));
    }

    /**
     * @return array<int, string>
     */
    public function warnings(): array
    {
        return array_values(array_unique($this->warnings));
    }

    /**
     * @return array<int, array{file: string, line: int, table: string, owner: string, reason: string, message: string}>
     */
    public function heuristicWarnings(): array
    {
        return $this->heuristicWarnings;
    }

    public function filesScanned(): int
    {
        return $this->filesScanned;
    }

    public function parsedFiles(): int
    {
        return $this->parsedFiles;
    }

    public function matchedNamespaceFiles(): int
    {
        return $this->matchedNamespaceFiles;
    }
}
