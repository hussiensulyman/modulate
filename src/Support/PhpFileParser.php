<?php

declare(strict_types=1);

namespace Modulate\Support;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Memoizes PHP AST parsing and NameResolver traversal per normalized file path
 * so violation scanning and dependency graphing share a single parse pass.
 */
class PhpFileParser
{
    private Parser $parser;

    /**
     * @var array<string, array{ast: array<int, Node>|null, error: ?string}>
     */
    private array $cache = [];

    private int $parseCount = 0;

    public function __construct(?Parser $parser = null)
    {
        $this->parser = $parser ?? (new ParserFactory)->createForHostVersion();
    }

    /**
     * @return array{ast: array<int, Node>|null, error: ?string}
     */
    public function parse(string $path, ?string $content = null): array
    {
        $key = ModuleContext::normalizePath($path);

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        if ($content === null) {
            $loaded = @file_get_contents($key);
            if ($loaded === false) {
                $result = ['ast' => null, 'error' => sprintf('Unable to read file: %s', $key)];
                $this->cache[$key] = $result;

                return $result;
            }

            $content = $loaded;
        }

        $this->parseCount++;

        try {
            $ast = $this->parser->parse($content);
        } catch (Error $error) {
            $result = [
                'ast' => null,
                'error' => sprintf('Parse error on line %d: %s', $error->getStartLine(), $error->getMessage()),
            ];
            $this->cache[$key] = $result;

            return $result;
        } catch (\Throwable $error) {
            $result = [
                'ast' => null,
                'error' => sprintf('Parse failed: %s', $error->getMessage()),
            ];
            $this->cache[$key] = $result;

            return $result;
        }

        if (! is_array($ast)) {
            $result = ['ast' => null, 'error' => null];
            $this->cache[$key] = $result;

            return $result;
        }

        try {
            $traverser = new NodeTraverser(new NameResolver);
            $resolvedAst = $traverser->traverse($ast);
        } catch (\Throwable $error) {
            $result = [
                'ast' => null,
                'error' => sprintf('Name resolution failed: %s', $error->getMessage()),
            ];
            $this->cache[$key] = $result;

            return $result;
        }

        $result = ['ast' => $resolvedAst, 'error' => null];
        $this->cache[$key] = $result;

        return $result;
    }

    public function parseCount(): int
    {
        return $this->parseCount;
    }
}
