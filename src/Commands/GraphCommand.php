<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ModuleContext;
use Modulate\Support\ViolationScanner;

class GraphCommand extends Command
{
    protected $signature = 'modulate:graph
        {--format=ascii : Output format: ascii, dot, html, mermaid}
        {--include-violations : Overlay illegal cross-module import violations onto the graph}';

    protected $description = 'Output a module dependency graph from contract, event, and optional violation cross-references.';

    public function handle(): int
    {
        $rawFormat = $this->option('format');
        $format = strtolower(is_string($rawFormat) ? $rawFormat : 'ascii');
        $includeViolations = (bool) $this->option('include-violations');
        $context = ModuleContext::fromConfig();
        $analyzer = new ModuleAnalyzer($context);
        $modules = $analyzer->discoverModules();

        if ($modules === []) {
            $this->components->warn('No modules found.');

            return self::SUCCESS;
        }

        $graph = [];
        foreach ($modules as $module) {
            $graph[$module] = [
                'contracts' => $analyzer->contractDependencies($module),
                'events' => $analyzer->eventDependencies($module),
                'violations' => [],
            ];
        }

        if ($includeViolations) {
            $scanner = new ViolationScanner($context);
            foreach ($scanner->scan() as $violation) {
                if (! in_array($violation['type'], ['direct_model_import', 'direct_service_import', 'cross_module_import'], true)) {
                    continue;
                }

                $from = $context->moduleFromPath($violation['file']);
                $ref = $context->moduleReference($violation['target'], $from);
                if ($from === null || $ref === null || ! isset($graph[$from])) {
                    continue;
                }

                $graph[$from]['violations'][] = [
                    'target' => $ref->module,
                    'type' => $violation['type'],
                    'detail' => $ref->shortName(),
                ];
            }
        }

        $cycles = $analyzer->detectCircularDependencies();

        return match ($format) {
            'ascii' => $this->renderAscii($graph, $cycles),
            'dot' => $this->renderDot($graph, $cycles),
            'html' => $this->renderHtml($graph, $cycles),
            'mermaid' => $this->renderMermaid($graph, $cycles),
            default => $this->invalidFormat($format),
        };
    }

    /**
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}, violations: array<int, array{target: string, type: string, detail: string}>}>  $graph
     * @param  array<int, array<int, string>>  $cycles
     */
    private function renderAscii(array $graph, array $cycles = []): int
    {
        $this->line('Module Dependency Graph');
        $this->line(str_repeat('=', 43));

        foreach ($graph as $module => $node) {
            $this->line($module);

            if ($node['contracts'] === []) {
                $this->line('  depends on (contracts): none');
            } else {
                $this->line('  depends on (contracts):');
                foreach ($node['contracts'] as $target => $contracts) {
                    foreach ($contracts as $contract) {
                        $this->line(sprintf('    <- %s via %s', $target, $contract));
                    }
                }
            }

            if ($node['events']['listens'] === []) {
                $this->line('  listens to (events): none');
            } else {
                $this->line('  listens to (events):');
                foreach ($node['events']['listens'] as $edge) {
                    $this->line(sprintf('    <- %s %s', $edge['target'], $edge['event']));
                }
            }

            if ($node['events']['fires'] === []) {
                $this->line('  fires (events): none');
            } else {
                $this->line('  fires (events):');
                foreach ($node['events']['fires'] as $edge) {
                    $this->line(sprintf('    -> %s %s', $edge['target'], $edge['event']));
                }
            }

            if ($node['violations'] !== []) {
                $this->line('  violations (illegal):');
                foreach ($node['violations'] as $edge) {
                    $this->line(sprintf('    !> %s via %s (%s)', $edge['target'], $edge['detail'], $edge['type']));
                }
            }

            $this->newLine();
        }

        if ($cycles !== []) {
            $this->components->warn('Circular dependencies detected:');
            foreach ($cycles as $cycle) {
                $this->line('  ! '.implode(' -> ', $cycle));
            }
        }

        $this->line(str_repeat('=', 43));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}, violations: array<int, array{target: string, type: string, detail: string}>}>  $graph
     * @param  array<int, array<int, string>>  $cycles
     */
    private function renderDot(array $graph, array $cycles = []): int
    {
        $lines = [
            'digraph ModulateDependencies {',
            '  rankdir=LR;',
            '  node [shape=box, style=rounded];',
        ];

        foreach ($cycles as $cycle) {
            $lines[] = sprintf('  // circular dependency: %s', implode(' -> ', $cycle));
        }

        foreach ($graph as $module => $node) {
            $lines[] = sprintf('  "%s";', $module);

            foreach ($node['contracts'] as $target => $contracts) {
                foreach ($contracts as $contract) {
                    $lines[] = sprintf(
                        '  "%s" -> "%s" [label="contract:%s"];',
                        $module,
                        $target,
                        $contract
                    );
                }
            }

            foreach ($node['events']['listens'] as $edge) {
                $lines[] = sprintf(
                    '  "%s" -> "%s" [label="listens:%s", style=dashed];',
                    $module,
                    $edge['target'],
                    $edge['event']
                );
            }

            foreach ($node['events']['fires'] as $edge) {
                $lines[] = sprintf(
                    '  "%s" -> "%s" [label="fires:%s", color=blue];',
                    $module,
                    $edge['target'],
                    $edge['event']
                );
            }

            foreach ($node['violations'] as $edge) {
                $lines[] = sprintf(
                    '  "%s" -> "%s" [label="violation:%s", color=red, style=dotted];',
                    $module,
                    $edge['target'],
                    $edge['detail']
                );
            }
        }

        $lines[] = '}';

        foreach ($lines as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}, violations?: array<int, array{target: string, type: string, detail: string}>}>  $graph
     * @param  array<int, array<int, string>>  $cycles
     */
    private function renderHtml(array $graph, array $cycles = []): int
    {
        $jsonFlags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $json = json_encode($graph, $jsonFlags);
        $cyclesJson = json_encode($cycles, $jsonFlags);

        if ($json === false || $cyclesJson === false) {
            $this->components->error('Failed to encode graph payload.');

            return self::FAILURE;
        }

        $templatePath = dirname(__DIR__, 2).'/resources/graph-template.html';
        if (! is_file($templatePath)) {
            $this->components->error(sprintf('Graph template not found: %s', $templatePath));

            return self::FAILURE;
        }

        $template = (string) file_get_contents($templatePath);
        $rendered = str_replace(['__GRAPH_JSON__', '__CYCLES_JSON__'], [$json, $cyclesJson], $template);
        foreach (explode("\n", $rendered) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}, violations: array<int, array{target: string, type: string, detail: string}>}>  $graph
     * @param  array<int, array<int, string>>  $cycles
     */
    private function renderMermaid(array $graph, array $cycles = []): int
    {
        $lines = ['flowchart LR'];

        foreach ($cycles as $cycle) {
            $lines[] = sprintf('  %%%% circular dependency: %s', implode(' -> ', $cycle));
        }

        foreach (array_keys($graph) as $module) {
            $id = $this->mermaidId($module);
            $lines[] = sprintf('  %s["%s"]', $id, $module);
        }

        foreach ($graph as $module => $node) {
            $fromId = $this->mermaidId($module);

            foreach ($node['contracts'] as $target => $contracts) {
                $toId = $this->mermaidId($target);
                foreach ($contracts as $contract) {
                    $lines[] = sprintf('  %s -->|"contract: %s"| %s', $fromId, $contract, $toId);
                }
            }

            foreach ($node['events']['fires'] as $edge) {
                $lines[] = sprintf(
                    '  %s -.->|"fires: %s"| %s',
                    $fromId,
                    $edge['event'],
                    $this->mermaidId($edge['target'])
                );
            }

            foreach ($node['events']['listens'] as $edge) {
                $lines[] = sprintf(
                    '  %s -.->|"listens: %s"| %s',
                    $fromId,
                    $edge['event'],
                    $this->mermaidId($edge['target'])
                );
            }

            foreach ($node['violations'] as $edge) {
                $lines[] = sprintf(
                    '  %s -.->|"violation: %s"| %s',
                    $fromId,
                    $edge['detail'],
                    $this->mermaidId($edge['target'])
                );
            }
        }

        foreach ($lines as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    private function mermaidId(string $module): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_]/', '_', $module);
    }

    private function invalidFormat(string $format): int
    {
        $this->components->error(sprintf('Invalid format [%s]. Allowed: ascii, dot, html, mermaid.', $format));

        return self::FAILURE;
    }
}
