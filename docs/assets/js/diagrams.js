/* Modulate Documentation Site — Interactive Diagrams, Builders & Page Controllers */
(() => {
  'use strict';

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function highlight(el, lang) {
    if (typeof window.modulateHighlight === 'function') {
      window.modulateHighlight(el, lang, true);
    }
  }

  /* ========================================================================
     1. Home Page: Interactive Modular Boundary Explorer (SVG + Mobile Cards)
     ======================================================================== */
  const MODULE_INFO = {
    auth: {
      name: 'Auth Module',
      path: 'app/Modules/Auth/',
      role: 'Owns the User model, authentication flows, and subscription state.',
      exposes: 'UserServiceInterface, SubscriptionActivated',
      depends: 'Shared primitives only',
      cmd: 'php artisan modulate:extract Auth',
    },
    order: {
      name: 'Order Module',
      path: 'app/Modules/Order/',
      role: 'Owns orders, order items, fulfillment status, and order migrations.',
      exposes: 'OrderServiceInterface, OrderPlaced',
      depends: 'Auth (UserServiceInterface), listens to SubscriptionActivated',
      cmd: 'php artisan modulate:extract Order',
    },
    billing: {
      name: 'Billing Module',
      path: 'app/Modules/Billing/',
      role: 'Owns invoices, checkout, and payment status transitions.',
      exposes: 'PaymentCompleted',
      depends: 'Auth (UserServiceInterface), Order (OrderServiceInterface)',
      cmd: 'php artisan modulate:extract Billing',
    },
    notification: {
      name: 'Notification Module',
      path: 'app/Modules/Notification/',
      role: 'Reacts to domain events to send emails, webhooks, and alerts.',
      exposes: 'Listeners only (zero incoming sync dependencies)',
      depends: 'Listens to PaymentCompleted and OrderPlaced',
      cmd: 'php artisan modulate:extract Notification',
    },
    shared: {
      name: 'Shared Module',
      path: 'app/Modules/Shared/',
      role: 'Infrastructure primitives only: base DTOs, exceptions, enums, traits. Zero business logic.',
      exposes: 'BaseDTO, AppException, global Enums',
      depends: 'None (leaf foundation)',
      cmd: 'php artisan modulate:list',
    },
  };

  function initBoundaryExplorer() {
    const svg = document.getElementById('boundary-svg');
    const mobileCards = document.querySelectorAll('.mobile-mod-card[data-module]');
    if (!svg && !mobileCards.length) return;

    const nodes = svg ? svg.querySelectorAll('.mod-node') : [];
    const edges = svg ? svg.querySelectorAll('.edge-path') : [];
    const violationLayer = svg ? svg.querySelector('#violation-layer') : null;
    const validFlowsLayer = svg ? svg.querySelector('#valid-flows-layer') : null;
    const extractBadges = svg ? svg.querySelectorAll('.extract-badge') : [];
    const inspectorTitle = document.getElementById('inspector-title');
    const inspectorText = document.getElementById('inspector-text');
    const inspectorMeta = document.getElementById('inspector-meta');
    const inspectorBody = document.getElementById('inspector-body');
    const modeButtons = document.querySelectorAll('[data-diagram-mode]');
    const pulsePaths = svg ? svg.querySelectorAll('.packet-dot') : [];

    let activeMode = 'valid';
    let selectedModule = null;

    function triggerSwap(el, cls = 'is-updating') {
      if (!el) return;
      el.classList.remove(cls);
      void el.offsetWidth;
      el.classList.add(cls);
    }

    function updateInspector(animate = false) {
      if (!inspectorTitle || !inspectorText) return;
      if (animate) triggerSwap(inspectorBody);

      if (activeMode === 'violation') {
        inspectorTitle.textContent = 'Violation detected by modulate:check';
        inspectorText.textContent =
          'Billing directly imports Order\\Models\\Order and calls Auth::user() outside Auth. Both bypass Contracts and fail CI linting.';
        if (inspectorMeta) {
          inspectorMeta.innerHTML =
            '<span class="tag tag-critical">direct_model_import</span> ' +
            '<span class="tag tag-critical">facade_bypass</span> ' +
            '<span class="inspector-cmd-row"><code>php artisan modulate:check --use-ast</code><button type="button" class="inspector-copy-btn" data-copy="php artisan modulate:check --use-ast">Copy</button></span>';
        }
        return;
      }

      if (activeMode === 'extract') {
        inspectorTitle.textContent = 'Microservice extraction readiness';
        inspectorText.textContent =
          'Because Order communicates strictly via OrderServiceInterface and domain events, moving Order into order-service requires swapping one container binding to an HTTP client.';
        if (inspectorMeta) {
          inspectorMeta.innerHTML =
            '<span class="tag tag-cobalt">OrderServiceHttpClient</span> ' +
            '<span class="inspector-cmd-row"><code>php artisan modulate:extract Order</code><button type="button" class="inspector-copy-btn" data-copy="php artisan modulate:extract Order">Copy</button></span>';
        }
        return;
      }

      if (selectedModule && MODULE_INFO[selectedModule]) {
        const info = MODULE_INFO[selectedModule];
        inspectorTitle.textContent = `${info.name} (${info.path})`;
        inspectorText.textContent = `${info.role} Exposes: ${info.exposes}. Depends on: ${info.depends}.`;
        if (inspectorMeta) {
          const safeCmd = escapeHtml(info.cmd);
          inspectorMeta.innerHTML =
            `<span class="inspector-cmd-row"><code>${safeCmd}</code><button type="button" class="inspector-copy-btn" data-copy="${safeCmd}">Copy</button></span>`;
        }
        return;
      }

      inspectorTitle.textContent = 'Click any module to inspect its boundary';
      inspectorText.textContent =
        'Solid cobalt arrows represent synchronous Contracts (queries). Dashed emerald arrows represent asynchronous Domain Events (side effects).';
      if (inspectorMeta) {
        inspectorMeta.innerHTML =
          '<span class="tag">5 modules</span> <span class="tag tag-cobalt">3 Contracts</span> <span class="tag tag-emerald">3 Domain Events</span>';
      }
    }

    function renderDiagramState(animate = false) {
      if (validFlowsLayer) {
        validFlowsLayer.style.opacity = activeMode === 'violation' ? '0.16' : '1';
        validFlowsLayer.style.transition = 'opacity 220ms cubic-bezier(0.25, 1, 0.5, 1)';
      }

      if (violationLayer) {
        violationLayer.style.display = activeMode === 'violation' ? 'inline' : 'none';
        if (animate && activeMode === 'violation') {
          triggerSwap(violationLayer, 'topology-enter');
        }
      }

      extractBadges.forEach((el) => {
        el.style.display = activeMode === 'extract' ? 'inline' : 'none';
        if (animate && activeMode === 'extract') {
          triggerSwap(el, 'topology-enter');
        }
      });

      nodes.forEach((node) => {
        const id = node.getAttribute('data-module');
        node.classList.toggle('is-selected', selectedModule === id);
        if (!selectedModule) {
          node.classList.remove('is-dimmed');
          return;
        }
        const connected = Array.from(edges).some((edge) => {
          const from = edge.getAttribute('data-from');
          const to = edge.getAttribute('data-to');
          return (from === selectedModule && to === id) || (to === selectedModule && from === id);
        });
        node.classList.toggle('is-dimmed', id !== selectedModule && !connected);
      });

      mobileCards.forEach((card) => {
        const id = card.getAttribute('data-module');
        const selected = selectedModule === id;
        card.classList.toggle('is-selected', selected);
        card.setAttribute('aria-pressed', String(selected));
      });

      edges.forEach((edge) => {
        if (!selectedModule) {
          edge.classList.remove('is-dimmed', 'is-highlighted');
          return;
        }
        const from = edge.getAttribute('data-from');
        const to = edge.getAttribute('data-to');
        const touches = from === selectedModule || to === selectedModule;
        edge.classList.toggle('is-dimmed', !touches);
        edge.classList.toggle('is-highlighted', touches);
      });

      pulsePaths.forEach((pulse) => {
        if (!selectedModule) {
          pulse.classList.remove('is-dimmed');
          return;
        }
        const from = pulse.getAttribute('data-from');
        const to = pulse.getAttribute('data-to');
        pulse.classList.toggle('is-dimmed', from !== selectedModule && to !== selectedModule);
      });

      updateInspector(animate);
    }

    const bindSelect = (el) => {
      const activate = () => {
        const id = el.getAttribute('data-module');
        selectedModule = selectedModule === id ? null : id;
        if (activeMode !== 'valid') {
          activeMode = 'valid';
          modeButtons.forEach((btn) => {
            btn.setAttribute('aria-pressed', String(btn.getAttribute('data-diagram-mode') === 'valid'));
          });
        }
        renderDiagramState(true);
      };
      el.addEventListener('click', activate);
      if (el.tagName.toLowerCase() !== 'button') {
        el.addEventListener('keydown', (e) => {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            activate();
          }
        });
      }
    };

    nodes.forEach(bindSelect);
    mobileCards.forEach(bindSelect);

    modeButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeMode = btn.getAttribute('data-diagram-mode') || 'valid';
        selectedModule = null;
        modeButtons.forEach((b) => {
          b.setAttribute('aria-pressed', String(b === btn));
        });
        renderDiagramState(true);
      });
    });

    renderDiagramState(false);
  }

  /* ========================================================================
     2. Home Page: The Three Rules Interactive Code Switcher (Order Domain)
     ======================================================================== */
  const RULES_CODE = {
    '1': {
      filename: 'app/Modules/Billing/Services/CheckoutService.php',
      html: `<span class="tok-com">// Violation: direct cross-module Model import</span>
<span class="tok-bad">use App\\Modules\\Order\\Models\\Order;</span>

<span class="tok-bad">$order = Order::findOrFail($orderId);</span>

<span class="tok-com">// Modulate rule: depend on the published Contract instead</span>
<span class="tok-ok">use App\\Modules\\Order\\Contracts\\OrderServiceInterface;</span>

<span class="tok-kw">public function</span> __construct(
    <span class="tok-kw">private</span> <span class="tok-type">OrderServiceInterface</span> <span class="tok-var">$orders</span>,
) {}

<span class="tok-ok">$order = $this-&gt;orders-&gt;find($orderId);</span> <span class="tok-com">// returns readonly OrderDTO</span>`,
    },
    '2': {
      filename: 'app/Modules/Auth/Services/SubscriptionService.php',
      html: `<span class="tok-com">// Need data synchronously? Call a Contract.</span>
<span class="tok-ok"><span class="tok-var">$user</span> = <span class="tok-var">$this</span>-&gt;users-&gt;find(<span class="tok-var">$userId</span>);</span>

<span class="tok-com">// Something happened? Fire a past-tense Domain Event.</span>
<span class="tok-ok">event(<span class="tok-kw">new</span> <span class="tok-type">SubscriptionActivated</span>(<span class="tok-var">$user</span>-&gt;id, <span class="tok-var">$planId</span>));</span>

<span class="tok-com">// Order &amp; Notification modules react via Listeners</span>
<span class="tok-com">// without Auth ever knowing they exist.</span>
<span class="tok-kw">class</span> <span class="tok-type">HandleSubscriptionActivated</span>
{
    <span class="tok-kw">public function</span> handle(<span class="tok-type">SubscriptionActivated</span> <span class="tok-var">$event</span>): <span class="tok-kw">void</span>
    {
        <span class="tok-var">$this</span>-&gt;orders-&gt;enablePriorityForUser(<span class="tok-var">$event</span>-&gt;userId);
    }
}`,
    },
    '3': {
      filename: 'app/Modules/Order/OrderServiceProvider.php',
      html: `<span class="tok-kw">namespace</span> App\\Modules\\Order;

<span class="tok-kw">use</span> Illuminate\\Support\\ServiceProvider;
<span class="tok-kw">use</span> App\\Modules\\Order\\Contracts\\<span class="tok-type">OrderServiceInterface</span>;
<span class="tok-kw">use</span> App\\Modules\\Order\\Services\\<span class="tok-type">OrderService</span>;

<span class="tok-kw">class</span> <span class="tok-type">OrderServiceProvider</span> <span class="tok-kw">extends</span> ServiceProvider
{
    <span class="tok-kw">public function</span> register(): <span class="tok-kw">void</span>
    {
        <span class="tok-var">$this</span>-&gt;app-&gt;bind(<span class="tok-type">OrderServiceInterface</span>::<span class="tok-kw">class</span>, <span class="tok-type">OrderService</span>::<span class="tok-kw">class</span>);
    }

    <span class="tok-kw">public function</span> boot(): <span class="tok-kw">void</span>
    {
        <span class="tok-var">$this</span>-&gt;loadRoutesFrom(__DIR__ . <span class="tok-str">'/Routes/web.php'</span>);
        <span class="tok-var">$this</span>-&gt;loadRoutesFrom(__DIR__ . <span class="tok-str">'/Routes/api.php'</span>);
        <span class="tok-var">$this</span>-&gt;loadMigrationsFrom(__DIR__ . <span class="tok-str">'/Migrations'</span>);
    }
}`,
    },
  };

  function initRulesSwitcher() {
    const buttons = document.querySelectorAll('[data-rule]');
    const filenameEl = document.getElementById('rule-filename');
    const codeEl = document.getElementById('rule-code');
    if (!buttons.length || !filenameEl || !codeEl) return;

    function selectRule(id, animate = false) {
      const data = RULES_CODE[id];
      if (!data) return;
      buttons.forEach((btn) => {
        btn.setAttribute('aria-selected', String(btn.getAttribute('data-rule') === id));
      });
      filenameEl.textContent = data.filename;
      codeEl.innerHTML = data.html;
      if (animate) {
        codeEl.classList.remove('code-swap');
        void codeEl.offsetWidth;
        codeEl.classList.add('code-swap');
      }
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => selectRule(btn.getAttribute('data-rule'), true));
    });

    selectRule('1', false);
  }

  /* ========================================================================
     3. Home Page: Quick Start Onboarding Switcher (Order Domain)
     ======================================================================== */
  const QUICKSTART_PATHS = {
    new: {
      badge: 'Fresh project',
      title: 'Scaffold a clean modular monolith from day one',
      desc: 'Best right after laravel new. Sets up Shared/ and Auth/, aliases or moves User, and leaves all 29 commands ready (including modulate:cache for production).',
      bullets: [
        'Run modulate:install to publish config/modulate.php and customizable stubs.',
        'Run modulate:init to create Shared/ and Auth/ modules (--dry-run previews first).',
        'Scaffold your first feature with modulate:make Order and cache providers with modulate:cache.',
      ],
      linkText: 'Try the interactive Scaffold Builder →',
      linkHref: 'architecture.html#scaffold-builder',
      filename: 'Terminal (new project)',
      lang: 'bash',
      code: `composer require hussiensulyman/modulate:^2.0
php artisan modulate:install
php artisan modulate:init --dry-run
php artisan modulate:init
php artisan modulate:make Order --add=dtos,actions
php artisan modulate:check --use-ast
php artisan modulate:cache`,
    },
    existing: {
      badge: 'Running app',
      title: 'Adopt Modulate side-by-side without a rewrite',
      desc: 'Best for existing production Laravel apps. Skip modulate:init, keep app/Http/Controllers running, and freeze current debt in a baseline.',
      bullets: [
        'Install config without touching existing routes, Auth models, or controllers.',
        'Move one bounded domain at a time into app/Modules/<Domain>.',
        'Generate modulate-baseline.json so CI blocks only new violations; prune fixed debt with --prune-baseline.',
      ],
      linkText: 'Open the full incremental migration guide →',
      linkHref: 'guides.html#migration',
      filename: 'Terminal (existing app)',
      lang: 'bash',
      code: `composer require hussiensulyman/modulate:^2.0
php artisan modulate:install
php artisan modulate:make Billing
php artisan modulate:check --use-ast --generate-baseline
php artisan modulate:check --prune-baseline
php artisan modulate:graph --format=mermaid`,
    },
    custom: {
      badge: 'Custom layout (v1.3+)',
      title: 'Use a custom path, namespace & contracts folder',
      desc: 'Place modules outside app/ (such as ../app-modules) with custom namespaces (AppModules) and explicit DB table ownership.',
      bullets: [
        'ModuleContext normalizes .., Windows separators, and symlinks across every command.',
        'Add optional table_ownership entries to make DB::table() checks exact.',
        'Run modulate:check --use-ast -v to verify root, namespace, and file counts.',
      ],
      linkText: 'Read custom path & diagnostics guide →',
      linkHref: 'guides.html#custom-paths',
      filename: 'config/modulate.php',
      lang: 'php',
      code: `'path' => '../app-modules',
'namespace' => 'AppModules',
'contracts_folder' => 'Ports',
'table_ownership' => ['orders' => 'Order'],

// Confirm exactly what was scanned:
// php artisan modulate:check --use-ast -v`,
    },
  };

  function initQuickStart() {
    const buttons = document.querySelectorAll('[data-quickstart-tab]');
    const badgeEl = document.getElementById('qs-badge');
    const titleEl = document.getElementById('qs-title');
    const descEl = document.getElementById('qs-desc');
    const bulletsEl = document.getElementById('qs-bullets');
    const linkEl = document.getElementById('qs-link');
    const fileEl = document.getElementById('qs-filename');
    const codeEl = document.getElementById('qs-code');
    if (!buttons.length || !titleEl) return;

    function render(key) {
      const data = QUICKSTART_PATHS[key];
      if (!data) return;
      buttons.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-quickstart-tab') === key)));
      if (badgeEl) badgeEl.textContent = data.badge;
      titleEl.textContent = data.title;
      if (descEl) descEl.textContent = data.desc;
      if (bulletsEl) {
        bulletsEl.innerHTML = data.bullets
          .map((item) => `<li><span class="check-mark" aria-hidden="true">✓</span><span>${escapeHtml(item)}</span></li>`)
          .join('');
      }
      if (linkEl) {
        linkEl.textContent = data.linkText;
        linkEl.setAttribute('href', data.linkHref);
      }
      if (fileEl) fileEl.textContent = data.filename;
      if (codeEl) {
        codeEl.textContent = data.code;
        codeEl.setAttribute('data-lang', data.lang);
        highlight(codeEl, data.lang);
      }
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => render(btn.getAttribute('data-quickstart-tab')));
    });

    render('new');
  }

  /* ========================================================================
     4. Home Page: 4-Scenario Live Check Simulator
     ======================================================================== */
  const SIM_SCENARIOS = {
    clean: {
      barColor: 'var(--emerald-bright)',
      lines: [
        '<span class="tok-com">$ php artisan modulate:check --use-ast</span>',
        '  Scanning app/Modules/Auth ... <span class="tok-ok">OK</span>',
        '  Scanning app/Modules/Order ... <span class="tok-ok">OK</span>',
        '  Scanning app/Modules/Billing ... <span class="tok-ok">OK</span>',
        '  Scanning app/Modules/Notification ... <span class="tok-ok">OK</span>',
        '<span class="tok-ok">  INFO  No violations detected across 4 modules (0.14s).</span>',
      ],
    },
    leak: {
      barColor: 'var(--crimson-bright)',
      lines: [
        '<span class="tok-com">$ php artisan modulate:check --use-ast</span>',
        '  Scanning app/Modules/Auth ... <span class="tok-ok">OK</span>',
        '  Scanning app/Modules/Billing ... <span class="tok-bad">2 violations</span>',
        '<span class="tok-bad">  [direct_model_import] Billing/Services/Pay.php:8</span>',
        '<span class="tok-com">  Hint: Inject OrderServiceInterface instead of Order::find().</span>',
        '<span class="tok-bad">  [cross_module_db_query] Billing/Services/Pay.php:19</span>',
        '<span class="tok-com">  Hint: DB::table(\'orders\') belongs to Order module.</span>',
        '<span class="tok-bad">  ERROR  Found 2 violation(s). Exit code 1.</span>',
      ],
    },
    cycle: {
      barColor: 'var(--amber-bright)',
      lines: [
        '<span class="tok-com">$ php artisan modulate:check --use-ast</span>',
        '  Building module dependency graph (single-pass AST) ... <span class="tok-ok">DONE</span>',
        '<span class="tok-bad">  [circular_dependency] Order/OrderServiceProvider.php:1</span>',
        '<span class="tok-flag">  Cycle: Order -&gt; Billing -&gt; Order</span>',
        '<span class="tok-com">  Hint: Replace one synchronous Contract with a Domain Event (OrderPlaced).</span>',
        '<span class="tok-bad">  ERROR  Found 1 violation(s). Exit code 1.</span>',
      ],
    },
    sarif: {
      barColor: 'var(--cobalt-bright)',
      lines: [
        '<span class="tok-com">$ php artisan modulate:check --format=sarif</span>',
        '{',
        '  <span class="tok-key">"version"</span>: <span class="tok-str">"2.1.0"</span>,',
        '  <span class="tok-key">"runs"</span>: [{',
        '    <span class="tok-key">"tool"</span>: { <span class="tok-key">"driver"</span>: { <span class="tok-key">"name"</span>: <span class="tok-str">"modulate"</span> } },',
        '    <span class="tok-key">"results"</span>: [{',
        '      <span class="tok-key">"ruleId"</span>: <span class="tok-str">"direct_model_import"</span>,',
        '      <span class="tok-key">"partialFingerprints"</span>: { <span class="tok-key">"modulate/v2"</span>: <span class="tok-str">"8c1d...a4e2"</span> }',
        '    }]',
        '  }]',
        '}',
      ],
    },
  };

  function initCheckSimulator() {
    const tabs = document.querySelectorAll('[data-sim-scenario]');
    const btn = document.getElementById('run-sim-check');
    const output = document.getElementById('sim-terminal-output');
    const bar = document.getElementById('sim-progress-fill');
    if (!output || (!tabs.length && !btn)) return;

    let activeKey = 'clean';
    let timers = [];

    function renderScenarioImmediate(key) {
      const scenario = SIM_SCENARIOS[key];
      if (!scenario) return;
      activeKey = key;
      timers.forEach((t) => window.clearTimeout(t));
      timers = [];
      tabs.forEach((t) => t.setAttribute('aria-pressed', String(t.getAttribute('data-sim-scenario') === key)));
      output.innerHTML = scenario.lines.join('\n');
      if (bar) {
        bar.style.transition = 'none';
        bar.style.width = '100%';
        bar.style.backgroundColor = scenario.barColor;
      }
    }

    function playScenario(key) {
      const scenario = SIM_SCENARIOS[key];
      if (!scenario) return;
      activeKey = key;
      timers.forEach((t) => window.clearTimeout(t));
      timers = [];

      tabs.forEach((t) => t.setAttribute('aria-pressed', String(t.getAttribute('data-sim-scenario') === key)));

      if (bar) {
        bar.style.transition = 'none';
        bar.style.width = '0%';
        bar.style.backgroundColor = 'var(--cobalt-bright)';
        void bar.offsetWidth;
        bar.style.transition = 'width 480ms cubic-bezier(0.16, 1, 0.3, 1), background-color 200ms ease';
        bar.style.width = '100%';
      }

      output.innerHTML = '';
      scenario.lines.forEach((line, idx) => {
        const timer = window.setTimeout(() => {
          output.innerHTML += (idx === 0 ? '' : '\n') + line;
          if (idx === scenario.lines.length - 1 && bar) {
            bar.style.backgroundColor = scenario.barColor;
          }
        }, idx * 75);
        timers.push(timer);
      });
    }

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => playScenario(tab.getAttribute('data-sim-scenario')));
    });

    if (btn) {
      btn.addEventListener('click', () => playScenario(activeKey));
    }

    renderScenarioImmediate('clean');
  }

  function initRoadmapFilter() {
    const buttons = document.querySelectorAll('[data-roadmap-filter]');
    const cards = document.querySelectorAll('[data-roadmap-version]');
    if (!buttons.length || !cards.length) return;

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const filter = btn.getAttribute('data-roadmap-filter') || 'all';
        buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        cards.forEach((card) => {
          const ver = card.getAttribute('data-roadmap-version');
          const hide = filter !== 'all' && ver !== filter;
          card.classList.toggle('is-hidden', hide);
          if (!hide) {
            card.classList.remove('code-swap');
            void card.offsetWidth;
            card.classList.add('code-swap');
          }
        });
      });
    });
  }

  /* ========================================================================
     5. Architecture Page: Upgraded `modulate:make` Scaffold Builder
     ======================================================================== */
  function studly(raw) {
    const cleaned = (raw || 'Order').replace(/[^a-zA-Z0-9]+/g, ' ').trim();
    if (!cleaned) return 'Order';
    return cleaned
      .split(/\s+/)
      .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
      .join('');
  }

  function snakePlural(name) {
    const snake = name.replace(/([a-z0-9])([A-Z])/g, '$1_$2').toLowerCase();
    return snake.endsWith('s') ? snake : `${snake}s`;
  }

  function initScaffoldBuilder() {
    const nameInput = document.getElementById('builder-module-name');
    const cmdOutput = document.getElementById('builder-command');
    const treeOutput = document.getElementById('builder-tree');
    const fileCountEl = document.getElementById('builder-file-count');
    const resetBtn = document.getElementById('builder-reset');
    const copyTreeBtn = document.getElementById('builder-copy-tree');
    if (!nameInput || !cmdOutput || !treeOutput) return;

    const state = {
      name: 'Order',
      minimal: false,
      apiOnly: false,
      controllers: 'split',
      testing: 'pest',
      add: new Set(),
      skip: new Set(),
    };

    const presetBtns = document.querySelectorAll('[data-builder-preset]');
    const addBtns = document.querySelectorAll('[data-builder-add]');
    const skipBtns = document.querySelectorAll('[data-builder-skip]');
    const ctrlBtns = document.querySelectorAll('[data-builder-controllers]');
    const testBtns = document.querySelectorAll('[data-builder-testing]');

    function renderBuilder() {
      const mod = studly(state.name);
      const table = snakePlural(mod);

      const parts = [`php artisan modulate:make ${mod}`];
      if (state.minimal) parts.push('--minimal');
      if (state.apiOnly) parts.push('--api-only');
      if (state.add.size > 0) parts.push(`--add=${Array.from(state.add).join(',')}`);
      if (state.skip.size > 0) parts.push(`--skip=${Array.from(state.skip).join(',')}`);
      cmdOutput.textContent = parts.join(' ');

      const effectiveSkip = new Set(state.skip);
      if (state.minimal) {
        effectiveSkip.add('events');
        effectiveSkip.add('listeners');
        effectiveSkip.add('resources');
      }

      const sections = [];
      let filesCount = 0;

      const addGroup = (dir, files, isAdded = false) => {
        sections.push({ dir, files, isAdded });
        filesCount += files.length;
      };

      const contracts = [`${mod}ServiceInterface.php`];
      if (state.add.has('repositories')) {
        contracts.push(`${mod}RepositoryInterface.php  // --add=repositories`);
      }
      addGroup('Contracts/', contracts, state.add.has('repositories'));

      if (state.controllers === 'flat') {
        const files = [];
        if (!state.apiOnly) files.push(`${mod}WebController.php`);
        files.push(`${mod}ApiController.php`);
        addGroup('Controllers/', files);
      } else if (state.controllers === 'http') {
        const files = [];
        if (!state.apiOnly) files.push(`Controllers/Web/${mod}WebController.php`);
        files.push(`Controllers/Api/${mod}ApiController.php`);
        addGroup('Http/', files);
      } else {
        const files = [];
        if (!state.apiOnly) files.push(`Web/${mod}WebController.php`);
        files.push(`Api/${mod}ApiController.php`);
        addGroup('Controllers/', files);
      }

      addGroup('Models/', [`${mod}.php`]);

      if (!effectiveSkip.has('migrations')) {
        addGroup('Migrations/', [`2026_12_27_120000_create_${table}_table.php`]);
      }
      if (!effectiveSkip.has('requests')) {
        addGroup('Requests/', [`${mod}Request.php`]);
      }
      if (!effectiveSkip.has('resources')) {
        addGroup('Resources/', [`${mod}Resource.php`]);
      }
      addGroup('Services/', [`${mod}Service.php`]);

      if (!effectiveSkip.has('events')) {
        addGroup('Events/', [`${mod}Created.php`]);
      }
      if (!effectiveSkip.has('listeners')) {
        addGroup('Listeners/', [`Handle${mod}Created.php`]);
      }

      if (state.minimal) {
        addGroup('Routes/', ['routes.php']);
      } else {
        const routeFiles = [];
        if (!state.apiOnly) routeFiles.push('web.php');
        routeFiles.push('api.php');
        addGroup('Routes/', routeFiles);
      }

      if (state.add.has('repositories')) {
        addGroup('Repositories/', [`${mod}Repository.php  // bound in provider`], true);
      }
      if (state.add.has('actions')) {
        addGroup('Actions/', [`${mod}Action.php`], true);
      }
      if (state.add.has('dtos')) {
        addGroup('DTOs/', [`${mod}Data.php`], true);
      }
      if (state.add.has('enums')) {
        addGroup('Enums/', [`${mod}Status.php`], true);
      }
      if (state.add.has('policies')) {
        addGroup('Policies/', [`${mod}Policy.php`], true);
      }

      if (!effectiveSkip.has('tests')) {
        const suffix = state.testing === 'pest' ? 'Test.php (Pest)' : 'Test.php (PHPUnit)';
        const testFiles = [`Unit/${mod}Service${suffix}`, `Feature/${mod}Feature${suffix}`];
        if (!effectiveSkip.has('e2e')) {
          testFiles.push(`E2E/${mod}E2E${suffix}`);
          if (state.add.has('dusk')) {
            testFiles.push(`E2E/${mod}DuskTest.php  // --add=dusk`);
          }
        }
        addGroup('Tests/', testFiles, state.add.has('dusk') && !effectiveSkip.has('e2e'));
      }

      filesCount += 1; // ServiceProvider

      const lines = [`<div class="tree-line is-dir">app/Modules/${escapeHtml(mod)}/</div>`];
      sections.forEach((sec) => {
        const cls = sec.isAdded ? 'tree-line is-added' : 'tree-line is-dir';
        lines.push(`<div class="${cls}">├── ${escapeHtml(sec.dir)}</div>`);
        sec.files.forEach((f, idx) => {
          const branch = idx === sec.files.length - 1 ? '└──' : '├──';
          const fileCls = sec.isAdded || f.includes('--add=') ? 'tree-line is-added' : 'tree-line';
          lines.push(`<div class="${fileCls}">│   ${branch} ${escapeHtml(f)}</div>`);
        });
      });
      lines.push(`<div class="tree-line">└── ${escapeHtml(mod)}ServiceProvider.php</div>`);

      if (!effectiveSkip.has('tests') && !effectiveSkip.has('e2e')) {
        lines.push('<div class="tree-line is-note"> </div>');
        lines.push('<div class="tree-line is-note"># Created once on first modulate:make:</div>');
        lines.push('<div class="tree-line is-note">tests/E2E/README.md + .gitkeep</div>');
      }

      treeOutput.innerHTML = lines.join('');
      if (fileCountEl) {
        fileCountEl.textContent = `${filesCount} files · ${state.controllers} · ${state.testing}`;
        fileCountEl.classList.remove('count-bump');
        void fileCountEl.offsetWidth;
        fileCountEl.classList.add('count-bump');
      }
    }

    nameInput.addEventListener('input', () => {
      state.name = nameInput.value;
      renderBuilder();
    });

    presetBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const key = btn.getAttribute('data-builder-preset');
        if (key === 'minimal') state.minimal = !state.minimal;
        if (key === 'api-only') state.apiOnly = !state.apiOnly;
        btn.setAttribute('aria-pressed', String(key === 'minimal' ? state.minimal : state.apiOnly));
        renderBuilder();
      });
    });

    ctrlBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        state.controllers = btn.getAttribute('data-builder-controllers') || 'split';
        ctrlBtns.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        renderBuilder();
      });
    });

    testBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        state.testing = btn.getAttribute('data-builder-testing') || 'pest';
        testBtns.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        renderBuilder();
      });
    });

    addBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const val = btn.getAttribute('data-builder-add');
        if (state.add.has(val)) state.add.delete(val);
        else state.add.add(val);
        btn.setAttribute('aria-pressed', String(state.add.has(val)));
        renderBuilder();
      });
    });

    skipBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const val = btn.getAttribute('data-builder-skip');
        if (state.skip.has(val)) state.skip.delete(val);
        else state.skip.add(val);
        btn.setAttribute('aria-pressed', String(state.skip.has(val)));
        renderBuilder();
      });
    });

    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        state.name = 'Order';
        state.minimal = false;
        state.apiOnly = false;
        state.controllers = 'split';
        state.testing = 'pest';
        state.add.clear();
        state.skip.clear();
        nameInput.value = 'Order';
        presetBtns.forEach((b) => b.setAttribute('aria-pressed', 'false'));
        addBtns.forEach((b) => b.setAttribute('aria-pressed', 'false'));
        skipBtns.forEach((b) => b.setAttribute('aria-pressed', 'false'));
        ctrlBtns.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-builder-controllers') === 'split')));
        testBtns.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-builder-testing') === 'pest')));
        renderBuilder();
      });
    }

    if (copyTreeBtn) {
      copyTreeBtn.addEventListener('click', async () => {
        const text = treeOutput.textContent.trim();
        if (!text || typeof window.modulateCopyText !== 'function') return;
        await window.modulateCopyText(text);
        const orig = copyTreeBtn.textContent;
        copyTreeBtn.textContent = '✓ Copied';
        copyTreeBtn.classList.add('copied');
        if (typeof window.modulateToast === 'function') window.modulateToast('Copied directory tree');
        window.setTimeout(() => {
          copyTreeBtn.textContent = orig;
          copyTreeBtn.classList.remove('copied');
        }, 1500);
      });
    }

    renderBuilder();
  }

  /* ========================================================================
     6. Commands Page: Searchable Explorer + Config Search Filter
     ======================================================================== */
  const CATEGORY_LABELS = {
    setup: { label: 'Setup & Cache', cls: 'tag-accent' },
    scaffolding: { label: 'Scaffolding', cls: 'tag-cobalt' },
    management: { label: 'Management', cls: '' },
    integrity: { label: 'Integrity', cls: 'tag-emerald' },
    microservices: { label: 'Extract & Doctor', cls: 'tag-amber' },
  };

  function initCommandsExplorer() {
    const configSearch = document.getElementById('config-search');
    const configRows = document.querySelectorAll('#config-tbody tr');
    const configCount = document.getElementById('config-count');
    const configEmpty = document.getElementById('config-empty');
    if (configSearch && configRows.length) {
      configSearch.addEventListener('input', () => {
        const q = configSearch.value.trim().toLowerCase();
        let visible = 0;
        configRows.forEach((row) => {
          const hit = !q || row.textContent.toLowerCase().includes(q);
          row.classList.toggle('is-hidden', !hit);
          if (hit) visible += 1;
        });
        if (configCount) {
          configCount.textContent = `Showing ${visible} of ${configRows.length} config keys`;
        }
        if (configEmpty) {
          configEmpty.classList.toggle('is-hidden', visible > 0);
        }
      });
    }

    const container = document.getElementById('commands-list');
    const COMMANDS_DATA = Array.isArray(window.MODULATE_COMMANDS) ? window.MODULATE_COMMANDS : [];
    if (!container || !COMMANDS_DATA.length) return;

    const searchInput = document.getElementById('cmd-search');
    const filterButtons = document.querySelectorAll('[data-cmd-filter]');
    const countLabel = document.getElementById('cmd-count');
    const toggleAllBtn = document.getElementById('cmd-toggle-all');

    const params = new URLSearchParams(window.location.search);
    const hashSlug = window.location.hash.replace(/^#/, '');
    let activeCat = params.get('cat') || 'all';
    let query = params.get('q') || '';
    let allExpanded = false;

    if (searchInput && query) {
      searchInput.value = query;
    }
    if (activeCat !== 'all') {
      filterButtons.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-cmd-filter') === activeCat)));
    }

    const slugFor = (name) => `cmd-${name.replace(/[:]/g, '-')}`;

    function syncToggleBtn() {
      if (!toggleAllBtn) return;
      const items = Array.from(container.querySelectorAll('.cmd-item'));
      allExpanded = items.length > 0 && items.every((el) => el.classList.contains('is-open'));
      toggleAllBtn.textContent = allExpanded ? 'Collapse all' : 'Expand all';
    }

    function formatTerminalOutput(raw) {
      return escapeHtml(raw)
        .replace(/\b(INFO|DONE)\b/g, '<span class="tok-ok">$1</span>')
        .replace(/\b(WARN)\b/g, '<span class="tok-flag">$1</span>')
        .replace(/\b(ERROR)\b/g, '<span class="tok-bad">$1</span>');
    }

    function renderFlagsHtml(flags) {
      if (!flags || !flags.length) {
        return '<p class="muted-text text-sm mt-xs">No arguments or flags required.</p>';
      }
      const items = flags.map((f) => {
        if (f.includes(' : ')) {
          const sep = f.indexOf(' : ');
          const flagPart = f.slice(0, sep);
          const descPart = f.slice(sep + 3);
          return `<li><code>${escapeHtml(flagPart)}</code> — ${escapeHtml(descPart)}</li>`;
        }
        return `<li class="muted-text">${escapeHtml(f)}</li>`;
      });
      return `<ul class="flag-list">${items.join('')}</ul>`;
    }

    function renderCommands() {
      const q = query.trim().toLowerCase();
      const filtered = COMMANDS_DATA.filter((cmd) => {
        const catOk = activeCat === 'all' || cmd.category === activeCat;
        const textOk =
          !q ||
          cmd.name.toLowerCase().includes(q) ||
          cmd.summary.toLowerCase().includes(q) ||
          cmd.signature.toLowerCase().includes(q) ||
          cmd.flags.some((f) => f.toLowerCase().includes(q));
        return catOk && textOk;
      });

      if (countLabel) {
        countLabel.textContent = `Showing ${filtered.length} of ${COMMANDS_DATA.length} commands`;
      }

      if (filtered.length === 0) {
        container.innerHTML =
          '<div class="callout mt-md"><strong>No commands match that filter.</strong><span>Try clearing your search query or switching back to All.</span></div>';
        syncToggleBtn();
        return;
      }

      let lastCat = '';
      const showGroupHeadings = activeCat === 'all' && !q;
      const catCounts = {};
      if (showGroupHeadings) {
        filtered.forEach((c) => {
          catCounts[c.category] = (catCounts[c.category] || 0) + 1;
        });
      }

      container.innerHTML = filtered
        .map((cmd, idx) => {
          const meta = CATEGORY_LABELS[cmd.category];
          const slug = slugFor(cmd.name);
          const isTarget = hashSlug && hashSlug === slug;
          const openCls = isTarget || (idx === 0 && !hashSlug) ? ' is-open' : '';
          const targetCls = isTarget ? ' is-target' : '';
          const shareUrl = `${window.location.origin}${window.location.pathname}#${slug}`;
          const heading =
            showGroupHeadings && cmd.category !== lastCat
              ? `<div class="cmd-group-heading"><span>${escapeHtml(meta.label)}</span><span class="cmd-group-count">${catCounts[cmd.category]} command${catCounts[cmd.category] === 1 ? '' : 's'}</span></div>`
              : '';
          lastCat = cmd.category;
          const quickCmd = `php artisan ${cmd.name}`;
          const catBadge = showGroupHeadings ? '' : `<span class="tag ${meta.cls}">${escapeHtml(meta.label)}</span>`;

          return `${heading}
          <article id="${escapeHtml(slug)}" class="cmd-item${openCls}${targetCls}">
            <div class="cmd-row-head">
              <button type="button" class="cmd-summary" aria-expanded="${openCls ? 'true' : 'false'}">
                <span class="cmd-chevron" aria-hidden="true">▸</span>
                <div class="cmd-head-main">
                  <span class="cmd-name">php artisan ${escapeHtml(cmd.name)}</span>
                  ${catBadge}
                  <div class="cmd-desc">${escapeHtml(cmd.summary)}</div>
                </div>
              </button>
              <button type="button" class="cmd-quick-copy" data-quick-copy="${escapeHtml(quickCmd)}" title="Copy ${escapeHtml(quickCmd)}">Copy</button>
            </div>
            <div class="cmd-detail-wrap">
              <div class="cmd-detail-inner">
                <div class="cmd-detail">
                  <div>
                    <div class="install-bar install-bar-full">
                      <code><span class="prompt">$</span>${escapeHtml(cmd.signature)}</code>
                      <button type="button" class="copy-btn" data-copy="${escapeHtml(cmd.signature)}">Copy</button>
                    </div>
                    <div class="flex-between">
                      <strong class="mono-label">ARGUMENTS &amp; OPTIONS</strong>
                      <button type="button" class="cmd-permalink" data-copy="${escapeHtml(shareUrl)}" title="Copy link to ${escapeHtml(cmd.name)}"># Link</button>
                    </div>
                    ${renderFlagsHtml(cmd.flags)}
                  </div>
                  <div class="code-window">
                    <div class="code-bar">
                      <span>Terminal Preview</span>
                      <div class="code-bar-actions">
                        <span>${escapeHtml(cmd.name)}</span>
                        <button type="button" class="copy-btn" data-copy="${escapeHtml(cmd.output)}">Copy</button>
                      </div>
                    </div>
                    <pre><code>${formatTerminalOutput(cmd.output)}</code></pre>
                  </div>
                </div>
              </div>
            </div>
          </article>`;
        })
        .join('');
      syncToggleBtn();
    }

    container.addEventListener('click', async (event) => {
      const quickBtn = event.target.closest('.cmd-quick-copy');
      if (quickBtn) {
        event.stopPropagation();
        const text = quickBtn.getAttribute('data-quick-copy') || '';
        if (text && typeof window.modulateCopyText === 'function') {
          await window.modulateCopyText(text);
          const orig = quickBtn.textContent;
          quickBtn.textContent = '✓ Copied';
          quickBtn.classList.add('copied');
          if (typeof window.modulateToast === 'function') window.modulateToast(`Copied ${text}`);
          window.setTimeout(() => {
            quickBtn.textContent = orig;
            quickBtn.classList.remove('copied');
          }, 1400);
        }
        return;
      }

      const btn = event.target.closest('.cmd-summary');
      if (!btn) return;
      const item = btn.closest('.cmd-item');
      if (!item) return;
      const isOpen = item.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', String(isOpen));
      syncToggleBtn();
    });

    if (toggleAllBtn) {
      toggleAllBtn.addEventListener('click', () => {
        const next = !allExpanded;
        container.querySelectorAll('.cmd-item').forEach((item) => {
          item.classList.toggle('is-open', next);
          const btn = item.querySelector('.cmd-summary');
          if (btn) btn.setAttribute('aria-expanded', String(next));
        });
        syncToggleBtn();
      });
    }

    if (searchInput) {
      searchInput.addEventListener('input', () => {
        query = searchInput.value;
        renderCommands();
      });
    }

    filterButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeCat = btn.getAttribute('data-cmd-filter') || 'all';
        filterButtons.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        renderCommands();
      });
    });

    renderCommands();

    if (hashSlug) {
      const target = document.getElementById(hashSlug);
      if (target) {
        window.setTimeout(() => target.scrollIntoView({ behavior: 'smooth', block: 'center' }), 80);
      }
    }
  }

  /* ========================================================================
     7. Guides Page: Migration Stepper (with Prev/Next), Extraction & Matrix
     ======================================================================== */
  const MIGRATION_STEPS = [
    {
      title: 'Assess & Install Side-by-Side',
      desc: 'Modulate coexists cleanly with standard Laravel folders. Installing it changes zero existing application code.',
      bullets: [
        'Group existing controllers and models by domain (Auth, Billing, Order, Notification).',
        'Separate shared models (like User) from domain-owned models.',
        'Install Modulate and publish config/modulate.php without touching legacy routes.',
      ],
      filename: 'Terminal',
      lang: 'bash',
      code: `composer require hussiensulyman/modulate:^2.0
php artisan modulate:install

# Legacy app/Http/Controllers and routes/ keep working untouched.
# Auto-discovery activates as soon as you create your first module.`,
    },
    {
      title: 'Phase 1: Migrate One Low-Risk Module',
      desc: 'Start with a small, self-contained domain such as Notification, Settings, or Media to validate your team workflow.',
      bullets: [
        'Scaffold the target module with php artisan modulate:make Notification.',
        'Move controller, model, and service files into the module and update namespaces.',
        'Move matching routes out of routes/web.php into app/Modules/Notification/Routes/.',
        'Copy relevant migrations into Migrations/ and run your test suite.',
      ],
      filename: 'Namespace Migration Example',
      lang: 'php',
      code: `// Before
// app/Http/Controllers/NotificationController.php
namespace App\\Http\\Controllers;

// After
// app/Modules/Notification/Controllers/Web/NotificationController.php
namespace App\\Modules\\Notification\\Controllers\\Web;`,
    },
    {
      title: 'Phase 2: Replace Cross-Module Coupling',
      desc: 'Run modulate:check --use-ast to surface direct model/service references, then replace queries with Contracts and side effects with Events.',
      bullets: [
        'Create contracts with php artisan modulate:make-contract Auth UserSubscription.',
        'Bind concrete services to interfaces inside each module ServiceProvider.',
        'Convert side-effect method calls into past-tense domain events (e.g. OrderPlaced).',
        'Pass primitive IDs (int $userId) across module boundaries instead of live Eloquent models.',
      ],
      filename: 'Decoupling with Contracts & Events',
      lang: 'bash',
      code: `# Create contract & event
php artisan modulate:make-contract Auth UserSubscription
php artisan modulate:make-event Auth SubscriptionActivated

# Verify boundaries with AST scanner
php artisan modulate:check --use-ast`,
    },
    {
      title: 'Phase 3: Rollback Safety & CI Enforcement',
      desc: 'Every migrated module stays reversible. Once clean, enforce rules in CI so coupling never regresses.',
      bullets: [
        'Rollback of any single module is moving files back and restoring routes: other modules stay unaffected.',
        'Enable the reusable GitHub Action (.github/actions/modulate-lint) on every pull request.',
        'Freeze legacy debt with --generate-baseline, prune fixed entries with --prune-baseline, and cache providers with modulate:cache.',
        'Run php artisan modulate:health and php artisan modulate:doctor before releases.',
      ],
      filename: '.github/workflows/modulate.yml',
      lang: 'yaml',
      code: `- name: Run Modulate lint
  uses: hussiensulyman/modulate/.github/actions/modulate-lint@v2.0.0
  with:
    working-directory: ./
    fail-on-violations: 'true'`,
    },
  ];

  function initMigrationStepper() {
    const tabs = document.querySelectorAll('[data-migration-step]');
    const titleEl = document.getElementById('step-title');
    const descEl = document.getElementById('step-desc');
    const listEl = document.getElementById('step-bullets');
    const fileEl = document.getElementById('step-filename');
    const codeEl = document.getElementById('step-code');
    const fillEl = document.getElementById('stepper-fill');
    const prevBtn = document.getElementById('step-prev');
    const nextBtn = document.getElementById('step-next');
    const panelEl = document.querySelector('.step-panel');
    if (!tabs.length || !titleEl) return;

    let currentIdx = 0;

    function renderStep(index, animate = false) {
      const step = MIGRATION_STEPS[index];
      if (!step) return;
      currentIdx = index;
      tabs.forEach((t, i) => t.setAttribute('aria-selected', String(i === index)));
      if (fillEl) {
        fillEl.style.width = `${((index + 1) / MIGRATION_STEPS.length) * 100}%`;
      }
      titleEl.textContent = step.title;
      descEl.textContent = step.desc;
      listEl.innerHTML = step.bullets
        .map((b) => `<li><span class="check-mark" aria-hidden="true">✓</span><span>${escapeHtml(b)}</span></li>`)
        .join('');
      fileEl.textContent = step.filename;
      codeEl.textContent = step.code;
      codeEl.setAttribute('data-lang', step.lang);
      highlight(codeEl, step.lang);

      if (prevBtn) prevBtn.disabled = index === 0;
      if (nextBtn) {
        nextBtn.disabled = index === MIGRATION_STEPS.length - 1;
        nextBtn.textContent = index === MIGRATION_STEPS.length - 1 ? 'Done ✓' : 'Next Step →';
      }

      if (animate && panelEl) {
        panelEl.classList.remove('code-swap');
        void panelEl.offsetWidth;
        panelEl.classList.add('code-swap');
      }
    }

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        renderStep(Number(tab.getAttribute('data-migration-step')), true);
      });
    });

    if (prevBtn) {
      prevBtn.addEventListener('click', () => {
        if (currentIdx > 0) renderStep(currentIdx - 1, true);
      });
    }

    if (nextBtn) {
      nextBtn.addEventListener('click', () => {
        if (currentIdx < MIGRATION_STEPS.length - 1) renderStep(currentIdx + 1, true);
      });
    }

    renderStep(0, false);
  }

  function initExtractionToggle() {
    const buttons = document.querySelectorAll('[data-extract-state]');
    const monolithGroup = document.getElementById('extract-monolith-svg');
    const serviceGroup = document.getElementById('extract-service-svg');
    const mobileMono = document.getElementById('extract-mobile-monolith');
    const mobileSvc = document.getElementById('extract-mobile-service');
    const caption = document.getElementById('extract-caption');
    if (!buttons.length || !monolithGroup || !serviceGroup) return;

    function applyState(mode, animate = false) {
      buttons.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-extract-state') === mode)));
      const isMicro = mode === 'microservice';
      monolithGroup.style.display = isMicro ? 'none' : 'inline';
      serviceGroup.style.display = isMicro ? 'inline' : 'none';
      if (mobileMono) mobileMono.classList.toggle('is-hidden', isMicro);
      if (mobileSvc) mobileSvc.classList.toggle('is-hidden', !isMicro);
      const activeGroup = isMicro ? serviceGroup : monolithGroup;
      if (animate) {
        activeGroup.classList.remove('topology-enter');
        void activeGroup.offsetWidth;
        activeGroup.classList.add('topology-enter');
      }
      if (caption) {
        caption.textContent = isMicro
          ? 'Extracted Service: Billing still calls OrderServiceInterface, now bound to OrderServiceHttpClient over HTTP. Domain events flow over Kafka/RabbitMQ/SQS, and order-service owns its dedicated database.'
          : 'In-Process Modular Monolith: Billing resolves OrderServiceInterface directly from the Laravel container. Domain events dispatch in-process, and Order owns its Migrations/ folder inside the single deployable app.';
      }
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => applyState(btn.getAttribute('data-extract-state'), true));
    });

    applyState('monolith', false);
  }

  const COMPAT_PACKAGES = [
    { pkg: 'laravel/telescope', status: 'compatible', doctor: true, notes: 'Works out of the box with no changes.', action: 'None' },
    { pkg: 'laravel/horizon', status: 'compatible', doctor: true, notes: 'Fully compatible with module jobs and listeners.', action: 'None' },
    { pkg: 'barryvdh/laravel-debugbar', status: 'compatible', doctor: true, notes: 'No configuration changes required.', action: 'None' },
    { pkg: 'spatie/laravel-activitylog', status: 'compatible', doctor: true, notes: 'Works cleanly across modular models.', action: 'None' },
    { pkg: 'spatie/laravel-backup', status: 'compatible', doctor: true, notes: 'Database and storage backups unaffected.', action: 'None' },
    { pkg: 'inertiajs/inertia-laravel', status: 'compatible', doctor: true, notes: 'Inertia::render() works from module controllers without changes.', action: 'None' },
    { pkg: 'laravel/nova', status: 'special', doctor: true, notes: 'Operates independently; keep Nova resources in app/Nova/.', action: 'Keep app/Nova/ parallel' },
    { pkg: 'livewire/livewire', status: 'special', doctor: true, notes: 'Components can live inside app/Modules/{Module}/Livewire/.', action: 'Configure namespace or #[Component]' },
    { pkg: 'laravel/sanctum', status: 'needs-setup', doctor: true, notes: 'References App\\Models\\User under --strict isolation.', action: 'Add HasApiTokens to Auth\\Models\\User' },
    { pkg: 'spatie/laravel-permission', status: 'needs-setup', doctor: true, notes: 'Role traits must live on the relocated User model.', action: 'Add HasRoles trait to Auth\\Models\\User' },
    { pkg: 'tymon/jwt-auth', status: 'needs-setup', doctor: true, notes: 'JWTSubject must be implemented on Auth User model.', action: 'Implement JWTSubject on Auth\\Models\\User' },
    { pkg: 'laravel/passport', status: 'needs-setup', doctor: true, notes: 'Same User model requirements as Sanctum.', action: 'Add HasApiTokens + update config/auth.php' },
    { pkg: 'laravel/breeze', status: 'needs-setup', doctor: true, notes: 'Generates auth controllers and routes into default Laravel folders.', action: 'Move generated files into Auth module' },
    { pkg: 'laravel/jetstream', status: 'needs-setup', doctor: true, notes: 'Generates controllers, actions, views, and tests into default paths.', action: 'Relocate generated files by module' },
    { pkg: 'filament/filament', status: 'needs-setup', doctor: true, notes: 'Generates admin resources in app/Filament/ by default.', action: 'Keep parallel or map to Modules/Admin/' },
  ];

  function initCompatMatrix() {
    const tbody = document.getElementById('compat-tbody');
    const search = document.getElementById('compat-search');
    const countEl = document.getElementById('compat-count');
    const buttons = document.querySelectorAll('[data-compat-filter]');
    if (!tbody) return;

    let statusFilter = 'all';
    let query = '';

    function badgeFor(status) {
      if (status === 'compatible') return '<span class="tag tag-emerald">Compatible</span>';
      if (status === 'needs-setup') return '<span class="tag tag-amber">Needs Setup</span>';
      return '<span class="tag tag-cobalt">Special Case</span>';
    }

    function render() {
      const q = query.trim().toLowerCase();
      const rows = COMPAT_PACKAGES.filter((item) => {
        const statusOk = statusFilter === 'all' || item.status === statusFilter;
        const textOk =
          !q ||
          item.pkg.toLowerCase().includes(q) ||
          item.notes.toLowerCase().includes(q) ||
          item.action.toLowerCase().includes(q);
        return statusOk && textOk;
      });

      if (countEl) {
        countEl.textContent = `Showing ${rows.length} of ${COMPAT_PACKAGES.length} packages`;
      }

      if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="muted-text">No packages match that filter. Try clearing the search or switching back to All.</td></tr>';
        return;
      }

      tbody.innerHTML = rows
        .map(
          (item) => `
          <tr>
            <td><code>${escapeHtml(item.pkg)}</code></td>
            <td>${badgeFor(item.status)}</td>
            <td>${item.doctor ? '<span class="tag tag-emerald">Indexed</span>' : '<span class="tag">Docs only</span>'}</td>
            <td>${escapeHtml(item.notes)}</td>
            <td>${escapeHtml(item.action)}</td>
          </tr>`
        )
        .join('');
    }

    if (search) {
      search.addEventListener('input', () => {
        query = search.value;
        render();
      });
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        statusFilter = btn.getAttribute('data-compat-filter') || 'all';
        buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        render();
      });
    });

    render();
  }

  /* ========================================================================
     8. Audit Report Page: Severity Bar + Compact Filter Controls
     ======================================================================== */
  function resolveAuditMeta(item) {
    if (item.id.startsWith('V-')) {
      return { version: 'v2.0.0', audited: '2026-12-27', fixed: '2026-12-27' };
    }
    if (item.id.startsWith('H-')) {
      return { version: 'v1.4.x', audited: '2026-12-27', fixed: '2026-12-27' };
    }
    if (item.id.startsWith('F-')) {
      return { version: 'v1.3.0', audited: '2026-08-05', fixed: '2026-12-25' };
    }
    if (item.id.startsWith('R-')) {
      return { version: 'v1.2.0', audited: '2026-11-30', fixed: '2026-12-07' };
    }
    return { version: 'v1.1.0', audited: '2026-11-29', fixed: '2026-11-30' };
  }

  function initAuditReport() {
    const listEl = document.getElementById('audit-list');
    const AUDIT_BUNDLE = window.MODULATE_AUDIT;
    if (!listEl || !AUDIT_BUNDLE) return;

    const AUDIT_FINDINGS = AUDIT_BUNDLE.findings || [];
    const AUDIT_GROUPS = AUDIT_BUNDLE.groups || [];

    const searchEl = document.getElementById('audit-search');
    const verSelect = document.getElementById('audit-ver-select');
    const sevSelect = document.getElementById('audit-sev-select');
    const verBtns = document.querySelectorAll('[data-audit-ver]');
    const sevBtns = document.querySelectorAll('[data-audit-sev]');
    const countEl = document.getElementById('audit-count');
    const toggleAllBtn = document.getElementById('audit-toggle-all');
    const barTrack = document.getElementById('audit-bar-track');
    const barLegend = document.getElementById('audit-bar-legend');

    const params = new URLSearchParams(window.location.search);
    let activeVer = params.get('ver') || 'all';
    let activeSev = params.get('sev') || 'all';
    let query = params.get('q') || '';
    let allExpanded = false;

    if (searchEl && query) searchEl.value = query;
    if (verSelect) verSelect.value = activeVer;
    if (sevSelect) sevSelect.value = activeSev;
    if (activeVer !== 'all') {
      verBtns.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-audit-ver') === activeVer)));
    }
    if (activeSev !== 'all') {
      sevBtns.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-audit-sev') === activeSev)));
    }

    function syncToggleBtn() {
      if (!toggleAllBtn) return;
      const items = Array.from(listEl.querySelectorAll('.audit-item'));
      allExpanded = items.length > 0 && items.every((el) => el.classList.contains('is-open'));
      toggleAllBtn.textContent = allExpanded ? 'Collapse all' : 'Expand all';
    }

    const sevTag = (sev) => {
      if (sev === 'critical') return '<span class="tag tag-critical">Critical</span>';
      if (sev === 'high') return '<span class="tag tag-high">High</span>';
      if (sev === 'medium') return '<span class="tag tag-medium">Medium</span>';
      return '<span class="tag">Low</span>';
    };

    const enriched = AUDIT_FINDINGS.map((item) => ({
      ...item,
      ...resolveAuditMeta(item),
    }));

    function updateSeverityBar(baseRows) {
      if (!barTrack || !barLegend) return;
      const total = baseRows.length || 1;
      const counts = { critical: 0, high: 0, medium: 0, low: 0 };
      baseRows.forEach((r) => {
        if (r.severity in counts) counts[r.severity] += 1;
      });
      barTrack.innerHTML = ['critical', 'high', 'medium', 'low']
        .filter((k) => counts[k] > 0)
        .map((k) => {
          const dimmed = activeSev !== 'all' && activeSev !== k ? ' is-dimmed' : '';
          return `<button type="button" class="audit-bar-seg seg-${k}${dimmed}" data-audit-sev="${k}" style="width:${((counts[k] / total) * 100).toFixed(1)}%" aria-label="Filter ${k} findings (${counts[k]})" title="${k}: ${counts[k]}"></button>`;
        })
        .join('');
      const meta = [
        { k: 'critical', label: 'Critical', cls: 'seg-critical' },
        { k: 'high', label: 'High', cls: 'seg-high' },
        { k: 'medium', label: 'Medium', cls: 'seg-medium' },
        { k: 'low', label: 'Low', cls: 'seg-low' },
      ];
      barLegend.innerHTML = [
        `<button type="button" class="audit-sev-btn" data-audit-sev="all" aria-pressed="${String(activeSev === 'all')}">All <strong>${baseRows.length}</strong></button>`,
        ...meta.map(
          (m) =>
            `<button type="button" class="audit-sev-btn" data-audit-sev="${m.k}" aria-pressed="${String(activeSev === m.k)}"><span class="audit-sev-dot ${m.cls}" aria-hidden="true"></span>${m.label} <strong>${counts[m.k]}</strong></button>`
        ),
      ].join('');
    }

    function render() {
      const q = query.trim().toLowerCase();
      const baseFiltered = enriched.filter((item) => {
        const verOk = activeVer === 'all' || item.version === activeVer;
        const qOk =
          !q ||
          item.id.toLowerCase().includes(q) ||
          item.version.toLowerCase().includes(q) ||
          item.audited.includes(q) ||
          item.fixed.includes(q) ||
          item.title.toLowerCase().includes(q) ||
          item.file.toLowerCase().includes(q) ||
          item.expected.toLowerCase().includes(q) ||
          item.actual.toLowerCase().includes(q) ||
          item.fix.toLowerCase().includes(q);
        return verOk && qOk;
      });
      const filtered = baseFiltered.filter((item) => activeSev === 'all' || item.severity === activeSev);

      const activeGroups = AUDIT_GROUPS.filter((group) =>
        filtered.some((item) => item.version === group.version)
      );

      if (countEl) {
        countEl.textContent = `Showing ${filtered.length} of ${enriched.length} items across ${activeGroups.length} release${activeGroups.length === 1 ? '' : 's'}`;
      }

      updateSeverityBar(baseFiltered);

      if (!filtered.length) {
        listEl.innerHTML =
          '<div class="callout mt-md"><strong>No matching findings.</strong><span>Try clearing the search input or switching version/severity filters.</span></div>';
        syncToggleBtn();
        return;
      }

      let renderedFirstItem = false;
      listEl.innerHTML = activeGroups
        .map((group) => {
          const groupItems = filtered.filter((item) => item.version === group.version);
          const rowsHtml = groupItems
            .map((item) => {
              const shouldOpen = !renderedFirstItem && !q && activeVer === 'all' && activeSev === 'all';
              renderedFirstItem = true;
              const openCls = shouldOpen ? ' is-open' : '';
              return `
          <article class="audit-item${openCls}">
            <button type="button" class="audit-summary-btn" aria-expanded="${openCls ? 'true' : 'false'}">
              <span class="audit-id">${escapeHtml(item.id)}</span>
              <span>${sevTag(item.severity)}</span>
              <span class="audit-title">${escapeHtml(item.title)}</span>
              <span class="audit-file"><span class="audit-date-chip">${escapeHtml(item.version)} · ${escapeHtml(item.fixed)}</span></span>
              <span class="audit-chevron" aria-hidden="true">▾</span>
            </button>
            <div class="audit-detail-wrap">
              <div class="audit-detail-inner">
                <div class="audit-detail">
                  <div>
                    <h4>Expected Behavior</h4>
                    <p>${escapeHtml(item.expected)}</p>
                  </div>
                  <div>
                    <h4>Previous Behavior</h4>
                    <p>${escapeHtml(item.actual)}</p>
                    <p class="audit-meta-line">File: ${escapeHtml(item.file)}</p>
                  </div>
                  <div>
                    <h4>Resolution Applied</h4>
                    <p>${escapeHtml(item.fix)}</p>
                    <p class="audit-meta-line">Audited ${escapeHtml(item.audited)} · Fixed ${escapeHtml(item.fixed)}</p>
                  </div>
                </div>
              </div>
            </div>
          </article>`;
            })
            .join('');

          return `
          <section class="audit-group" aria-label="${escapeHtml(group.version)} ${escapeHtml(group.title)}">
            <div class="audit-group-head">
              <div>
                <div class="audit-group-title-row">
                  <span class="tag ${group.badgeCls}">${escapeHtml(group.version)}</span>
                  <h2 class="audit-group-title">${escapeHtml(group.title)}</h2>
                </div>
                <p class="audit-group-sub">${escapeHtml(group.subtitle)}</p>
              </div>
              <div class="audit-group-meta">
                <span class="audit-date-chip">Audited ${escapeHtml(group.audited)}</span>
                <span class="audit-date-chip">Resolved ${escapeHtml(group.fixed)}</span>
                <span class="audit-date-chip">${groupItems.length} item${groupItems.length === 1 ? '' : 's'}</span>
              </div>
            </div>
            <div class="audit-group-ledger">
              ${rowsHtml}
            </div>
          </section>`;
        })
        .join('');
      syncToggleBtn();
    }

    listEl.addEventListener('click', (event) => {
      const btn = event.target.closest('.audit-summary-btn');
      if (!btn) return;
      const item = btn.closest('.audit-item');
      if (!item) return;
      const isOpen = item.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', String(isOpen));
      syncToggleBtn();
    });

    if (toggleAllBtn) {
      toggleAllBtn.addEventListener('click', () => {
        const next = !allExpanded;
        listEl.querySelectorAll('.audit-item').forEach((item) => {
          item.classList.toggle('is-open', next);
          const btn = item.querySelector('.audit-summary-btn');
          if (btn) btn.setAttribute('aria-expanded', String(next));
        });
        syncToggleBtn();
      });
    }

    if (searchEl) {
      searchEl.addEventListener('input', () => {
        query = searchEl.value;
        render();
      });
    }

    if (verSelect) {
      verSelect.addEventListener('change', () => {
        activeVer = verSelect.value;
        render();
      });
    }

    if (sevSelect) {
      sevSelect.addEventListener('change', () => {
        activeSev = sevSelect.value;
        render();
      });
    }

    verBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeVer = btn.getAttribute('data-audit-ver') || 'all';
        verBtns.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        if (verSelect) verSelect.value = activeVer;
        render();
      });
    });

    const handleSevClick = (event) => {
      const target = event.target.closest('[data-audit-sev]');
      if (!target) return;
      const next = target.getAttribute('data-audit-sev') || 'all';
      activeSev = activeSev === next && next !== 'all' ? 'all' : next;
      if (sevSelect) sevSelect.value = activeSev;
      render();
    };
    if (barTrack) barTrack.addEventListener('click', handleSevClick);
    if (barLegend) barLegend.addEventListener('click', handleSevClick);

    sevBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeSev = btn.getAttribute('data-audit-sev') || 'all';
        sevBtns.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        if (sevSelect) sevSelect.value = activeSev;
        render();
      });
    });

    render();
  }

  /* ========================================================================
     9. Contributing Page: Interactive PR Pre-Flight Checklist
     ======================================================================== */
  function initPrChecklist() {
    const checkboxes = document.querySelectorAll('[data-pr-check]');
    const boxEl = document.querySelector('.pr-checklist-box');
    const progressText = document.getElementById('pr-check-progress');
    const progressFill = document.getElementById('pr-progress-fill');
    const resetBtn = document.getElementById('pr-check-reset');
    if (!checkboxes.length) return;

    function updateProgress() {
      const total = checkboxes.length;
      let checked = 0;
      checkboxes.forEach((box) => {
        const label = box.closest('.pr-check-label');
        if (box.checked) checked += 1;
        if (label) label.classList.toggle('is-checked', box.checked);
      });
      const isComplete = checked === total;
      if (boxEl) boxEl.classList.toggle('is-complete', isComplete);
      if (progressText) {
        progressText.textContent = isComplete ? `${checked} / ${total} ready to open PR` : `${checked} / ${total} ready`;
      }
      if (progressFill) {
        progressFill.style.width = `${Math.round((checked / total) * 100)}%`;
      }
      if (resetBtn) {
        resetBtn.disabled = checked === 0;
      }
    }

    checkboxes.forEach((box) => box.addEventListener('change', updateProgress));
    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        checkboxes.forEach((box) => {
          box.checked = false;
        });
        updateProgress();
      });
    }
    updateProgress();
  }

  /* ========================================================================
     10. Releases Page: Upgrade Guide + Live Searchable Changelog
     ======================================================================== */
  function initUpgradeGuide() {
    const bundle = window.MODULATE_RELEASES;
    if (!bundle || !bundle.upgradePaths) return;

    const UPGRADE_PATHS = bundle.upgradePaths;
    const buttons = document.querySelectorAll('[data-upgrade-path]');
    const badgeEl = document.getElementById('upgrade-badge');
    const titleEl = document.getElementById('upgrade-title');
    const descEl = document.getElementById('upgrade-desc');
    const bulletsEl = document.getElementById('upgrade-bullets');
    const fileEl = document.getElementById('upgrade-filename');
    const codeEl = document.getElementById('upgrade-code');
    if (!buttons.length || !titleEl) return;

    const defaultKey = Object.keys(UPGRADE_PATHS)[0];

    function render(key) {
      const data = UPGRADE_PATHS[key];
      if (!data) return;
      buttons.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-upgrade-path') === key)));
      if (badgeEl) badgeEl.textContent = data.badge;
      titleEl.textContent = data.title;
      if (descEl) descEl.textContent = data.desc;
      if (bulletsEl) {
        bulletsEl.innerHTML = data.bullets
          .map((item) => `<li><span class="check-mark" aria-hidden="true">✓</span><span>${escapeHtml(item)}</span></li>`)
          .join('');
      }
      if (fileEl) fileEl.textContent = data.filename;
      if (codeEl) {
        codeEl.textContent = data.code;
        codeEl.setAttribute('data-lang', 'bash');
        highlight(codeEl, 'bash');
      }
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => render(btn.getAttribute('data-upgrade-path')));
    });

    if (defaultKey) render(defaultKey);
  }

  function initReleasesExplorer() {
    const container = document.getElementById('release-list');
    const bundle = window.MODULATE_RELEASES;
    if (!container || !bundle || !Array.isArray(bundle.releases)) return;

    const RELEASES_DATA = bundle.releases;
    const buttons = document.querySelectorAll('[data-changelog-filter]');
    const searchInput = document.getElementById('changelog-search');
    const countEl = document.getElementById('release-count');

    let activeType = 'all';
    let query = '';

    const typeTag = (type) => {
      if (type === 'feat') return '<span class="tag tag-cobalt">feat</span>';
      if (type === 'perf') return '<span class="tag tag-cobalt">perf</span>';
      if (type === 'breaking') return '<span class="tag tag-crimson">breaking</span>';
      if (type === 'fix') return '<span class="tag tag-emerald">fix</span>';
      if (type === 'security') return '<span class="tag tag-crimson">security</span>';
      if (type === 'quality') return '<span class="tag tag-amber">quality</span>';
      if (type === 'chore') return '<span class="tag tag-amber">chore</span>';
      return '<span class="tag tag-amber">docs</span>';
    };

    const matchesFilter = (entry) => {
      if (activeType === 'all') return true;
      if (activeType === 'feat') return ['feat', 'perf', 'breaking'].includes(entry.type);
      if (activeType === 'fix') return ['fix', 'security'].includes(entry.type);
      if (activeType === 'docs') return ['docs', 'quality', 'chore'].includes(entry.type);
      return entry.type === activeType;
    };

    function render() {
      const q = query.trim().toLowerCase();
      let relCount = 0;
      let entryCount = 0;
      const html = RELEASES_DATA.map((rel) => {
        const versionHit = !q || rel.version.toLowerCase().includes(q) || rel.date.includes(q);
        const visibleEntries = rel.entries.filter(
          (entry) => matchesFilter(entry) && (versionHit || entry.text.toLowerCase().includes(q) || entry.type.toLowerCase().includes(q))
        );
        if (!visibleEntries.length) return '';
        relCount += 1;
        entryCount += visibleEntries.length;
        return `
        <article class="release-row">
          <div class="release-meta">
            <span class="release-ver">${escapeHtml(rel.version)}</span>
            <span class="release-date">${escapeHtml(rel.date)}</span>
            <span><span class="tag ${rel.badge.cls}">${escapeHtml(rel.badge.label)}</span></span>
          </div>
          <ul class="release-entries">
            ${visibleEntries
              .map((entry) => `<li class="release-entry"><span>${typeTag(entry.type)}</span><span>${escapeHtml(entry.text)}</span></li>`)
              .join('')}
          </ul>
        </article>`;
      }).join('');

      if (countEl) {
        countEl.textContent = `Showing ${relCount} release${relCount === 1 ? '' : 's'} · ${entryCount} entr${entryCount === 1 ? 'y' : 'ies'}`;
      }

      container.innerHTML =
        html ||
        '<div class="callout mt-md"><strong>No matching changelog entries.</strong><span>Try clearing your search or switching back to All Changes.</span></div>';
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeType = btn.getAttribute('data-changelog-filter') || 'all';
        buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        render();
      });
    });

    if (searchInput) {
      searchInput.addEventListener('input', () => {
        query = searchInput.value;
        render();
      });
    }

    render();
  }

  /* ========================================================================
     5b. Architecture Page: Ports & Adapters Flow Filter + Violation Table Filter
     ======================================================================== */
  function initPortsAdaptersExplorer() {
    const buttons = document.querySelectorAll('[data-pa-flow]');
    const groups = document.querySelectorAll('.pa-flow-group[data-pa-group]');
    const caption = document.getElementById('pa-caption');
    if (!buttons.length || !groups.length) return;

    const CAPTIONS = {
      all: 'Order queries Auth synchronously via UserServiceInterface (returning a readonly UserDTO) and reacts asynchronously when Auth dispatches SubscriptionActivated.',
      query: '1. Sync Query: OrderService injects UserServiceInterface (Port) resolved to UserService (Adapter). Only a readonly UserDTO crosses the boundary — never the Eloquent User model.',
      event: '2. Domain Event: Auth dispatches SubscriptionActivated without knowing any subscriber exists. Order listens via HandleSubscriptionActivated and reacts independently.',
    };

    function applyFlow(flow) {
      buttons.forEach((btn) => {
        btn.setAttribute('aria-pressed', String(btn.getAttribute('data-pa-flow') === flow));
      });
      groups.forEach((group) => {
        const key = group.getAttribute('data-pa-group');
        group.classList.toggle('is-dimmed', flow !== 'all' && key !== flow);
      });
      if (caption && CAPTIONS[flow]) {
        caption.textContent = CAPTIONS[flow];
      }
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => applyFlow(btn.getAttribute('data-pa-flow') || 'all'));
    });

    applyFlow('all');
  }

  function initViolationTableFilter() {
    const buttons = document.querySelectorAll('[data-rule-cat]');
    const rows = document.querySelectorAll('#violation-tbody tr[data-rule-row]');
    if (!buttons.length || !rows.length) return;

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const cat = btn.getAttribute('data-rule-cat') || 'all';
        buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        rows.forEach((row) => {
          const match = cat === 'all' || row.getAttribute('data-rule-row') === cat;
          row.classList.toggle('is-hidden', !match);
        });
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initBoundaryExplorer();
    initPortsAdaptersExplorer();
    initRulesSwitcher();
    initQuickStart();
    initCheckSimulator();
    initRoadmapFilter();
    initScaffoldBuilder();
    initViolationTableFilter();
    initCommandsExplorer();
    initMigrationStepper();
    initExtractionToggle();
    initCompatMatrix();
    initAuditReport();
    initPrChecklist();
    initUpgradeGuide();
    initReleasesExplorer();
  });
})();
