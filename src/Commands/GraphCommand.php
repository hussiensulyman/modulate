<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Support\ModuleAnalyzer;

class GraphCommand extends Command
{
    protected $signature = 'modulate:graph
        {--format=ascii : Output format: ascii, dot, html, mermaid}';

    protected $description = 'Output a module dependency graph from contract and event cross-references.';

    public function handle(): int
    {
        $format = strtolower((string) $this->option('format'));
        $analyzer = new ModuleAnalyzer;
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
            ];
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
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}}>  $graph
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
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}}>  $graph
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
        }

        $lines[] = '}';

        foreach ($lines as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}}>  $graph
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

        $html = <<<'HTML'
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Modulate Dependency Graph</title>
  <style>
    :root { --ink:#0c2329; --paper:#f8f6f2; --surface:#ffffff; --line:#d8d3c9; --accent:#e0472a; --cycle:#c81e1e; --teal:#0e7c86; --muted:#56666b; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:system-ui,-apple-system,"Segoe UI",sans-serif; background:var(--paper); color:var(--ink); }
    header { background:var(--ink); color:#f8f6f2; padding:1.25rem 1.75rem; border-bottom:3px solid var(--accent); display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:1rem; }
    header h1 { margin:0; font-size:1.25rem; letter-spacing:-0.02em; }
    .meta { display:flex; gap:1rem; font-size:0.85rem; color:#b8ccd0; }
    .controls { display:flex; gap:0.5rem; }
    .controls button { background:transparent; color:#f8f6f2; border:1px solid #35525a; padding:0.35rem 0.75rem; cursor:pointer; font-size:0.8rem; border-radius:4px; }
    .controls button.active { background:var(--accent); border-color:var(--accent); color:#fff; }
    .cycle-banner { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; border-radius:6px; padding:0.65rem 1rem; margin:1rem 1.75rem 0; max-width:1344px; font-size:0.85rem; }
    main { display:grid; grid-template-columns:1fr 300px; gap:1.25rem; padding:1.5rem 1.75rem; max-width:1400px; margin:0 auto; }
    @media (max-width:900px) { main { grid-template-columns:1fr; } }
    .stage { background:var(--surface); border:1px solid var(--line); border-radius:6px; overflow:hidden; }
    svg { width:100%; height:520px; display:block; }
    .node rect { fill:var(--surface); stroke:var(--ink); stroke-width:2; rx:6; cursor:pointer; transition:fill 150ms,stroke 150ms; }
    .node.active rect { fill:var(--ink); stroke:var(--accent); stroke-width:2.5; }
    .node text { font-size:13px; font-weight:600; fill:var(--ink); pointer-events:none; text-anchor:middle; dominant-baseline:central; }
    .node.active text { fill:#f8f6f2; }
    .edge { fill:none; stroke-width:2; opacity:0.8; transition:opacity 150ms,stroke-width 150ms; }
    .edge.contract { stroke:var(--teal); }
    .edge.event { stroke:var(--accent); stroke-dasharray:6 4; }
    .edge.cycle { stroke:var(--cycle); stroke-width:3; opacity:1; }
    .edge.dim { opacity:0.12; }
    .edge.highlight { opacity:1; stroke-width:3; }
    aside { background:var(--surface); border:1px solid var(--line); border-radius:6px; padding:1rem; font-size:0.88rem; }
    aside h2 { margin:0 0 0.75rem; font-size:1rem; }
    aside ul { margin:0.35rem 0 0.9rem; padding-left:1.1rem; color:var(--muted); }
    .legend { display:flex; flex-wrap:wrap; gap:1rem; padding:0.75rem 1rem; border-top:1px solid var(--line); font-size:0.8rem; color:var(--muted); }
    .swatch { display:inline-block; width:18px; height:3px; vertical-align:middle; margin-right:6px; }
    details { max-width:1400px; margin:0 auto 2rem; padding:0 1.75rem; }
    pre { background:var(--surface); border:1px solid var(--line); border-radius:6px; padding:1rem; overflow:auto; font-size:0.82rem; }
  </style>
</head>
<body>
  <header>
    <div>
      <h1>Modulate Dependency Graph</h1>
      <div class="meta" id="stats"></div>
    </div>
    <div class="controls">
      <button type="button" class="active" data-filter="all">All Edges</button>
      <button type="button" data-filter="contract">Contracts Only</button>
      <button type="button" data-filter="event">Events Only</button>
    </div>
  </header>
  <div id="cycle-banner" class="cycle-banner" hidden></div>
  <main>
    <section class="stage">
      <svg id="diagram" viewBox="0 0 900 520" role="img" aria-label="Module dependency graph"></svg>
      <div class="legend">
        <span><i class="swatch" style="background:#0e7c86"></i>Contract dependency</span>
        <span><i class="swatch" style="border-top:2px dashed #e0472a"></i>Event flow (fires / listens)</span>
        <span><i class="swatch" style="background:#c81e1e"></i>Circular dependency</span>
        <span>Click any module node to inspect edges</span>
      </div>
    </section>
    <aside id="inspector">
      <h2>Module Inspector</h2>
      <p style="color:var(--muted)">Select a module node in the graph to inspect its contract dependencies and event flows.</p>
    </aside>
  </main>
  <details>
    <summary style="cursor:pointer;font-weight:600;margin-bottom:0.5rem">Raw Graph JSON</summary>
    <pre id="graph"></pre>
  </details>
  <script>
    const graph = __GRAPH_JSON__;
    const cycles = __CYCLES_JSON__;
    document.getElementById('graph').textContent = JSON.stringify(graph, null, 2);

    const cycleEdgeSet = new Set();
    cycles.forEach((cycle) => {
      for (let i = 0; i < cycle.length - 1; i++) {
        cycleEdgeSet.add(`${cycle[i]}->${cycle[i + 1]}`);
      }
    });

    if (cycles.length > 0) {
      const banner = document.getElementById('cycle-banner');
      banner.hidden = false;
      banner.textContent = 'Circular dependencies detected: ' + cycles.map((c) => c.join(' -> ')).join(' | ');
    }

    const modules = Object.keys(graph);
    const edges = [];
    modules.forEach((mod) => {
      const node = graph[mod];
      Object.entries(node.contracts || {}).forEach(([target, list]) => {
        list.forEach((name) => edges.push({
          from: mod,
          to: target,
          kind: 'contract',
          label: name,
          inCycle: cycleEdgeSet.has(`${mod}->${target}`),
        }));
      });
      ((node.events && node.events.fires) || []).forEach((e) => {
        edges.push({ from: mod, to: e.target, kind: 'event', label: 'fires ' + e.event, inCycle: false });
      });
      ((node.events && node.events.listens) || []).forEach((e) => {
        edges.push({ from: e.target, to: mod, kind: 'event', label: 'listens ' + e.event, inCycle: false });
      });
    });

    document.getElementById('stats').textContent =
      modules.length + ' modules · ' + edges.length + ' dependency edges' + (cycles.length > 0 ? ' · ' + cycles.length + ' cycle(s)' : '');

    const svg = document.getElementById('diagram');
    const ns = 'http://www.w3.org/2000/svg';
    const positions = {};
    const cx = 450, cy = 260;
    const rx = Math.min(320, 140 + modules.length * 28);
    const ry = Math.min(185, 110 + modules.length * 16);
    modules.forEach((mod, i) => {
      const angle = (Math.PI * 2 * i) / Math.max(modules.length, 1) - Math.PI / 2;
      positions[mod] = modules.length === 1
        ? { x: cx, y: cy }
        : { x: cx + rx * Math.cos(angle), y: cy + ry * Math.sin(angle) };
    });

    let activeModule = null;
    let activeFilter = 'all';

    function el(tag, text, attrs) {
      const node = document.createElement(tag);
      if (text !== undefined && text !== null) node.textContent = String(text);
      if (attrs) Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
      return node;
    }

    function render() {
      svg.textContent = '';
      const defs = document.createElementNS(ns, 'defs');
      [['arrow-contract', '#0e7c86'], ['arrow-event', '#e0472a'], ['arrow-cycle', '#c81e1e']].forEach(([id, color]) => {
        const marker = document.createElementNS(ns, 'marker');
        marker.setAttribute('id', id);
        marker.setAttribute('viewBox', '0 0 10 10');
        marker.setAttribute('refX', '9');
        marker.setAttribute('refY', '5');
        marker.setAttribute('markerWidth', '7');
        marker.setAttribute('markerHeight', '7');
        marker.setAttribute('orient', 'auto-start-reverse');
        const path = document.createElementNS(ns, 'path');
        path.setAttribute('d', 'M 0 1 L 10 5 L 0 9 z');
        path.setAttribute('fill', color);
        marker.appendChild(path);
        defs.appendChild(marker);
      });
      svg.appendChild(defs);

      edges.forEach((edge, idx) => {
        if (activeFilter !== 'all' && edge.kind !== activeFilter) return;
        const a = positions[edge.from];
        const b = positions[edge.to];
        if (!a || !b) return;
        const mx = (a.x + b.x) / 2 + (idx % 2 === 0 ? 18 : -18);
        const my = (a.y + b.y) / 2 - 22;
        const path = document.createElementNS(ns, 'path');
        path.setAttribute('d', `M ${a.x} ${a.y} Q ${mx} ${my} ${b.x} ${b.y}`);
        const related = !activeModule || edge.from === activeModule || edge.to === activeModule;
        const cycleClass = edge.inCycle ? ' cycle' : '';
        path.setAttribute('class', 'edge ' + edge.kind + cycleClass + (activeModule ? (related ? ' highlight' : ' dim') : ''));
        path.setAttribute('marker-end', 'url(#arrow-' + (edge.inCycle ? 'cycle' : edge.kind) + ')');
        const title = document.createElementNS(ns, 'title');
        title.textContent = `${edge.from} -> ${edge.to} (${edge.label}${edge.inCycle ? ' · CYCLE' : ''})`;
        path.appendChild(title);
        svg.appendChild(path);
      });

      modules.forEach((mod) => {
        const pos = positions[mod];
        const g = document.createElementNS(ns, 'g');
        g.setAttribute('class', 'node' + (activeModule === mod ? ' active' : ''));
        const w = Math.max(112, mod.length * 9 + 34);
        const rect = document.createElementNS(ns, 'rect');
        rect.setAttribute('x', pos.x - w / 2);
        rect.setAttribute('y', pos.y - 20);
        rect.setAttribute('width', w);
        rect.setAttribute('height', 40);
        const text = document.createElementNS(ns, 'text');
        text.setAttribute('x', pos.x);
        text.setAttribute('y', pos.y);
        text.textContent = mod;
        g.appendChild(rect);
        g.appendChild(text);
        g.addEventListener('click', () => {
          activeModule = activeModule === mod ? null : mod;
          render();
          renderInspector();
        });
        svg.appendChild(g);
      });
    }

    function appendListSection(parent, heading, items) {
      parent.appendChild(el('strong', `${heading} (${items.length})`));
      const ul = el('ul');
      if (items.length === 0) {
        ul.appendChild(el('li', 'None'));
      } else {
        items.forEach((item) => {
          const li = el('li');
          li.appendChild(document.createTextNode(item.prefix));
          li.appendChild(el('code', item.code));
          ul.appendChild(li);
        });
      }
      parent.appendChild(ul);
    }

    function renderInspector() {
      const box = document.getElementById('inspector');
      box.textContent = '';
      if (!activeModule) {
        box.appendChild(el('h2', 'Module Inspector'));
        box.appendChild(el('p', 'Select a module node in the graph to inspect its contract dependencies and event flows.', { style: 'color:var(--muted)' }));
        return;
      }
      const node = graph[activeModule];
      const contracts = Object.entries(node.contracts || {}).flatMap(([t, l]) => l.map((c) => ({ prefix: `${t} via `, code: c })));
      const fires = ((node.events && node.events.fires) || []).map((e) => ({ prefix: `-> ${e.target}: `, code: e.event }));
      const listens = ((node.events && node.events.listens) || []).map((e) => ({ prefix: `<- ${e.target}: `, code: e.event }));

      box.appendChild(el('h2', activeModule));
      appendListSection(box, 'Contracts', contracts);
      appendListSection(box, 'Fires Events', fires);
      appendListSection(box, 'Listens to Events', listens);
    }

    document.querySelectorAll('.controls button').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.controls button').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        activeFilter = btn.dataset.filter;
        render();
      });
    });

    render();
  </script>
</body>
</html>
HTML;

        $rendered = str_replace(['__GRAPH_JSON__', '__CYCLES_JSON__'], [$json, $cyclesJson], $html);
        foreach (explode("\n", $rendered) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{contracts: array<string, array<int, string>>, events: array{fires: array<int, array{target: string, event: string}>, listens: array<int, array{target: string, event: string}>}}>  $graph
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
