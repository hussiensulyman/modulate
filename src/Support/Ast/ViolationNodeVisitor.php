<?php

declare(strict_types=1);

namespace Modulate\Support\Ast;

use Modulate\Support\DependencyGraph;
use Modulate\Support\ModuleContext;
use Modulate\Support\TableOwnershipResolver;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

/**
 * Single-pass AST visitor collecting all architectural boundary violations for one file.
 */
final class ViolationNodeVisitor extends NodeVisitorAbstract
{
    /**
     * @var array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>
     */
    public array $violations = [];

    /**
     * @var array<int, array{file: string, line: int, table: string, owner: string, reason: string, message: string}>
     */
    public array $heuristicWarnings = [];

    public bool $matchedNamespace = false;

    /**
     * @var array<string, true>
     */
    private array $violationIndex = [];

    /**
     * @param  array<int, string>  $moduleNames
     */
    public function __construct(
        private readonly ModuleContext $context,
        private readonly TableOwnershipResolver $tableOwnership,
        private readonly array $moduleNames,
        private readonly string $filePath,
        private readonly string $currentModule,
        private readonly string $source,
    ) {}

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Stmt\Namespace_) {
            $this->checkNamespace($node);

            return null;
        }

        if ($node instanceof Stmt\Use_) {
            $this->checkUse($node);

            return null;
        }

        if ($node instanceof Stmt\GroupUse) {
            $this->checkGroupUse($node);

            return null;
        }

        if ($node instanceof Expr\New_) {
            $this->registerClassNode($node->class);

            return null;
        }

        if ($node instanceof Expr\Instanceof_) {
            $this->registerClassNode($node->class);

            return null;
        }

        if ($node instanceof Expr\ClassConstFetch) {
            if ($node->class instanceof Name && ! $node->class->isSpecialClassName()) {
                $this->registerClassNode($node->class);
            }

            return null;
        }

        if ($node instanceof FullyQualified) {
            if (! $node->isSpecialClassName()) {
                $this->registerCrossModuleReference(
                    $this->normalizeName($node->toString()),
                    $node->getStartLine(),
                    $this->columnForNode($node)
                );
            }

            return null;
        }

        if ($node instanceof Expr\StaticCall) {
            $this->checkStaticCall($node);

            return null;
        }

        if ($node instanceof Expr\MethodCall) {
            $this->checkMethodCall($node);

            return null;
        }

        if ($node instanceof Expr\FuncCall) {
            $this->checkFuncCall($node);
        }

        return null;
    }

    private function checkNamespace(Stmt\Namespace_ $node): void
    {
        if (! $node->name instanceof Name) {
            return;
        }

        $declared = ltrim($node->name->toString(), '\\');
        $prefix = $this->context->namespace().'\\';
        if ($declared === $this->context->namespace() || str_starts_with($declared, $prefix)) {
            $this->matchedNamespace = true;
        }
    }

    private function checkUse(Stmt\Use_ $node): void
    {
        foreach ($node->uses as $use) {
            $useType = $use->type | $node->type;
            if (! in_array($useType, [Stmt\Use_::TYPE_NORMAL, Stmt\Use_::TYPE_FUNCTION, Stmt\Use_::TYPE_CONSTANT], true)) {
                continue;
            }

            $line = $use->getStartLine() > 0 ? $use->getStartLine() : $node->getStartLine();
            $this->registerCrossModuleReference(
                $this->normalizeName((string) $use->name),
                $line,
                $this->columnForNode($use)
            );
        }
    }

    private function checkGroupUse(Stmt\GroupUse $node): void
    {
        foreach ($node->uses as $use) {
            $useType = $use->type | $node->type;
            if (! in_array($useType, [Stmt\Use_::TYPE_NORMAL, Stmt\Use_::TYPE_FUNCTION, Stmt\Use_::TYPE_CONSTANT], true)) {
                continue;
            }

            $name = Name::concat($node->prefix, $use->name);
            if (! $name instanceof Name) {
                continue;
            }

            $line = $use->getStartLine() > 0 ? $use->getStartLine() : $node->getStartLine();
            $this->registerCrossModuleReference(
                $this->normalizeName((string) $name),
                $line,
                $this->columnForNode($use)
            );
        }
    }

    private function checkStaticCall(Expr\StaticCall $staticCall): void
    {
        if (! $staticCall->class instanceof Name || $staticCall->class->isSpecialClassName()) {
            return;
        }

        $className = $this->normalizeName((string) $staticCall->class);
        $line = $staticCall->getStartLine();
        $column = $this->columnForNode($staticCall);
        $method = $staticCall->name instanceof Identifier ? strtolower($staticCall->name->toString()) : '';

        $this->registerCrossModuleReference($className, $line, $column);

        if ($this->isAuthFacade($className) && strcasecmp($this->currentModule, 'Auth') !== 0) {
            $this->addViolation(
                'facade_bypass',
                $line,
                'Facade bypass detected: Auth facade used directly.',
                $column,
                'Auth'
            );
        }

        if ($this->isConfigFacade($className) && in_array($method, ['get', 'string', 'integer', 'float', 'boolean', 'array', 'has', 'set'], true)) {
            $firstArg = $staticCall->args[0]->value ?? null;
            if ($firstArg instanceof String_) {
                $this->checkConfigKey($firstArg->value, $line, $column);
            } elseif ($firstArg instanceof Expr\Array_) {
                $this->checkConfigArray($firstArg, $line, $column);
            }
        }

        if ($this->isCrossModuleModelReference($className) && $this->isDbLikeMethod($staticCall->name)) {
            $this->addViolation(
                'cross_module_db_query',
                $line,
                sprintf('Cross-module DB query detected via model static call: %s.', $className),
                $column,
                $className
            );
        }

        if (($this->isDbFacade($className) || $this->isSchemaFacade($className)) && $method === 'table') {
            $firstArg = $staticCall->args[0]->value ?? null;
            if ($firstArg instanceof String_) {
                $this->checkTableOwnership($firstArg->value, $line, $column);
            }
        }

        if ($this->isDbFacade($className) && in_array($method, ['select', 'selectone', 'statement', 'unprepared'], true)) {
            $firstArg = $staticCall->args[0]->value ?? null;
            if ($firstArg instanceof String_) {
                $this->checkRawSqlTables($firstArg->value, $line);
            }
        }
    }

    private function checkMethodCall(Expr\MethodCall $call): void
    {
        if (! $call->name instanceof Identifier) {
            return;
        }

        $method = strtolower($call->name->toString());
        $line = $call->getStartLine();
        $column = $this->columnForNode($call);

        // Catch DB::connection('...')->table('...')
        if ($method === 'table' && $this->isDbConnectionCall($call->var)) {
            $firstArg = $call->args[0]->value ?? null;
            if ($firstArg instanceof String_) {
                $this->checkTableOwnership($firstArg->value, $line, $column);
            }

            return;
        }

        // Catch fluent joins against foreign tables: ->join('payments', ...), ->leftJoin('payments as p', ...)
        if (in_array($method, ['join', 'leftjoin', 'rightjoin', 'crossjoin', 'joinsub'], true)) {
            $firstArg = $call->args[0]->value ?? null;
            if ($firstArg instanceof String_) {
                $this->checkTableOwnership($firstArg->value, $line, $column);
            }
        }
    }

    private function checkFuncCall(Expr\FuncCall $funcCall): void
    {
        if (! $funcCall->name instanceof Name) {
            return;
        }

        $name = strtolower((string) $funcCall->name);
        $line = $funcCall->getStartLine();
        $column = $this->columnForNode($funcCall);

        if ($name === 'auth' && strcasecmp($this->currentModule, 'Auth') !== 0) {
            $this->addViolation(
                'facade_bypass',
                $line,
                'Facade bypass detected: auth() helper used directly.',
                $column,
                'Auth'
            );

            return;
        }

        if ($name !== 'config') {
            return;
        }

        $firstArgument = $funcCall->args[0]->value ?? null;
        if ($firstArgument instanceof String_) {
            $this->checkConfigKey($firstArgument->value, $line, $column);
        } elseif ($firstArgument instanceof Expr\Array_) {
            $this->checkConfigArray($firstArgument, $line, $column);
        }
    }

    private function checkConfigArray(Expr\Array_ $array, int $line, int $column): void
    {
        foreach ($array->items as $item) {
            if (! $item->key instanceof String_) {
                continue;
            }

            $this->checkConfigKey($item->key->value, $line, $column);
        }
    }

    private function checkConfigKey(string $key, int $line, int $column): void
    {
        if (! str_contains($key, '.')) {
            return;
        }

        $prefix = strtolower(explode('.', $key, 2)[0]);
        $targetModule = $this->moduleFromConfigPrefix($prefix);
        if ($targetModule === null || strcasecmp($targetModule, $this->currentModule) === 0) {
            return;
        }

        $this->addViolation(
            'cross_module_config',
            $line,
            sprintf('Cross-module config access detected for module %s (%s).', $targetModule, $key),
            $column,
            $key
        );
    }

    private function checkTableOwnership(string $rawTable, int $line, int $column): void
    {
        $table = ModuleContext::normalizeTableName($rawTable);
        if ($table === '') {
            return;
        }

        $resolution = $this->tableOwnership->resolve($table, $this->currentModule);
        if ($resolution === null) {
            return;
        }

        if ($resolution['certainty'] === 'certain') {
            $this->addViolation(
                'cross_module_db_query',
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

            return;
        }

        $this->heuristicWarnings[] = [
            'file' => $this->filePath,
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

    private function checkRawSqlTables(string $sql, int $line): void
    {
        if (! preg_match_all('/\b(?:from|join|into|update)\s+[`"\']?([a-zA-Z0-9_]+)[`"\']?/i', $sql, $matches)) {
            return;
        }

        foreach (array_unique($matches[1]) as $rawTable) {
            $table = ModuleContext::normalizeTableName($rawTable);
            if ($table === '' || in_array($table, ['select', 'where', 'set', 'values', 'dual'], true)) {
                continue;
            }

            $resolution = $this->tableOwnership->resolve($table, $this->currentModule);
            if ($resolution === null) {
                continue;
            }

            $this->heuristicWarnings[] = [
                'file' => $this->filePath,
                'line' => max(1, $line),
                'table' => $table,
                'owner' => $resolution['owner'],
                'reason' => 'raw SQL query ('.$resolution['reason'].')',
                'message' => sprintf(
                    'Possible cross-module raw SQL query against table "%s" (inferred owner: %s; reason: %s).',
                    $table,
                    $resolution['owner'],
                    $resolution['reason']
                ),
            ];
        }
    }

    private function registerClassNode(mixed $classNode): void
    {
        if (! $classNode instanceof Name || $classNode->isSpecialClassName()) {
            return;
        }

        $this->registerCrossModuleReference(
            $this->normalizeName((string) $classNode),
            $classNode->getStartLine(),
            $this->columnForNode($classNode)
        );
    }

    private function registerCrossModuleReference(string $className, int $line, int $column): void
    {
        $reference = $this->context->moduleReference($className, $this->currentModule);
        if ($reference === null || $this->context->isLegalCrossModuleReference($reference)) {
            return;
        }

        if ($reference->isModel()) {
            $this->addViolation(
                'direct_model_import',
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
                $line,
                sprintf('Direct service import detected from module %s: %s.', $reference->module, $reference->className),
                $column,
                $reference->className
            );

            return;
        }

        $this->addViolation(
            'cross_module_import',
            $line,
            sprintf('Cross-module import detected outside %s: %s.', $this->context->contractsFolder(), $reference->className),
            $column,
            $reference->className
        );
    }

    private function addViolation(string $type, int $line, string $message, int $column = 1, string $target = ''): void
    {
        $line = max(1, $line);
        $column = max(1, $column);
        $key = sprintf('%s|%s|%d|%s', $type, $this->filePath, $line, $message);

        if (isset($this->violationIndex[$key])) {
            return;
        }

        $this->violationIndex[$key] = true;
        $this->violations[] = [
            'type' => $type,
            'file' => $this->filePath,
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
        if ($pos < 0 || $this->source === '') {
            return 1;
        }

        return DependencyGraph::columnForOffset($this->source, $pos);
    }

    private function fixHintForType(string $type): string
    {
        return match ($type) {
            'direct_model_import' => 'Depend on a published Contract interface returning a DTO instead of importing another module Model.',
            'direct_service_import' => 'Inject the target module Contract interface instead of its concrete Service class.',
            'cross_module_import' => 'Depend on the target module Contracts namespace instead of internal classes.',
            'cross_module_db_query' => 'Read or mutate another module data through its Contract interface instead of querying its tables.',
            'facade_bypass' => 'Inject an Auth module Contract interface instead of calling the Auth facade or auth() helper directly.',
            'cross_module_config' => 'Expose needed configuration through a Contract method instead of reading another module config.',
            default => 'Refactor to respect module boundaries.',
        };
    }

    private function normalizeName(string $name): string
    {
        return ltrim($name, '\\');
    }

    private function isAuthFacade(string $className): bool
    {
        return in_array($className, ['Auth', 'Illuminate\\Support\\Facades\\Auth'], true);
    }

    private function isConfigFacade(string $className): bool
    {
        return in_array($className, ['Config', 'Illuminate\\Support\\Facades\\Config'], true);
    }

    private function isDbFacade(string $className): bool
    {
        return in_array($className, ['DB', 'Illuminate\\Support\\Facades\\DB'], true);
    }

    private function isSchemaFacade(string $className): bool
    {
        return in_array($className, ['Schema', 'Illuminate\\Support\\Facades\\Schema'], true);
    }

    private function isDbConnectionCall(Node $node): bool
    {
        if (! $node instanceof Expr\StaticCall || ! $node->class instanceof Name || ! $node->name instanceof Identifier) {
            return false;
        }

        return $this->isDbFacade($this->normalizeName((string) $node->class))
            && strtolower($node->name->toString()) === 'connection';
    }

    private function isCrossModuleModelReference(string $className): bool
    {
        $reference = $this->context->moduleReference($className, $this->currentModule);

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
            'findmany',
            'first',
            'firstorfail',
            'firstorcreate',
            'firstornew',
            'sole',
            'all',
            'get',
            'pluck',
            'value',
            'exists',
            'doesntexist',
            'where',
            'wherein',
            'wherenot',
            'wherenull',
            'with',
            'withoutglobalscopes',
            'create',
            'insert',
            'upsert',
            'update',
            'updateorcreate',
            'delete',
            'destroy',
            'truncate',
            'sum',
            'count',
            'paginate',
            'chunk',
            'cursor',
            'lazy',
        ], true);
    }

    private function moduleFromConfigPrefix(string $prefix): ?string
    {
        $normalized = str_replace('-', '_', strtolower($prefix));

        foreach ($this->moduleNames as $moduleName) {
            $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $moduleName));
            if ($normalized === $snake || $normalized === strtolower($moduleName)) {
                return $moduleName;
            }
        }

        return null;
    }
}
