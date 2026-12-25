<?php

declare(strict_types=1);

namespace Modulate\Support;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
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
     * @var array<string, true>
     */
    private array $violationIndex = [];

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

    private string $currentSource = '';

    public function __construct(?ModuleContext $context = null)
    {
        $this->context = $context ?? ModuleContext::fromConfig();
    }

    /**
     * @return array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    public function scan(string $modulesRoot): array
    {
        $this->violations = [];
        $this->violationIndex = [];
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
        $parser = (new ParserFactory)->createForHostVersion();
        $finder = new NodeFinder;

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
            $this->currentSource = $content;
            $module = $context->moduleFromPath($path) ?? '';
            $this->filesScanned++;

            try {
                $ast = $parser->parse($content);
            } catch (Error $error) {
                $this->recordFailure($path, sprintf('Parse error on line %d: %s', $error->getStartLine(), $error->getMessage()));

                continue;
            } catch (\Throwable $error) {
                $this->recordFailure($path, sprintf('Parse failed: %s', $error->getMessage()));

                continue;
            }

            if (! is_array($ast)) {
                continue;
            }

            $this->parsedFiles++;

            try {
                $traverser = new NodeTraverser(new NameResolver);
                $resolvedAst = $traverser->traverse($ast);
            } catch (\Throwable $error) {
                $this->recordFailure($path, sprintf('Name resolution failed: %s', $error->getMessage()));

                continue;
            }

            if ($this->fileMatchesNamespace($finder, $resolvedAst, $context)) {
                $this->matchedNamespaceFiles++;
            }

            $this->scanUseStatements($finder, $resolvedAst, $path, $module, $context);
            $this->scanClassReferences($finder, $resolvedAst, $path, $module, $context);
            $this->scanStaticCalls($finder, $resolvedAst, $path, $module, $context, $tableOwnership);
            $this->scanFunctionCalls($finder, $resolvedAst, $path, $module, $moduleNames);
        }

        return array_values($this->violations);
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

    /**
     * @param  array<int, Node>  $ast
     */
    private function fileMatchesNamespace(NodeFinder $finder, array $ast, ModuleContext $context): bool
    {
        $prefix = $context->namespace().'\\';
        foreach ($finder->findInstanceOf($ast, Stmt\Namespace_::class) as $namespaceStmt) {
            if (! $namespaceStmt->name instanceof Name) {
                continue;
            }

            $declared = ltrim($namespaceStmt->name->toString(), '\\');
            if ($declared === $context->namespace() || str_starts_with($declared, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, Node>  $ast
     */
    private function scanUseStatements(NodeFinder $finder, array $ast, string $path, string $currentModule, ModuleContext $context): void
    {
        foreach ($finder->findInstanceOf($ast, Stmt\Use_::class) as $useStatement) {
            foreach ($useStatement->uses as $use) {
                $useType = $use->type | $useStatement->type;

                if ($useType !== Stmt\Use_::TYPE_NORMAL) {
                    continue;
                }

                $this->registerCrossModuleReference(
                    $this->normalizeName((string) $use->name),
                    $path,
                    $use->getStartLine() > 0 ? $use->getStartLine() : $useStatement->getStartLine(),
                    $currentModule,
                    $context,
                    $this->columnForNode($use)
                );
            }
        }

        foreach ($finder->findInstanceOf($ast, Stmt\GroupUse::class) as $groupUse) {
            foreach ($groupUse->uses as $use) {
                $useType = $use->type | $groupUse->type;

                if ($useType !== Stmt\Use_::TYPE_NORMAL) {
                    continue;
                }

                $name = Name::concat($groupUse->prefix, $use->name);

                if (! $name instanceof Name) {
                    continue;
                }

                $this->registerCrossModuleReference(
                    $this->normalizeName((string) $name),
                    $path,
                    $use->getStartLine() > 0 ? $use->getStartLine() : $groupUse->getStartLine(),
                    $currentModule,
                    $context,
                    $this->columnForNode($use)
                );
            }
        }
    }

    /**
     * @param  array<int, Node>  $ast
     */
    private function scanClassReferences(NodeFinder $finder, array $ast, string $path, string $currentModule, ModuleContext $context): void
    {
        foreach ($finder->findInstanceOf($ast, Expr\New_::class) as $newExpression) {
            $this->registerClassReference($newExpression->class, $path, $newExpression->getStartLine(), $currentModule, $context);
        }

        foreach ($finder->findInstanceOf($ast, Expr\Instanceof_::class) as $instanceOfExpression) {
            $this->registerClassReference($instanceOfExpression->class, $path, $instanceOfExpression->getStartLine(), $currentModule, $context);
        }

        foreach ($finder->findInstanceOf($ast, Expr\ClassConstFetch::class) as $classConstFetch) {
            if ($classConstFetch->class instanceof Name && ! $classConstFetch->class->isSpecialClassName()) {
                $this->registerClassReference($classConstFetch->class, $path, $classConstFetch->getStartLine(), $currentModule, $context);
            }
        }

        foreach ($finder->findInstanceOf($ast, FullyQualified::class) as $fqcnNode) {
            if ($fqcnNode->isSpecialClassName()) {
                continue;
            }

            $this->registerCrossModuleReference(
                $this->normalizeName($fqcnNode->toString()),
                $path,
                $fqcnNode->getStartLine(),
                $currentModule,
                $context,
                $this->columnForNode($fqcnNode)
            );
        }
    }

    /**
     * @param  array<int, Node>  $ast
     */
    private function scanStaticCalls(
        NodeFinder $finder,
        array $ast,
        string $path,
        string $currentModule,
        ModuleContext $context,
        TableOwnershipResolver $tableOwnership,
    ): void {
        foreach ($finder->findInstanceOf($ast, Expr\StaticCall::class) as $staticCall) {
            if (! $staticCall->class instanceof Name || $staticCall->class->isSpecialClassName()) {
                continue;
            }

            $className = $this->normalizeName((string) $staticCall->class);
            $line = $staticCall->getStartLine();
            $column = $this->columnForNode($staticCall);

            $this->registerCrossModuleReference($className, $path, $line, $currentModule, $context, $column);

            if ($this->isAuthFacade($className) && strcasecmp($currentModule, 'Auth') !== 0) {
                $this->addViolation(
                    'facade_bypass',
                    $path,
                    $line,
                    'Facade bypass detected: Auth facade used directly.',
                    $column,
                    'Auth'
                );
            }

            if ($this->isCrossModuleModelReference($className, $currentModule, $context) && $this->isDbLikeMethod($staticCall->name)) {
                $this->addViolation(
                    'cross_module_db_query',
                    $path,
                    $line,
                    sprintf('Cross-module DB query detected via model static call: %s.', $className),
                    $column,
                    $className
                );
            }

            if ($this->isDbFacade($className) && $this->isTableMethod($staticCall->name)) {
                $table = $this->extractTableName($staticCall);
                if ($table === null) {
                    continue;
                }

                $resolution = $tableOwnership->resolve($table, $currentModule);
                if ($resolution === null) {
                    continue;
                }

                if ($resolution['certainty'] === 'certain') {
                    $this->addViolation(
                        'cross_module_db_query',
                        $path,
                        $line,
                        sprintf(
                            'Cross-module DB query detected against table "%s" (owner: %s; reason: %s).',
                            $table,
                            $resolution['owner'],
                            $resolution['reason']
                        ),
                        $column,
                        $table
                    );
                } else {
                    $this->heuristicWarnings[] = [
                        'file' => $path,
                        'line' => max(1, $line),
                        'table' => $table,
                        'owner' => $resolution['owner'],
                        'reason' => $resolution['reason'],
                        'message' => sprintf(
                            'Possible cross-module DB query against table "%s" (inferred owner: %s; reason: %s).',
                            $table,
                            $resolution['owner'],
                            $resolution['reason']
                        ),
                    ];
                }
            }
        }
    }

    /**
     * @param  array<int, Node>  $ast
     * @param  array<int, string>  $moduleNames
     */
    private function scanFunctionCalls(NodeFinder $finder, array $ast, string $path, string $currentModule, array $moduleNames): void
    {
        foreach ($finder->findInstanceOf($ast, Expr\FuncCall::class) as $functionCall) {
            if (! $functionCall->name instanceof Name) {
                continue;
            }

            if (strtolower((string) $functionCall->name) !== 'config') {
                continue;
            }

            $firstArgument = $functionCall->args[0]->value ?? null;
            if (! $firstArgument instanceof String_) {
                continue;
            }

            if (! str_contains($firstArgument->value, '.')) {
                continue;
            }

            $prefix = strtolower(explode('.', $firstArgument->value, 2)[0]);
            $targetModule = $this->moduleFromConfigPrefix($prefix, $moduleNames);
            if ($targetModule === null || strcasecmp($targetModule, $currentModule) === 0) {
                continue;
            }

            $this->addViolation(
                'cross_module_config',
                $path,
                $functionCall->getStartLine(),
                sprintf('Cross-module config access detected for module %s (%s).', $targetModule, $firstArgument->value),
                $this->columnForNode($functionCall),
                $firstArgument->value
            );
        }
    }

    private function registerClassReference(mixed $classNode, string $path, int $line, string $currentModule, ModuleContext $context): void
    {
        if (! $classNode instanceof Name || $classNode->isSpecialClassName()) {
            return;
        }

        $this->registerCrossModuleReference(
            $this->normalizeName((string) $classNode),
            $path,
            $line,
            $currentModule,
            $context,
            $this->columnForNode($classNode)
        );
    }

    private function registerCrossModuleReference(string $className, string $file, int $line, string $currentModule, ModuleContext $context, int $column = 1): void
    {
        $reference = $context->moduleReference($className, $currentModule);
        if ($reference === null || $context->isLegalCrossModuleReference($reference)) {
            return;
        }

        if ($reference->isModel()) {
            $this->addViolation(
                'direct_model_import',
                $file,
                $line,
                sprintf('Direct model import detected from module %s: %s.', $reference->module, $reference->className),
                $column,
                $reference->className
            );

            return;
        }

        if ($reference->isService()) {
            $this->addViolation(
                'direct_service_import',
                $file,
                $line,
                sprintf('Direct service import detected from module %s: %s.', $reference->module, $reference->className),
                $column,
                $reference->className
            );

            return;
        }

        $this->addViolation(
            'cross_module_import',
            $file,
            $line,
            sprintf('Cross-module import detected outside %s: %s.', $context->contractsFolder(), $reference->className),
            $column,
            $reference->className
        );
    }

    private function addViolation(string $type, string $file, int $line, string $message, int $column = 1, string $target = ''): void
    {
        $line = max(1, $line);
        $column = max(1, $column);
        $key = sprintf('%s|%s|%d|%s', $type, $file, $line, $message);

        if (isset($this->violationIndex[$key])) {
            return;
        }

        $this->violationIndex[$key] = true;
        $this->violations[] = [
            'type' => $type,
            'file' => $file,
            'line' => $line,
            'column' => $column,
            'target' => $target,
            'message' => $message,
            'fix' => $this->fixHintForType($type),
        ];
    }

    private function columnForNode(Node $node): int
    {
        $pos = $node->getStartFilePos();
        if ($pos < 0 || $this->currentSource === '') {
            return 1;
        }

        return DependencyGraph::columnForOffset($this->currentSource, $pos);
    }

    private function fixHintForType(string $type): string
    {
        return match ($type) {
            'direct_model_import' => 'Depend on a published Contract interface returning a DTO instead of importing another module Model.',
            'direct_service_import' => 'Inject the target module Contract interface instead of its concrete Service class.',
            'cross_module_import' => 'Depend on the target module Contracts namespace instead of internal classes.',
            'cross_module_db_query' => 'Read or mutate another module data through its Contract interface instead of querying its tables.',
            'facade_bypass' => 'Inject an Auth module Contract interface instead of calling the Auth facade directly.',
            'cross_module_config' => 'Expose needed configuration through a Contract method instead of reading another module config.',
            default => 'Refactor to respect module boundaries.',
        };
    }

    private function recordFailure(string $path, string $reason): void
    {
        $this->failedFiles[] = $path;
        $this->warnings[] = sprintf('AST parsing failed for %s: %s', $path, $reason);
    }

    private function normalizeName(string $name): string
    {
        return ltrim($name, '\\');
    }

    private function isAuthFacade(string $className): bool
    {
        return in_array($className, ['Auth', 'Illuminate\\Support\\Facades\\Auth'], true);
    }

    private function isDbFacade(string $className): bool
    {
        return in_array($className, ['DB', 'Illuminate\\Support\\Facades\\DB'], true);
    }

    private function isCrossModuleModelReference(string $className, string $currentModule, ModuleContext $context): bool
    {
        $reference = $context->moduleReference($className, $currentModule);

        return $reference !== null && ! $reference->isSameModule && $reference->isModel();
    }

    private function isDbLikeMethod(mixed $name): bool
    {
        if (! $name instanceof Identifier) {
            return true;
        }

        return in_array(strtolower($name->toString()), [
            'query',
            'find',
            'findorfail',
            'first',
            'firstorfail',
            'where',
            'create',
            'update',
            'delete',
            'sum',
            'count',
            'paginate',
        ], true);
    }

    private function isTableMethod(mixed $name): bool
    {
        return $name instanceof Identifier && strtolower($name->toString()) === 'table';
    }

    private function extractTableName(Expr\StaticCall $staticCall): ?string
    {
        $firstArgument = $staticCall->args[0]->value ?? null;

        if (! $firstArgument instanceof String_) {
            return null;
        }

        $table = ModuleContext::normalizeTableName($firstArgument->value);

        return $table !== '' ? $table : null;
    }

    /**
     * @param  array<int, string>  $moduleNames
     */
    private function moduleFromConfigPrefix(string $prefix, array $moduleNames): ?string
    {
        $normalized = str_replace('-', '_', strtolower($prefix));

        foreach ($moduleNames as $moduleName) {
            $snake = $this->snakeCase($moduleName);
            if ($normalized === $snake || $normalized === strtolower($moduleName)) {
                return $moduleName;
            }
        }

        return null;
    }

    private function snakeCase(string $value): string
    {
        $snake = preg_replace('/(?<!^)[A-Z]/', '_$0', $value);

        return strtolower($snake ?? $value);
    }
}
