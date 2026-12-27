<?php

declare(strict_types=1);

namespace Modulate\Support;

use Modulate\Support\Ast\DependencyGraphNodeVisitor;
use Modulate\Support\Ast\ViolationNodeVisitor;
use PhpParser\Error;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

/**
 * Single-pass streaming AST pipeline: reads each PHP file once, parses once,
 * runs NameResolver + ViolationNodeVisitor + DependencyGraphNodeVisitor in ONE
 * NodeTraverser pass, and releases the AST immediately after each file for
 * O(largest single file) AST heap usage.
 */
final class ModuleScanPipeline
{
    private Parser $parser;

    public function __construct(?Parser $parser = null)
    {
        $this->parser = $parser ?? (new ParserFactory)->createForHostVersion();
    }

    /**
     * @return array{
     *   violations: array<int, array{type: string, file: string, line: int, column: int, target: string, message: string, fix: string}>,
     *   heuristic_warnings: array<int, array{file: string, line: int, table: string, owner: string, reason: string, message: string}>,
     *   failed_files: array<int, string>,
     *   warnings: array<int, string>,
     *   files_scanned: int,
     *   parsed_files: int,
     *   matched_namespace_files: int,
     *   graph: DependencyGraph,
     *   contents: array<string, string>
     * }
     */
    public function run(ModuleContext $context, bool $retainContents = false): array
    {
        $violations = [];
        $heuristicWarnings = [];
        $failedFiles = [];
        $warnings = [];
        $filesScanned = 0;
        $parsedFiles = 0;
        $matchedNamespaceFiles = 0;
        $contents = [];

        $contractEdges = [];
        $eventEdges = [];
        $ownedEvents = [];

        if (! $context->exists()) {
            return [
                'violations' => [],
                'heuristic_warnings' => [],
                'failed_files' => [],
                'warnings' => [],
                'files_scanned' => 0,
                'parsed_files' => 0,
                'matched_namespace_files' => 0,
                'graph' => DependencyGraph::fromRaw([], [], []),
                'contents' => [],
            ];
        }

        $moduleNames = $context->discoverModules();
        $tableOwnership = new TableOwnershipResolver($context, $moduleNames);
        $excludeDirs = $context->excludePaths();

        foreach ($moduleNames as $module) {
            $contractEdges[$module] = [];
            $eventEdges[$module] = ['fires' => [], 'listens' => []];
            $ownedEvents[$module] = [];

            $modulePath = $context->modulePath($module);
            if (! is_dir($modulePath)) {
                continue;
            }

            $finder = (new Finder)
                ->files()
                ->name('*.php')
                ->notName('*.blade.php')
                ->in($modulePath)
                ->sortByName();

            if ($excludeDirs !== []) {
                $finder->exclude($excludeDirs);
            }

            $seenContracts = [];
            $seenFires = [];
            $seenListens = [];
            $seenOwned = [];

            foreach ($finder as $file) {
                $path = ModuleContext::normalizePath($file->getRealPath() ?: $file->getPathname());
                $source = $file->getContents();
                $filesScanned++;

                if ($retainContents) {
                    $contents[$path] = $source;
                }

                try {
                    $ast = $this->parser->parse($source);
                } catch (Error $error) {
                    $failedFiles[] = $path;
                    $warnings[] = sprintf('AST parsing failed for %s: Parse error on line %d: %s', $path, $error->getStartLine(), $error->getMessage());

                    continue;
                } catch (\Throwable $error) {
                    $failedFiles[] = $path;
                    $warnings[] = sprintf('AST parsing failed for %s: %s', $path, $error->getMessage());

                    continue;
                }

                if (! is_array($ast)) {
                    continue;
                }

                $parsedFiles++;

                $violationVisitor = new ViolationNodeVisitor(
                    $context,
                    $tableOwnership,
                    $moduleNames,
                    $path,
                    $module,
                    $source,
                );
                $graphVisitor = new DependencyGraphNodeVisitor(
                    $context,
                    $path,
                    $module,
                    $source,
                );

                try {
                    $traverser = new NodeTraverser;
                    $traverser->addVisitor(new NameResolver);
                    $traverser->addVisitor($violationVisitor);
                    $traverser->addVisitor($graphVisitor);
                    $traverser->traverse($ast);
                } catch (\Throwable $error) {
                    $failedFiles[] = $path;
                    $warnings[] = sprintf('AST traversal failed for %s: %s', $path, $error->getMessage());

                    continue;
                } finally {
                    // Explicitly release the AST object graph immediately after each file.
                    unset($ast, $traverser);
                }

                if ($violationVisitor->matchedNamespace) {
                    $matchedNamespaceFiles++;
                }

                foreach ($violationVisitor->violations as $violation) {
                    $violations[] = $violation;
                }

                foreach ($violationVisitor->heuristicWarnings as $warning) {
                    $heuristicWarnings[] = $warning;
                }

                foreach ($graphVisitor->contracts as $edge) {
                    $sig = $edge['target'].'|'.$edge['contract'];
                    if (isset($seenContracts[$sig])) {
                        continue;
                    }

                    $seenContracts[$sig] = true;
                    $contractEdges[$module][$edge['target']] ??= [];
                    $contractEdges[$module][$edge['target']][] = [
                        'contract' => $edge['contract'],
                        'file' => $path,
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                    ];
                }

                foreach ($graphVisitor->fires as $edge) {
                    $sig = $edge['target'].'|'.$edge['event'];
                    if (isset($seenFires[$sig])) {
                        continue;
                    }

                    $seenFires[$sig] = true;
                    $eventEdges[$module]['fires'][] = [
                        'target' => $edge['target'],
                        'event' => $edge['event'],
                        'file' => $path,
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                    ];
                }

                foreach ($graphVisitor->listens as $edge) {
                    $sig = $edge['target'].'|'.$edge['event'];
                    if (isset($seenListens[$sig])) {
                        continue;
                    }

                    $seenListens[$sig] = true;
                    $eventEdges[$module]['listens'][] = [
                        'target' => $edge['target'],
                        'event' => $edge['event'],
                        'file' => $path,
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                    ];
                }

                foreach ($graphVisitor->ownedEvents as $edge) {
                    $sig = $edge['class'];
                    if (isset($seenOwned[$sig])) {
                        continue;
                    }

                    $seenOwned[$sig] = true;
                    $ownedEvents[$module][] = [
                        'event' => $edge['event'],
                        'class' => $edge['class'],
                        'file' => $path,
                        'line' => $edge['line'],
                        'column' => $edge['column'],
                    ];
                }
            }

            foreach ($contractEdges[$module] as &$edges) {
                usort($edges, static fn (array $a, array $b): int => strcmp($a['contract'], $b['contract']));
            }
            unset($edges);
            ksort($contractEdges[$module]);
        }

        return [
            'violations' => $violations,
            'heuristic_warnings' => $heuristicWarnings,
            'failed_files' => array_values(array_unique($failedFiles)),
            'warnings' => array_values(array_unique($warnings)),
            'files_scanned' => $filesScanned,
            'parsed_files' => $parsedFiles,
            'matched_namespace_files' => $matchedNamespaceFiles,
            'graph' => DependencyGraph::fromRaw($contractEdges, $eventEdges, $ownedEvents),
            'contents' => $contents,
        ];
    }
}
