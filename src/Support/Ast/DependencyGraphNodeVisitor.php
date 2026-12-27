<?php

declare(strict_types=1);

namespace Modulate\Support\Ast;

use Modulate\Support\DependencyGraph;
use Modulate\Support\ModuleContext;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\UnionType;
use PhpParser\NodeVisitorAbstract;

/**
 * Single-pass AST visitor extracting contract edges, cross-module event flows,
 * and module-owned dispatched events (for microservices extraction).
 */
final class DependencyGraphNodeVisitor extends NodeVisitorAbstract
{
    /**
     * @var array<int, array{target: string, contract: string, line: int, column: int}>
     */
    public array $contracts = [];

    /**
     * @var array<int, array{target: string, event: string, line: int, column: int}>
     */
    public array $fires = [];

    /**
     * @var array<int, array{target: string, event: string, line: int, column: int}>
     */
    public array $listens = [];

    /**
     * Same-module events dispatched by this module (used by modulate:extract).
     *
     * @var array<int, array{event: string, class: string, line: int, column: int}>
     */
    public array $ownedEvents = [];

    private readonly bool $isListenerFile;

    public function __construct(
        private readonly ModuleContext $context,
        private readonly string $filePath,
        private readonly string $currentModule,
        private readonly string $source,
    ) {
        $this->isListenerFile = str_contains($this->filePath, '/Listeners/');
    }

    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Stmt\Use_) {
            foreach ($node->uses as $use) {
                if (($use->type | $node->type) !== Stmt\Use_::TYPE_NORMAL) {
                    continue;
                }

                $this->recordContract((string) $use->name, $use);
            }

            return null;
        }

        if ($node instanceof Stmt\GroupUse) {
            foreach ($node->uses as $use) {
                if (($use->type | $node->type) !== Stmt\Use_::TYPE_NORMAL) {
                    continue;
                }

                $name = Name::concat($node->prefix, $use->name);
                if ($name instanceof Name) {
                    $this->recordContract((string) $name, $use);
                }
            }

            return null;
        }

        if ($node instanceof FullyQualified) {
            if (! $node->isSpecialClassName()) {
                $this->recordContract($node->toString(), $node);
            }

            return null;
        }

        if ($node instanceof Expr\FuncCall) {
            if ($node->name instanceof Name && strtolower((string) $node->name) === 'event') {
                $firstArg = $node->args[0]->value ?? null;
                if ($firstArg instanceof Expr\New_ && $firstArg->class instanceof Name) {
                    $this->recordDispatchedEvent((string) $firstArg->class, $firstArg);
                }
            }

            return null;
        }

        if ($node instanceof Expr\StaticCall && $node->class instanceof Name && ! $node->class->isSpecialClassName()) {
            $className = ltrim((string) $node->class, '\\');
            $method = $node->name instanceof Identifier ? strtolower($node->name->toString()) : '';

            // Event::dispatch(new SomeEvent(...))
            if (in_array($className, ['Event', 'Illuminate\\Support\\Facades\\Event'], true)) {
                $firstArg = $node->args[0]->value ?? null;
                if ($method === 'dispatch' && $firstArg instanceof Expr\New_ && $firstArg->class instanceof Name) {
                    $this->recordDispatchedEvent((string) $firstArg->class, $firstArg);
                } elseif ($method === 'listen' && $firstArg instanceof Expr\ClassConstFetch && $firstArg->class instanceof Name) {
                    $this->recordListenedEvent((string) $firstArg->class, $firstArg->class);
                }

                return null;
            }

            // SomeEvent::dispatch(...), dispatchIf(...), dispatchUnless(...), dispatchSync(...), dispatchAfterResponse(...)
            if (in_array($method, ['dispatch', 'dispatchif', 'dispatchunless', 'dispatchsync', 'dispatchafterresponse'], true)) {
                $this->recordDispatchedEvent($className, $node);
            }

            return null;
        }

        if ($this->isListenerFile && $node instanceof Stmt\ClassMethod) {
            $methodName = strtolower($node->name->toString());
            if ($methodName === 'handle' || $methodName === '__invoke') {
                foreach ($node->params as $param) {
                    $this->recordListenerParamType($param->type);
                }
            }
        }

        return null;
    }

    private function recordListenerParamType(mixed $typeNode): void
    {
        if ($typeNode instanceof Name) {
            $this->recordListenedEvent((string) $typeNode, $typeNode);

            return;
        }

        if ($typeNode instanceof UnionType) {
            foreach ($typeNode->types as $subType) {
                if ($subType instanceof Name) {
                    $this->recordListenedEvent((string) $subType, $subType);
                }
            }
        }
    }

    private function recordContract(string $className, Node $node): void
    {
        $reference = $this->context->moduleReference($className, $this->currentModule);
        if ($reference === null || $reference->isSameModule || ! $reference->isContract()) {
            return;
        }

        $pos = $node->getStartFilePos();
        $this->contracts[] = [
            'target' => $reference->module,
            'contract' => $reference->shortName(),
            'line' => max(1, $node->getStartLine()),
            'column' => $pos >= 0 ? DependencyGraph::columnForOffset($this->source, $pos) : 1,
        ];
    }

    private function recordDispatchedEvent(string $className, Node $node): void
    {
        $reference = $this->context->moduleReference($className, $this->currentModule);
        if ($reference === null || ! $reference->isEvent()) {
            return;
        }

        $pos = $node->getStartFilePos();
        $line = max(1, $node->getStartLine());
        $column = $pos >= 0 ? DependencyGraph::columnForOffset($this->source, $pos) : 1;

        if ($reference->isSameModule) {
            $this->ownedEvents[] = [
                'event' => $reference->shortName(),
                'class' => $reference->className,
                'line' => $line,
                'column' => $column,
            ];

            return;
        }

        $this->fires[] = [
            'target' => $reference->module,
            'event' => $reference->shortName(),
            'line' => $line,
            'column' => $column,
        ];
    }

    private function recordListenedEvent(string $className, Node $node): void
    {
        $reference = $this->context->moduleReference($className, $this->currentModule);
        if ($reference === null || $reference->isSameModule || ! $reference->isEvent()) {
            return;
        }

        $pos = $node->getStartFilePos();
        $this->listens[] = [
            'target' => $reference->module,
            'event' => $reference->shortName(),
            'line' => max(1, $node->getStartLine()),
            'column' => $pos >= 0 ? DependencyGraph::columnForOffset($this->source, $pos) : 1,
        ];
    }
}
