/* Modulate Documentation Site — Interactive Diagrams, Builders & Explorers */
(() => {
  'use strict';

  /* ========================================================================
     1. Home Page: Interactive Modular Boundary Explorer
     ======================================================================== */
  const MODULE_INFO = {
    auth: {
      name: 'Auth Module',
      path: 'app/Modules/Auth/',
      role: 'Owns the User model, authentication flows, and subscription state.',
      exposes: 'UserServiceInterface, SubscriptionActivated event',
      depends: 'Shared primitives only',
    },
    course: {
      name: 'Course Module',
      path: 'app/Modules/Course/',
      role: 'Owns courses, lessons, enrollments, and course migrations.',
      exposes: 'CourseServiceInterface, CoursePublished event',
      depends: 'Auth (UserServiceInterface) and listens to SubscriptionActivated',
    },
    billing: {
      name: 'Billing Module',
      path: 'app/Modules/Billing/',
      role: 'Owns invoices, checkout, and payment status transitions.',
      exposes: 'PaymentCompleted event',
      depends: 'Auth (UserServiceInterface) and Course (CourseServiceInterface)',
    },
    notification: {
      name: 'Notification Module',
      path: 'app/Modules/Notification/',
      role: 'Reacts to domain events to send emails, webhooks, and alerts.',
      exposes: 'Listeners only (zero incoming sync dependencies)',
      depends: 'Listens to PaymentCompleted and CoursePublished events',
    },
    shared: {
      name: 'Shared Module',
      path: 'app/Modules/Shared/',
      role: 'Infrastructure primitives only: base DTOs, exceptions, enums, traits. Zero business logic.',
      exposes: 'BaseDTO, AppException, global Enums',
      depends: 'None (leaf foundation)',
    },
  };

  function initBoundaryExplorer() {
    const svg = document.getElementById('boundary-svg');
    if (!svg) return;

    const nodes = svg.querySelectorAll('.mod-node');
    const edges = svg.querySelectorAll('.edge-path');
    const violationLayer = svg.querySelector('#violation-layer');
    const validFlowsLayer = svg.querySelector('#valid-flows-layer');
    const extractBadges = svg.querySelectorAll('.extract-badge');
    const inspectorTitle = document.getElementById('inspector-title');
    const inspectorText = document.getElementById('inspector-text');
    const inspectorBody = document.getElementById('inspector-body');
    const modeButtons = document.querySelectorAll('[data-diagram-mode]');
    const pulsePaths = svg.querySelectorAll('.edge-flow-pulse, .packet-dot');

    let activeMode = 'valid';
    let selectedModule = null;

    function triggerSwap(el, cls = 'is-updating') {
      if (!el) return;
      el.classList.remove(cls);
      void el.offsetWidth;
      el.classList.add(cls);
    }

    function updateInspector() {
      if (!inspectorTitle || !inspectorText) return;
      triggerSwap(inspectorBody);

      if (activeMode === 'violation') {
        inspectorTitle.textContent = 'Violation detected by modulate:check';
        inspectorText.textContent =
          'Billing directly imports Course\\Models\\Course and calls Auth::user() outside Auth. Both bypass Contracts and fail CI linting.';
        return;
      }

      if (activeMode === 'extract') {
        inspectorTitle.textContent = 'Microservice extraction readiness';
        inspectorText.textContent =
          'Because Course only communicates via CourseServiceInterface and domain events, moving Course into its own Laravel service requires swapping one container binding to an HTTP client.';
        return;
      }

      if (selectedModule && MODULE_INFO[selectedModule]) {
        const info = MODULE_INFO[selectedModule];
        inspectorTitle.textContent = `${info.name} (${info.path})`;
        inspectorText.textContent = `${info.role} Exposes: ${info.exposes}. Depends on: ${info.depends}.`;
        return;
      }

      inspectorTitle.textContent = 'Click any module to inspect its boundary';
      inspectorText.textContent =
        'Solid cobalt arrows represent synchronous Contracts (queries). Dashed emerald arrows represent asynchronous Domain Events (side effects).';
    }

    function renderDiagramState() {
      if (validFlowsLayer) {
        validFlowsLayer.style.opacity = activeMode === 'violation' ? '0.16' : '1';
        validFlowsLayer.style.transition = 'opacity 220ms cubic-bezier(0.25, 1, 0.5, 1)';
      }

      if (violationLayer) {
        violationLayer.style.display = activeMode === 'violation' ? 'inline' : 'none';
        if (activeMode === 'violation') {
          triggerSwap(violationLayer, 'topology-enter');
        }
      }

      extractBadges.forEach((el) => {
        el.style.display = activeMode === 'extract' ? 'inline' : 'none';
        if (activeMode === 'extract') {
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

      updateInspector();
    }

    nodes.forEach((node) => {
      const activate = () => {
        const id = node.getAttribute('data-module');
        selectedModule = selectedModule === id ? null : id;
        if (activeMode !== 'valid') {
          activeMode = 'valid';
          modeButtons.forEach((btn) => {
            btn.setAttribute('aria-pressed', String(btn.getAttribute('data-diagram-mode') === 'valid'));
          });
        }
        renderDiagramState();
      };

      node.addEventListener('click', activate);
      node.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          activate();
        }
      });
    });

    modeButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeMode = btn.getAttribute('data-diagram-mode') || 'valid';
        selectedModule = null;
        modeButtons.forEach((b) => {
          b.setAttribute('aria-pressed', String(b === btn));
        });
        renderDiagramState();
      });
    });

    renderDiagramState();
  }

  /* ========================================================================
     2. Home Page: The Three Rules Interactive Code Switcher
     ======================================================================== */
  const RULES_CODE = {
    '1': {
      filename: 'app/Modules/Billing/Services/CheckoutService.php',
      code: `<span class="tok-com">// Violation: direct cross-module Model import</span>
<span class="tok-bad">use App\\Modules\\Course\\Models\\Course;</span>

<span class="tok-bad">$course = Course::findOrFail($courseId);</span>

<span class="tok-com">// Modulate rule: depend on the published Contract instead</span>
<span class="tok-ok">use App\\Modules\\Course\\Contracts\\CourseServiceInterface;</span>

<span class="tok-kw">public function</span> __construct(
    <span class="tok-kw">private</span> <span class="tok-type">CourseServiceInterface</span> $courses,
) {}

<span class="tok-ok">$course = $this-&gt;courses-&gt;find($courseId);</span> <span class="tok-com">// returns readonly CourseDTO</span>`,
    },
    '2': {
      filename: 'app/Modules/Auth/Services/SubscriptionService.php',
      code: `<span class="tok-com">// Need data synchronously? Call a Contract.</span>
<span class="tok-ok">$user = $this-&gt;users-&gt;find($userId);</span>

<span class="tok-com">// Something happened? Fire a past-tense Domain Event.</span>
<span class="tok-ok">event(<span class="tok-kw">new</span> <span class="tok-type">SubscriptionActivated</span>($user-&gt;id, $planId));</span>

<span class="tok-com">// Course &amp; Notification modules react via Listeners</span>
<span class="tok-com">// without Auth ever knowing they exist.</span>
<span class="tok-kw">class</span> <span class="tok-type">HandleSubscriptionActivated</span>
{
    <span class="tok-kw">public function</span> handle(<span class="tok-type">SubscriptionActivated</span> $event): <span class="tok-kw">void</span>
    {
        $this-&gt;courses-&gt;unlockAllForUser($event-&gt;userId);
    }
}`,
    },
    '3': {
      filename: 'app/Modules/Course/CourseServiceProvider.php',
      code: `<span class="tok-kw">namespace</span> App\\Modules\\Course;

<span class="tok-kw">use</span> Illuminate\\Support\\ServiceProvider;
<span class="tok-kw">use</span> App\\Modules\\Course\\Contracts\\<span class="tok-type">CourseServiceInterface</span>;
<span class="tok-kw">use</span> App\\Modules\\Course\\Services\\<span class="tok-type">CourseService</span>;

<span class="tok-kw">class</span> <span class="tok-type">CourseServiceProvider</span> <span class="tok-kw">extends</span> ServiceProvider
{
    <span class="tok-kw">public function</span> register(): <span class="tok-kw">void</span>
    {
        $this-&gt;app-&gt;bind(<span class="tok-type">CourseServiceInterface</span>::<span class="tok-kw">class</span>, <span class="tok-type">CourseService</span>::<span class="tok-kw">class</span>);
    }

    <span class="tok-kw">public function</span> boot(): <span class="tok-kw">void</span>
    {
        $this-&gt;loadRoutesFrom(__DIR__ . <span class="tok-str">'/Routes/web.php'</span>);
        $this-&gt;loadRoutesFrom(__DIR__ . <span class="tok-str">'/Routes/api.php'</span>);
        $this-&gt;loadMigrationsFrom(__DIR__ . <span class="tok-str">'/Migrations'</span>);
    }
}`,
    },
  };

  function initRulesSwitcher() {
    const buttons = document.querySelectorAll('[data-rule]');
    const filenameEl = document.getElementById('rule-filename');
    const codeEl = document.getElementById('rule-code');
    if (!buttons.length || !filenameEl || !codeEl) return;

    function selectRule(id) {
      const data = RULES_CODE[id];
      if (!data) return;
      buttons.forEach((btn) => {
        btn.setAttribute('aria-selected', String(btn.getAttribute('data-rule') === id));
      });
      filenameEl.textContent = data.filename;
      codeEl.innerHTML = data.code;
      codeEl.classList.remove('code-swap');
      void codeEl.offsetWidth;
      codeEl.classList.add('code-swap');
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => selectRule(btn.getAttribute('data-rule')));
    });

    selectRule('1');
  }

  /* ========================================================================
     3. Architecture Page: Interactive `modulate:make` Scaffold Builder
     ======================================================================== */
  function studly(raw) {
    const cleaned = (raw || 'Course').replace(/[^a-zA-Z0-9]+/g, ' ').trim();
    if (!cleaned) return 'Course';
    return cleaned
      .split(/\s+/)
      .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
      .join('');
  }

  function snakePlural(name) {
    const snake = name
      .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
      .toLowerCase();
    return snake.endsWith('s') ? snake : `${snake}s`;
  }

  function initScaffoldBuilder() {
    const nameInput = document.getElementById('builder-module-name');
    const cmdOutput = document.getElementById('builder-command');
    const treeOutput = document.getElementById('builder-tree');
    const fileCountEl = document.getElementById('builder-file-count');
    if (!nameInput || !cmdOutput || !treeOutput) return;

    const state = {
      name: 'Course',
      minimal: false,
      apiOnly: false,
      add: new Set(),
      skip: new Set(),
    };

    const presetBtns = document.querySelectorAll('[data-builder-preset]');
    const addBtns = document.querySelectorAll('[data-builder-add]');
    const skipBtns = document.querySelectorAll('[data-builder-skip]');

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

      const controllerFiles = [];
      if (!state.apiOnly) controllerFiles.push(`Web/${mod}WebController.php`);
      controllerFiles.push(`Api/${mod}ApiController.php`);
      addGroup('Controllers/', controllerFiles);

      addGroup('Models/', [`${mod}.php`]);

      if (!effectiveSkip.has('migrations')) {
        addGroup('Migrations/', [`2026_05_02_120000_create_${table}_table.php`]);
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
        addGroup('Repositories/', ['(directory created)'], true);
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
        const testFiles = [
          `Unit/${mod}ServiceTest.php`,
          `Feature/${mod}FeatureTest.php`,
        ];
        if (!effectiveSkip.has('e2e')) {
          testFiles.push(`E2E/${mod}E2ETest.php`);
          if (state.add.has('dusk')) {
            testFiles.push(`E2E/${mod}DuskTest.php  // --add=dusk`);
          }
        }
        addGroup('Tests/', testFiles, state.add.has('dusk') && !effectiveSkip.has('e2e'));
      }

      // ServiceProvider file
      filesCount += 1;

      const lines = [`<div class="tree-line is-dir">app/Modules/${mod}/</div>`];
      sections.forEach((sec) => {
        const cls = sec.isAdded ? 'tree-line is-added' : 'tree-line is-dir';
        lines.push(`<div class="${cls}">├── ${sec.dir}</div>`);
        sec.files.forEach((f, idx) => {
          const branch = idx === sec.files.length - 1 ? '└──' : '├──';
          const fileCls = sec.isAdded || f.includes('--add=') ? 'tree-line is-added' : 'tree-line';
          lines.push(`<div class="${fileCls}">│   ${branch} ${f}</div>`);
        });
      });
      lines.push(`<div class="tree-line">└── ${mod}ServiceProvider.php</div>`);

      if (!effectiveSkip.has('tests') && !effectiveSkip.has('e2e')) {
        lines.push(`<div class="tree-line is-note"> </div>`);
        lines.push(`<div class="tree-line is-note"># Created once on first modulate:make:</div>`);
        lines.push(`<div class="tree-line is-note">tests/E2E/README.md + .gitkeep</div>`);
      }

      treeOutput.innerHTML = lines.join('');
      if (fileCountEl) {
        fileCountEl.textContent = `${filesCount} files generated`;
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

    renderBuilder();
  }

  /* ========================================================================
     4. Commands Page: Searchable, Filterable 18-Command Reference
     ======================================================================== */
  const COMMANDS_DATA = [
    {
      name: 'modulate:cache',
      category: 'setup',
      signature: 'php artisan modulate:cache',
      summary: 'Compiles discovered module service providers into bootstrap/cache/modulate.php to eliminate per-request filesystem scanning.',
      flags: [],
      output: `INFO  Cached 12 module provider(s) to [bootstrap/cache/modulate.php].`,
    },
    {
      name: 'modulate:clear',
      category: 'setup',
      signature: 'php artisan modulate:clear',
      summary: 'Removes the compiled module service provider manifest file.',
      flags: [],
      output: `INFO  Cleared module provider cache [bootstrap/cache/modulate.php].`,
    },
    {
      name: 'modulate:install',
      category: 'setup',
      signature: 'php artisan modulate:install [--force|-f]',
      summary: 'Publishes config/modulate.php and editable stubs to stubs/modulate/.',
      flags: [
        '--force, -f : Overwrite already published config and stub files.',
      ],
      output: `Publishing Modulate configuration and stubs ............ DONE

  INFO  Modulate successfully installed!
  • Config published to: config/modulate.php
  • Stubs published to: stubs/modulate/
  • Next step: php artisan modulate:init --dry-run`,
    },
    {
      name: 'modulate:publish-stubs',
      category: 'setup',
      signature: 'php artisan modulate:publish-stubs [--force|-f]',
      summary: 'Publishes or refreshes only the editable Modulate stub templates under stubs/modulate/ after package upgrades.',
      flags: [
        '--force, -f : Overwrite any existing stub files in stubs/modulate/.',
      ],
      output: `Publishing Modulate stubs .............................. DONE

  INFO  Modulate stubs published to stubs/modulate/`,
    },
    {
      name: 'modulate:init',
      category: 'setup',
      signature: 'php artisan modulate:init [--strict] [--skip=shared] [--force] [--dry-run]',
      summary: 'Bootstraps a fresh Laravel project in 8 ordered steps: creates the Shared infrastructure module (BaseDTO, Exceptions, Enums, Http base classes) and Auth module, migrates User safely (preserving Laravel 11–13 env(AUTH_MODEL)), and backs up overwritten files.',
      flags: [
        '--strict : Deletes legacy app/Models/User.php alias and updates config/auth.php (including env(\'AUTH_MODEL\', ...)).',
        '--skip=shared : Skips generating the Shared/ module.',
        '--force : Overwrites existing routes/files after backing them up to storage/modulate-init-backup-<timestamp>/.',
        '--dry-run : Prints every planned file operation without modifying disk.',
      ],
      output: `Running in dry-run mode. No files will be modified.
Step 1/8: Shared module
- would create app/Modules/Shared/DTOs/BaseDTO.php
Step 2/8: Auth module + User model
- would write app/Modules/Auth/Models/User.php
Step 3/8: User alias/move
Step 4/8: Route stubs
Step 8/8: Completed`,
    },
    {
      name: 'modulate:make',
      category: 'scaffolding',
      signature: 'php artisan modulate:make {name} [--minimal] [--api-only] [--add=] [--skip=]',
      summary: 'Scaffolds a complete self-contained module with Contracts, Controllers, Models, Migrations, Requests, Resources, Services, Events, Listeners, middleware-grouped Routes (prefixed /{module} to avoid GET / collisions), Tests, and auto-binding ServiceProvider.',
      flags: [
        '--minimal : Omits Events, Listeners, Resources and generates a single Routes/routes.php.',
        '--api-only : Omits Controllers/Web/ and Routes/web.php.',
        '--add= : repositories (generates concrete Repository + provider binding), actions, dtos, enums, policies, dusk.',
        '--skip= : events, listeners, resources, requests, migrations, tests, e2e.',
      ],
      output: `  INFO  Module [Course] scaffolded successfully.`,
    },
    {
      name: 'modulate:make-service',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-service {module} {name} [--force|-f]',
      summary: 'Generates a concrete {Name}Service class and matching {Name}ServiceInterface contract inside an existing module (with suffix normalization, keyword validation, and binding reminder).',
      flags: [
        '{module} : Existing module name (StudlyCase normalized).',
        '{name} : Base service name (e.g. Lesson or LessonService creates LessonService + LessonServiceInterface).',
        '--force, -f : Overwrite existing files if present.',
      ],
      output: `  INFO  Service [LessonService] generated in module [Course].`,
    },
    {
      name: 'modulate:make-event',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-event {module} {name} [--force|-f]',
      summary: 'Generates a domain event in Events/ and its matching Handle{Event} listener in Listeners/ (validates PHP reserved keywords).',
      flags: [
        '{module} : Existing module name.',
        '{name} : Past-tense event class name (e.g. SubscriptionActivated).',
        '--force, -f : Overwrite existing files if present.',
      ],
      output: `  INFO  Event [SubscriptionActivated] and listener [HandleSubscriptionActivated] generated.`,
    },
    {
      name: 'modulate:make-contract',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-contract {module} {name} [--force|-f]',
      summary: 'Creates a standalone Contract interface inside a module Contracts/ directory (auto-appends Interface suffix; validates PHP reserved keywords).',
      flags: [
        '{module} : Existing module name.',
        '{name} : Interface base name (e.g. CourseRepository -> CourseRepositoryInterface).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  Contract [CourseRepositoryInterface] generated in module [Course].`,
    },
    {
      name: 'modulate:make-migration',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-migration {module} {name}',
      summary: 'Generates a timestamped Laravel migration scoped inside app/Modules/{Module}/Migrations/.',
      flags: [
        '{module} : Existing module name.',
        '{name} : Migration snake_case name (e.g. create_courses_table).',
      ],
      output: `  INFO  Migration [2026_05_02_120000_create_courses_table.php] generated in module [Course].`,
    },
    {
      name: 'modulate:make-controller',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-controller {module} {name} [--api] [--web] [--force|-f]',
      summary: 'Generates a controller inside an existing module respecting config("modulate.controllers_structure") (split, flat, or http).',
      flags: [
        '--api : Generates an API controller under Controllers/Api/ (in split mode).',
        '--web : Generates a Web controller under Controllers/Web/ (default in split mode).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  Controller [LessonController] generated in module [Course].`,
    },
    {
      name: 'modulate:make-model',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-model {module} {name} [-m|--migration] [--force|-f]',
      summary: 'Generates an Eloquent model inside Models/ and optionally creates a matching module-scoped migration (refuses overwrite without --force).',
      flags: [
        '-m, --migration : Also invokes modulate:make-migration to scaffold create_{table}_table.',
        '--force, -f : Overwrite existing model file if present.',
      ],
      output: `  INFO  Model [Lesson] generated in module [Course].
  INFO  Migration [2026_05_02_120000_create_lessons_table.php] generated in module [Course].`,
    },
    {
      name: 'modulate:make-dto',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-dto {module} {name} [--force|-f]',
      summary: 'Generates an immutable PHP 8.2+ readonly DTO class inside a module DTOs/ directory (refuses overwrite without --force).',
      flags: [
        '{module} : Existing module name.',
        '{name} : DTO class name (e.g. CourseData).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  DTO [CourseData] generated in module [Course].`,
    },
    {
      name: 'modulate:make-action',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-action {module} {name} [--force|-f]',
      summary: 'Generates a single-responsibility Action class inside a module Actions/ directory (refuses overwrite without --force).',
      flags: [
        '{module} : Existing module name.',
        '{name} : Action class name (e.g. PublishCourse).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  Action [PublishCourse] generated in module [Course].`,
    },
    {
      name: 'modulate:make-request',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-request {module} {name} [--force|-f]',
      summary: 'Generates a Laravel FormRequest inside Requests/ (auto-appends Request suffix; refuses overwrite without --force).',
      flags: [
        '{module} : Existing module name.',
        '{name} : Request base name (e.g. StoreCourse -> StoreCourseRequest).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  Request [StoreCourseRequest] generated in module [Course].`,
    },
    {
      name: 'modulate:make-resource',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-resource {module} {name} [--force|-f]',
      summary: 'Generates an API JsonResource inside Resources/ (auto-appends Resource suffix; refuses overwrite without --force).',
      flags: [
        '{module} : Existing module name.',
        '{name} : Resource base name (e.g. Lesson -> LessonResource).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  Resource [LessonResource] generated in module [Course].`,
    },
    {
      name: 'modulate:make-policy',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-policy {module} {name} [--force|-f]',
      summary: 'Generates an authorization Policy class inside Policies/ (auto-appends Policy suffix; refuses overwrite without --force).',
      flags: [
        '{module} : Existing module name.',
        '{name} : Policy base name (e.g. Lesson -> LessonPolicy).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  Policy [LessonPolicy] generated in module [Course].`,
    },
    {
      name: 'modulate:make-enum',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-enum {module} {name} [--force|-f]',
      summary: 'Generates a PHP backed Enum inside a module Enums/ directory (refuses overwrite without --force).',
      flags: [
        '{module} : Existing module name.',
        '{name} : Enum name (e.g. Difficulty).',
        '--force, -f : Overwrite existing file if present.',
      ],
      output: `  INFO  Enum [Difficulty] generated in module [Course].`,
    },
    {
      name: 'modulate:make-test',
      category: 'scaffolding',
      signature: 'php artisan modulate:make-test {module} {name} [--unit|--feature|--e2e|--dusk] [--force|-f]',
      summary: 'Generates a module-scoped Pest or PHPUnit test inside Tests/Unit, Feature, or E2E based on config("modulate.testing").',
      flags: [
        '--unit : Place test in Tests/Unit/.',
        '--feature : Place test in Tests/Feature/ (default).',
        '--e2e : Place HTTP E2E test in Tests/E2E/.',
        '--dusk : Place Laravel Dusk browser test in Tests/E2E/.',
        '--force, -f : Overwrite existing test file if present.',
      ],
      output: `  INFO  Test [EnrollmentTest] generated in module [Course] (Unit).`,
    },
    {
      name: 'modulate:list',
      category: 'management',
      signature: 'php artisan modulate:list',
      summary: 'Displays a table of discovered modules, all contracts inside Contracts/ (folder-based, not limited to *Interface suffix), and ServiceProvider load status.',
      flags: [
        'Statuses: Loaded, Configured, Present, or Provider missing.',
      ],
      output: `+--------+------------------------+--------+
| Module | Contracts              | Status |
+--------+------------------------+--------+
| Auth   | UserServiceInterface   | Loaded |
| Course | CourseServiceInterface | Loaded |
| Shared |  -                     | Loaded |
+--------+------------------------+--------+`,
    },
    {
      name: 'modulate:rename',
      category: 'management',
      signature: 'php artisan modulate:rename {from} {to} [--dry-run]',
      summary: 'Renames a module directory, its ServiceProvider file, and rewrites matching namespaces and imports across app/, config/, routes/, tests/, and database/.',
      flags: [
        '--dry-run : Lists every affected file and directory move without modifying disk.',
        'Prompts for confirmation before modifying files.',
      ],
      output: `  INFO  Files to rewrite: 14
- app/Modules/Course/CourseServiceProvider.php
- app/Modules/Billing/Services/CheckoutService.php
  INFO  Module [Course] renamed to [Curriculum].`,
    },
    {
      name: 'modulate:delete',
      category: 'management',
      signature: 'php artisan modulate:delete {name} [--dry-run]',
      summary: 'Deletes a module folder after scanning app/, config/, routes/, tests/, and database/ for broken cross-module namespace references.',
      flags: [
        '--dry-run : Shows directory to delete and every line in other files that would break.',
        'Prompts for confirmation before permanently deleting.',
      ],
      output: `Files/directories to delete:
- app/Modules/Course

  WARN  Potential broken dependencies detected:
- app/Modules/Billing/Services/CheckoutService.php:7 use App\\Modules\\Course\\Contracts\\CourseServiceInterface;`,
    },
    {
      name: 'modulate:move',
      category: 'management',
      signature: 'php artisan modulate:move {name} {target} [--dry-run]',
      summary: 'Moves a module to a new directory path, resolves PSR-4 namespaces from composer.json, and rewrites references across app/, config/, routes/, tests/, and database/.',
      flags: [
        '{target} : Destination path (relative to base_path or absolute).',
        '--dry-run : Preview rewrite plan and target path before moving.',
      ],
      output: `  INFO  Files to rewrite: 11
- move app/Modules/Course -> packages/Course
  INFO  Module [Course] moved to [packages/Course].`,
    },
    {
      name: 'modulate:check',
      category: 'integrity',
      signature: 'php artisan modulate:check [--use-ast|--no-ast] [--format=table|json|sarif] [--json] [--ci] [--generate-baseline] [--prune-baseline] [--fail-on-stale-baseline] [--baseline=] [--no-baseline]',
      summary: 'Scans all modules via the single-pass streaming ModuleScanPipeline for coupling violations, missing bindings, facade/helper bypasses, config leaks, DB/schema queries, circular dependencies, and allowed_dependencies breaches.',
      flags: [
        '--use-ast / --no-ast : AST scanning via nikic/php-parser is default; --no-ast forces regex fallback.',
        '--format= : Output format: table (default), json, or sarif (SARIF 2.1.0 with partialFingerprints & valid JSON error payloads).',
        '--json : Shorthand for --format=json with line, column, fix hints, and heuristic_warnings.',
        '--ci : Emits GitHub Actions ::error workflow annotations and exits with code 1.',
        '--generate-baseline : Writes current violations to modulate-baseline.json (v2 format).',
        '--prune-baseline / --fail-on-stale-baseline : Remove stale baseline entries or fail CI when stale entries exist.',
        '--baseline= / --no-baseline : Load a custom baseline path or ignore an existing baseline file.',
        'MODULATE_CONFIG : Must point to a .php file inside base_path() outside storage/public/vendor/node_modules.',
      ],
      output: `+---------------------+-------------------------------------------+------+----------------------------------------------+
| Type                | File                                      | Line | Message                                      |
+---------------------+-------------------------------------------+------+----------------------------------------------+
| direct_model_import | app/Modules/Billing/Services/Pay.php      | 8    | Direct model import detected from Course.    |
| circular_dependency | app/Modules/Alpha/AlphaServiceProvider    | 1    | Circular module dependency: Alpha -> Beta.   |
+---------------------+-------------------------------------------+------+----------------------------------------------+
  ERROR  Found 2 violation(s).`,
    },
    {
      name: 'modulate:lint',
      category: 'integrity',
      signature: 'php artisan modulate:lint [--use-ast|--no-ast] [--format=table|json|sarif] [--json] [--ci] [--prune-baseline] [--fail-on-stale-baseline] [--baseline=] [--no-baseline]',
      summary: 'CI-friendly alias that delegates directly to modulate:check with identical flags, JSON/SARIF/CI output, baseline pruning, and exit codes.',
      flags: [
        '--use-ast / --no-ast : AST scanning is default; --no-ast forces regex fallback.',
        '--format=sarif : Export SARIF 2.1.0 for GitHub Code Scanning (with partialFingerprints).',
        '--json : Machine-readable JSON output with line, column, and fix metadata.',
        '--ci : Emits GitHub Actions ::error annotations (used by .github/actions/modulate-lint).',
        '--prune-baseline / --fail-on-stale-baseline : Maintain clean baseline files in CI.',
      ],
      output: `  INFO  No violations detected.`,
    },
    {
      name: 'modulate:health',
      category: 'integrity',
      signature: 'php artisan modulate:health [--no-resolve] [--json]',
      summary: 'Verifies each module provider, contract bindings (including nested Contracts/*), isolated routes (full container router swap), migrations, and tests without calling boot().',
      flags: [
        '--no-resolve : Verify container bindings via bound() without instantiating constructors.',
        '--json : Machine-readable JSON output using provider/bindings/routes/migrations/tests keys.',
        'Exits with code 1 if any module fails Provider, Bindings, Routes, Migrations, or Tests checks.',
      ],
      output: `+--------+----------+----------+--------+------------+-------+--------+
| Module | Provider | Bindings | Routes | Migrations | Tests | Status |
+--------+----------+----------+--------+------------+-------+--------+
| Shared | ✓        | ✓        | —      | —          | —     | ✓      |
| Auth   | ✓        | ✓        | ✓      | ✓          | ✓     | ✓      |
| Course | ✓        | ✓        | ✓      | ✓          | ✓     | ✓      |
+--------+----------+----------+--------+------------+-------+--------+
  INFO  All modules passed health checks.`,
    },
    {
      name: 'modulate:graph',
      category: 'integrity',
      signature: 'php artisan modulate:graph [--format=ascii|dot|html|mermaid]',
      summary: 'Analyzes cross-module Contracts/ edges, modern Laravel events (::dispatch(), Event::dispatch(), __invoke(), union listeners), and circular dependencies, exporting to four formats.',
      flags: [
        '--format=ascii : Default terminal text graph (includes circular dependency warnings).',
        '--format=dot : Graphviz DOT digraph output (pipe into dot -Tsvg).',
        '--format=html : XSS-safe standalone interactive SVG graph with cycle highlighting, edge filters, node inspector, and JSON drawer.',
        '--format=mermaid : GitHub-embeddable Mermaid flowchart LR markup for PRs and READMEs.',
      ],
      output: `Module Dependency Graph
===========================================
Billing
  depends on (contracts):
    <- Auth via UserServiceInterface
    <- Course via CourseServiceInterface
  fires (events):
    -> Notification PaymentCompleted
===========================================`,
    },
    {
      name: 'modulate:extract',
      category: 'microservices',
      signature: 'php artisan modulate:extract {name}',
      summary: 'Inspects a module with AST method signatures, inbound contract consumers, module-owned events, inbound event subscribers, expanded FK detection (constrained/foreignUuid/foreignUlid/foreignIdFor), and recursive test counts.',
      flags: [
        '{name} : Module name to analyze for extraction.',
      ],
      output: `Microservices Extraction Checklist - Course Module
============================================================
Contracts this module exposes (need HTTP/gRPC endpoints):
  [ ] CourseServiceInterface::find(int $id): CourseDTO
      -> GET /api/courses/{id}
Contracts this module depends on (need HTTP clients):
  [ ] UserServiceInterface (from Auth)
      -> Replace binding with UserServiceHttpClient`,
    },
    {
      name: 'modulate:doctor',
      category: 'microservices',
      signature: 'php artisan modulate:doctor [--compatibility=] [--installed=] [--all] [--strict] [--json]',
      summary: 'Cross-references direct composer.json require packages (or all transitive packages with --all) against compatibility metadata and exits 1 on needs-setup.',
      flags: [
        '--compatibility= : Custom path to a compatibility markdown file.',
        '--installed= : Explicit package name override(s) for testing or CI.',
        '--all : Scan all transitive Composer packages instead of direct require deps.',
        '--strict : Also exit 1 when unknown packages are detected.',
        '--json : Emits machine-readable JSON output with matching exit code.',
      ],
      output: `+---------------------------+---------------+---------------------------------------------------+
| Package                   | Status        | Action                                            |
+---------------------------+---------------+---------------------------------------------------+
| laravel/sanctum           | ! Needs Setup | Add HasApiTokens to User model in Auth module     |
| spatie/laravel-permission | ! Needs Setup | Add HasRoles trait to Auth module User model      |
+---------------------------+---------------+---------------------------------------------------+`,
    },
  ];

  const CATEGORY_LABELS = {
    setup: { label: 'Setup', cls: 'tag-accent' },
    scaffolding: { label: 'Scaffolding', cls: 'tag-cobalt' },
    management: { label: 'Management', cls: '' },
    integrity: { label: 'Integrity', cls: 'tag-emerald' },
    microservices: { label: 'Extract & Doctor', cls: 'tag-amber' },
  };

  function escapeHtml(str) {
    return str
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }

  function initCommandsExplorer() {
    const container = document.getElementById('commands-list');
    const searchInput = document.getElementById('cmd-search');
    const filterButtons = document.querySelectorAll('[data-cmd-filter]');
    const countLabel = document.getElementById('cmd-count');
    const toggleAllBtn = document.getElementById('cmd-toggle-all');
    if (!container) return;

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

    function slugFor(name) {
      return `cmd-${name.replace(/[:]/g, '-')}`;
    }

    function syncToggleBtn() {
      if (!toggleAllBtn) return;
      const items = Array.from(container.querySelectorAll('.cmd-item'));
      allExpanded = items.length > 0 && items.every((el) => el.classList.contains('is-open'));
      toggleAllBtn.textContent = allExpanded ? 'Collapse all' : 'Expand all';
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
          '<div class="callout"><strong>No commands match that filter.</strong><span>Try clearing your search query or switching back to All.</span></div>';
        syncToggleBtn();
        return;
      }

      container.innerHTML = filtered
        .map((cmd, idx) => {
          const meta = CATEGORY_LABELS[cmd.category];
          const slug = slugFor(cmd.name);
          const isTarget = hashSlug && hashSlug === slug;
          const openCls = isTarget || (idx === 0 && !hashSlug) ? ' is-open' : '';
          const targetCls = isTarget ? ' is-target' : '';
          const shareUrl = `${window.location.origin}${window.location.pathname}#${slug}`;
          return `
          <article id="${escapeHtml(slug)}" class="cmd-item${openCls}${targetCls}">
            <button type="button" class="cmd-summary" aria-expanded="${openCls ? 'true' : 'false'}">
              <div class="cmd-head-main">
                <span class="cmd-name">php artisan ${escapeHtml(cmd.name)}</span>
                <span class="tag ${meta.cls}">${meta.label}</span>
                <div class="cmd-desc">${escapeHtml(cmd.summary)}</div>
              </div>
              <span class="cmd-chevron" aria-hidden="true">▾</span>
            </button>
            <div class="cmd-detail-wrap">
              <div class="cmd-detail-inner">
                <div class="cmd-detail">
                  <div>
                    <div class="install-bar" style="max-width:none; margin-bottom: 1rem;">
                      <code><span class="prompt">$</span>${escapeHtml(cmd.signature)}</code>
                      <button type="button" class="copy-btn" data-copy="${escapeHtml(cmd.signature)}">Copy</button>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:0.5rem;">
                      <strong style="font-size:0.86rem; font-family:var(--font-mono); color:var(--ink-muted);">ARGUMENTS &amp; OPTIONS</strong>
                      <button type="button" class="cmd-permalink" data-copy="${escapeHtml(shareUrl)}" title="Copy link to ${escapeHtml(cmd.name)}"># Link</button>
                    </div>
                    <ul class="flag-list">
                      ${cmd.flags.map((f) => `<li><code>${escapeHtml(f.split(' : ')[0])}</code>${f.includes(' : ') ? ': ' + escapeHtml(f.split(' : ').slice(1).join(' : ')) : ''}</li>`).join('')}
                    </ul>
                  </div>
                  <div class="code-window">
                    <div class="code-bar">
                      <span>Terminal Preview</span>
                      <span>${escapeHtml(cmd.name)}</span>
                    </div>
                    <pre><code>${escapeHtml(cmd.output)}</code></pre>
                  </div>
                </div>
              </div>
            </div>
          </article>`;
        })
        .join('');
      syncToggleBtn();
    }

    container.addEventListener('click', (event) => {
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
     5. Guides Page: Incremental Migration Stepper, Extraction Toggle & Matrix
     ======================================================================== */
  const MIGRATION_STEPS = [
    {
      title: 'Assess & Install Side-by-Side',
      desc: 'Modulate coexists cleanly with standard Laravel folders. Installing it changes zero existing application code.',
      bullets: [
        'Group existing controllers and models by domain (Auth, Billing, Course, Notification).',
        'Separate shared models (like User) from domain-owned models.',
        'Install Modulate and publish config/modulate.php without touching legacy routes.',
      ],
      filename: 'Terminal',
      code: `composer require hussiensulyman/modulate:^1.0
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
      code: `// Before
app/Http/Controllers/NotificationController.php
namespace App\\Http\\Controllers;

// After
app/Modules/Notification/Controllers/Web/NotificationController.php
namespace App\\Modules\\Notification\\Controllers\\Web;`,
    },
    {
      title: 'Phase 2: Replace Cross-Module Coupling',
      desc: 'Run modulate:check --use-ast to surface direct model/service references, then replace queries with Contracts and side effects with Events.',
      bullets: [
        'Create contracts with php artisan modulate:make-contract Auth UserSubscription.',
        'Bind concrete services to interfaces inside each module ServiceProvider.',
        'Convert side-effect method calls into past-tense domain events.',
        'Pass primitive IDs (int $userId) across module boundaries instead of live Eloquent models.',
      ],
      filename: 'Decoupling with Contracts & Events',
      code: `// Create contract & event
php artisan modulate:make-contract Auth UserSubscription
php artisan modulate:make-event Auth SubscriptionActivated

// Verify boundaries with AST scanner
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
      code: `- name: Run Modulate lint
  uses: hussiensulyman/modulate/.github/actions/modulate-lint@v1.4.1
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
    const panelEl = document.querySelector('.step-panel');
    if (!tabs.length || !titleEl) return;

    function renderStep(index) {
      const step = MIGRATION_STEPS[index];
      if (!step) return;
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
      if (panelEl) {
        panelEl.classList.remove('code-swap');
        void panelEl.offsetWidth;
        panelEl.classList.add('code-swap');
      }
    }

    tabs.forEach((tab) => {
      tab.addEventListener('click', () => {
        renderStep(Number(tab.getAttribute('data-migration-step')));
      });
    });

    renderStep(0);
  }

  function initExtractionToggle() {
    const buttons = document.querySelectorAll('[data-extract-state]');
    const monolithGroup = document.getElementById('extract-monolith-svg');
    const serviceGroup = document.getElementById('extract-service-svg');
    const caption = document.getElementById('extract-caption');
    if (!buttons.length || !monolithGroup || !serviceGroup) return;

    function applyState(mode) {
      buttons.forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute('data-extract-state') === mode)));
      const isMicro = mode === 'microservice';
      monolithGroup.style.display = isMicro ? 'none' : 'inline';
      serviceGroup.style.display = isMicro ? 'inline' : 'none';
      const activeGroup = isMicro ? serviceGroup : monolithGroup;
      activeGroup.classList.remove('topology-enter');
      void activeGroup.offsetWidth;
      activeGroup.classList.add('topology-enter');
      if (caption) {
        caption.textContent = isMicro
          ? 'Extracted Service: Billing still calls CourseServiceInterface, now bound to CourseServiceHttpClient over HTTP. Domain events flow over Kafka/RabbitMQ/SQS, and Course owns its dedicated database.'
          : 'In-Process Modular Monolith: Billing resolves CourseServiceInterface directly from Laravel container. Domain events dispatch in-process, and Course owns its Migrations/ folder inside the single deployable app.';
      }
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => applyState(btn.getAttribute('data-extract-state')));
    });

    applyState('monolith');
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

  function initCheckSimulator() {
    const btn = document.getElementById('run-sim-check');
    const output = document.getElementById('sim-terminal-output');
    const bar = document.getElementById('sim-progress-fill');
    if (!btn || !output) return;

    let runCount = 0;
    let running = false;

    btn.addEventListener('click', () => {
      if (running) return;
      running = true;
      runCount += 1;
      const showClean = runCount % 2 === 1;
      btn.textContent = 'Scanning...';

      if (bar) {
        bar.style.transition = 'none';
        bar.style.width = '0%';
        bar.style.backgroundColor = 'var(--cobalt-bright)';
        void bar.offsetWidth;
        bar.style.transition = 'width 620ms cubic-bezier(0.16, 1, 0.3, 1), background-color 220ms ease';
        bar.style.width = '100%';
      }

      const steps = showClean
        ? [
            '<span class="tok-com">$ php artisan modulate:check --use-ast</span>',
            '  Scanning app/Modules/Auth ... <span class="tok-ok">OK</span>',
            '  Scanning app/Modules/Course ... <span class="tok-ok">OK</span>',
            '  Scanning app/Modules/Billing ... <span class="tok-ok">OK</span>',
            '  Scanning app/Modules/Notification ... <span class="tok-ok">OK</span>',
            '<span class="tok-ok">  INFO  No violations detected across 4 modules (0.14s).</span>',
          ]
        : [
            '<span class="tok-com">$ php artisan modulate:check --use-ast</span>',
            '  Scanning app/Modules/Auth ... <span class="tok-ok">OK</span>',
            '  Scanning app/Modules/Billing ... <span class="tok-bad">1 violation</span>',
            '<span class="tok-bad">  [direct_model_import] Billing/Services/Pay.php:8</span>',
            '<span class="tok-com">  Hint: Inject CourseServiceInterface instead of Course::find().</span>',
            '<span class="tok-bad">  ERROR  Found 1 violation(s). Exit code 1.</span>',
          ];

      output.innerHTML = '';
      steps.forEach((line, idx) => {
        window.setTimeout(() => {
          output.innerHTML += (idx === 0 ? '' : '\n') + line;
          if (idx === steps.length - 1) {
            running = false;
            btn.textContent = showClean ? 'Simulate Violation' : 'Run Clean Check';
            if (bar) {
              bar.style.backgroundColor = showClean ? 'var(--emerald-bright)' : 'var(--crimson-bright)';
            }
          }
        }, idx * 110);
      });
    });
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
     6. Audit Report Page: Searchable, Filterable 31-Item Audit Ledger
     ======================================================================== */
  const AUDIT_FINDINGS = [
    // Category: code (Documented features missing or broken in code)
    {
      id: 'A-01',
      category: 'code',
      severity: 'critical',
      resolved: '5c00a22',
      title: 'modulate:check --json flag missing (breaks VS Code extension)',
      file: 'src/Commands/CheckCommand.php:12',
      expected: 'extensions/vscode-modulate/src/extension.ts:115 runs php artisan modulate:check --json and expects JSON violations containing type, file, line, column, message, and optional fix.',
      actual: 'CheckCommand previously declared only --ci and --use-ast and omitted column/fix fields.',
      fix: 'Resolved in 5c00a22: Added --json to CheckCommand and LintCommand emitting {"violations": [...]} with line, column, and fix hints, verified by Pest and VS Code extension tests.',
    },
    {
      id: 'A-02',
      category: 'code',
      severity: 'critical',
      resolved: '84d19af',
      title: 'Freshly scaffolded modules fail modulate:check and modulate:health immediately',
      file: 'stubs/modulate/make/module-provider.stub',
      expected: 'Running php artisan modulate:make Course should produce a healthy module that passes modulate:check and modulate:health out of the box.',
      actual: 'service.stub omitted implements {{ ModuleName }}ServiceInterface and module-provider.stub left register() empty.',
      fix: 'Resolved in 84d19af: service.stub now implements {{ ClassName }}Interface and module-provider.stub binds ServiceInterface to Service inside register(); verified by MakeCommandTest.',
    },
    {
      id: 'A-03',
      category: 'code',
      severity: 'high',
      resolved: '5a9d35e',
      title: 'modulate:publish-stubs command is documented but does not exist',
      file: 'src/Commands/PublishStubsCommand.php',
      expected: 'Users can run php artisan modulate:publish-stubs after package upgrades.',
      actual: 'No PublishStubsCommand existed in src/Commands/.',
      fix: 'Resolved in 5a9d35e: Added auto-discovered PublishStubsCommand wrapping vendor:publish --tag=modulate-stubs with --force support; verified in PublishStubsCommandTest.',
    },
    {
      id: 'A-04',
      category: 'code',
      severity: 'high',
      resolved: '84d19af',
      title: 'Three config/modulate.php keys are declared but never read in src/',
      file: 'config/modulate.php:21,26,30',
      expected: 'contracts_folder, controllers_structure (split/flat/http), and testing (pest/phpunit) should control scaffolding and scanners.',
      actual: 'All three keys were previously ignored in src/ and test stubs were PHPUnit-only.',
      fix: 'Resolved in 84d19af: Wired contracts_folder, controllers_structure (with controller-flat.stub), and testing (with native Pest stubs + DuskTestCase) across commands and scanners.',
    },
    {
      id: 'A-05',
      category: 'code',
      severity: 'high',
      resolved: '5a9d35e',
      title: 'modulate:init does not create documented Shared/ base classes and adds routes/models',
      file: 'src/Commands/InitCommand.php',
      expected: 'Shared/ should contain BaseDTO, AppException, ValidationException, NotFoundException, BaseController, BaseRequest, BaseResource, Enums, Traits, Support, and zero routes or models.',
      actual: 'stepSharedModule() previously called ensureModuleSkeleton() and hardcoded app/Modules.',
      fix: 'Resolved in 5a9d35e: Added dedicated Shared infrastructure scaffold (no Routes/Models), wired custom path/namespace config, and checked published stubs first.',
    },
    {
      id: 'A-06',
      category: 'code',
      severity: 'high',
      resolved: '1fd5319',
      title: 'ViolationScanner false positives (Auth inside Auth, built-in config keys) and regex DB gap',
      file: 'src/Support/ViolationScanner.php',
      expected: 'Flag Auth::* only outside Auth module, flag only cross-module config keys, respect custom namespace, and detect cross-module DB queries.',
      actual: 'Auth::* flagged inside Auth, config("app.name") flagged as cross-module, App\\Modules\\ was hardcoded, and regex mode lacked DB table checks.',
      fix: 'Resolved in 1fd5319: Exempted Auth module, scoped config checks to discovered module names, added regex DB::table() check, and respected config("modulate.namespace").',
    },
    {
      id: 'A-07',
      category: 'code',
      severity: 'medium',
      resolved: '5c00a22',
      title: 'GitHub Action config-path (MODULATE_CONFIG) and --ci flag are no-ops',
      file: '.github/actions/modulate-lint/action.yml:53',
      expected: 'Passing config-path loads an alternate modulate config file and --ci formats CI annotations.',
      actual: 'Nothing read MODULATE_CONFIG and --ci did not emit GitHub Actions annotations.',
      fix: 'Resolved in 5c00a22: CheckCommand now loads MODULATE_CONFIG when set and emits GitHub Actions ::error file=...,line=...,col=...:: annotations under --ci.',
    },
    {
      id: 'A-08',
      category: 'code',
      severity: 'medium',
      resolved: 'd43668c',
      title: 'modulate:graph --format=html dumps raw JSON instead of an interactive visual graph',
      file: 'src/Commands/GraphCommand.php',
      expected: 'docs/commands.md describes --format=html as an interactive HTML page.',
      actual: 'Previously rendered only a static <pre id="graph"> JSON dump.',
      fix: 'Resolved in d43668c: Upgraded renderHtml() to a self-contained interactive SVG dependency graph with edge filters, clickable node inspector, and raw JSON drawer.',
    },
    {
      id: 'A-09',
      category: 'code',
      severity: 'medium',
      resolved: 'd43668c',
      title: 'modulate:health fails infrastructure or optional-directory modules',
      file: 'src/Commands/HealthCommand.php',
      expected: 'Infrastructure modules like Shared and modules without module-owned migrations should pass health checks gracefully.',
      actual: 'HealthCommand unconditionally required Routes/Migrations/Tests and crashed when a ServiceProvider omitted boot().',
      fix: 'Resolved in d43668c: Guarded optional register()/boot() methods, allowed Shared infrastructure modules without routes/migrations/tests, and respected module_migrations config.',
    },
    {
      id: 'A-10',
      category: 'code',
      severity: 'medium',
      resolved: '84d19af',
      title: 'modulate:make creates root tests/E2E/ even when config("modulate.e2e") is false',
      file: 'src/Commands/MakeCommand.php',
      expected: 'Disabling e2e in config/modulate.php should skip both module and root E2E folders.',
      actual: 'createRootE2EFolder() previously omitted the config("modulate.e2e") check.',
      fix: 'Resolved in 84d19af: Gated createRootE2EFolder() behind $e2eEnabled and added feature test coverage in MakeCommandTest.',
    },
    {
      id: 'A-11',
      category: 'code',
      severity: 'high',
      resolved: 'd43668c',
      title: 'modulate:move / rename / delete miss non-app references and miscompute namespaces outside app/',
      file: 'src/Commands/MoveCommand.php',
      expected: 'Moving Course outside app/ rewrites namespaces accurately across app/, config/, routes/, tests/, and database/.',
      actual: 'All three commands scanned only app_path(), and MoveCommand fell back to App\\Modules\\Course outside app/ (plus a relative-path regex bug).',
      fix: 'Resolved in d43668c: Expanded scanning across app, config, routes, tests, and database; resolved PSR-4 mappings from composer.json and fixed isAbsolutePath() regex.',
    },
    {
      id: 'A-12',
      category: 'code',
      severity: 'high',
      resolved: '0119193',
      title: 'modulate:doctor only indexes 5 of 15+ documented packages in docs/compatibility.md',
      file: 'docs/compatibility.md · CompatibilityScanner.php',
      expected: 'All 15 packages documented in docs/compatibility.md should be recognized by modulate:doctor.',
      actual: 'Only 5 packages had YAML frontmatter blocks and standalone --- rules broke block pairing.',
      fix: 'Resolved in 0119193: Added YAML frontmatter blocks for all 15 packages using *** section dividers and added a unit test verifying all 15 parse cleanly.',
    },

    // Category: docs (Implemented in code, missing or outdated in docs)
    {
      id: 'B-01',
      category: 'docs',
      severity: 'medium',
      resolved: '0119193',
      title: 'modulate:doctor options (--compatibility, --installed, --json) undocumented in docs/commands.md',
      file: 'docs/commands.md',
      expected: 'Full reference section in docs/commands.md matching other commands.',
      actual: 'Previously mentioned in a single footnote sentence.',
      fix: 'Resolved in 0119193: Added a complete modulate:doctor section with signature, options table, and usage examples.',
    },
    {
      id: 'B-02',
      category: 'docs',
      severity: 'medium',
      resolved: '0119193',
      title: '--use-ast and --ci flags missing from modulate:check and modulate:lint docs',
      file: 'README.md · docs/commands.md',
      expected: 'Flags documented in README.md and docs/commands.md.',
      actual: 'Previously omitted from modulate:check / modulate:lint reference.',
      fix: 'Resolved in 0119193: Documented --use-ast, --json, --ci, and MODULATE_CONFIG across README.md and docs/commands.md.',
    },
    {
      id: 'B-03',
      category: 'docs',
      severity: 'medium',
      resolved: '0119193',
      title: 'use_ast key and custom check_violations rule array missing from Config Reference',
      file: 'docs/commands.md',
      expected: 'docs/commands.md Config Reference should mirror config/modulate.php and document custom regex rules.',
      actual: 'use_ast and custom check_violations arrays were omitted.',
      fix: 'Resolved in 0119193: Synced Config Reference with use_ast and documented custom check_violations rule arrays.',
    },
    {
      id: 'B-04',
      category: 'docs',
      severity: 'low',
      resolved: '0119193',
      title: 'modulate:install --force (-f) and vendor:publish tags undocumented',
      file: 'docs/commands.md',
      expected: 'Document --force flag and modulate-config / modulate-stubs / modulate-install publish tags.',
      actual: 'Previously omitted from docs/commands.md.',
      fix: 'Resolved in 0119193: Documented --force on install/publish-stubs and listed all three vendor:publish tags.',
    },
    {
      id: 'B-05',
      category: 'docs',
      severity: 'medium',
      resolved: '0119193',
      title: 'VS Code extension omitted from README.md and docs/',
      file: 'README.md',
      expected: 'README.md should introduce and link the bundled VS Code extension.',
      actual: 'Previously absent from README.md.',
      fix: 'Resolved in 0119193: Added a VS Code Extension section to README.md linking extensions/vscode-modulate/.',
    },
    {
      id: 'B-06',
      category: 'docs',
      severity: 'medium',
      resolved: '0119193',
      title: 'Contradictory PHP and Laravel version requirements across README and CONTRIBUTING',
      file: 'README.md · docs/CONTRIBUTING.md',
      expected: 'Consistent PHP ^8.2 and Laravel 10 / 11 / 12 matching composer.json.',
      actual: 'README omitted Laravel 12 and CONTRIBUTING listed PHP 8.1+.',
      fix: 'Resolved in 0119193: Aligned both files to PHP 8.2+ and Laravel 10, 11, or 12.',
    },
    {
      id: 'B-07',
      category: 'docs',
      severity: 'medium',
      resolved: '0119193',
      title: 'Broken relative links and outdated internal references in README & CONTRIBUTING',
      file: 'README.md · docs/CONTRIBUTING.md · docs/compatibility.md',
      expected: 'All links resolve and contributor instructions match the actual codebase.',
      actual: 'Broken UPGRADING.md / CONTRIBUTING.md links and stale ModuleRegistry / src/Stubs / pint instructions.',
      fix: 'Resolved in 0119193: Fixed all relative links and updated docs/CONTRIBUTING.md to reflect current architecture, auto-discovery, and stub placeholders.',
    },
    {
      id: 'B-08',
      category: 'docs',
      severity: 'low',
      resolved: '0119193',
      title: 'Laravel 10 check_on_optimize caveat is undocumented',
      file: 'docs/commands.md',
      expected: 'Note that $this->optimizes() requires Laravel 11+.',
      actual: 'Previously undocumented.',
      fix: 'Resolved in 0119193: Added Laravel 11+ caveat next to check_on_optimize in docs/commands.md.',
    },

    // Category: ci (CI & Repo Hygiene)
    {
      id: 'C-01',
      category: 'ci',
      severity: 'high',
      resolved: '0119193',
      title: 'Laravel 12 is missing from the GitHub Actions test matrix',
      file: '.github/workflows/tests.yml',
      expected: 'CI tests all supported Laravel versions declared in composer.json (10.*, 11.*, 12.*).',
      actual: 'Matrix only tested Laravel 10.* and 11.*.',
      fix: 'Resolved in 0119193: Added Laravel 12.* with orchestra/testbench:^10.0 to .github/workflows/tests.yml.',
    },
    {
      id: 'C-02',
      category: 'ci',
      severity: 'medium',
      resolved: '0119193',
      title: 'Duplicate orphaned src/Stubs/ directory alongside stubs/modulate/',
      file: 'stubs/modulate/',
      expected: 'Single source of truth for package stubs.',
      actual: 'Orphaned src/Stubs/ existed alongside active stubs/modulate/.',
      fix: 'Resolved in 0119193: Deleted orphaned src/Stubs/ directory and updated CONTRIBUTING.md.',
    },
    {
      id: 'C-03',
      category: 'ci',
      severity: 'low',
      resolved: '0119193',
      title: 'Tracked backup phpunit.xml.bak and generated coverage.xml in repo root',
      file: '.gitignore',
      expected: 'Clean repository root with generated reports gitignored.',
      actual: 'phpunit.xml.bak was tracked in git.',
      fix: 'Resolved in 0119193: Removed phpunit.xml.bak and kept coverage.xml gitignored.',
    },
    {
      id: 'C-04',
      category: 'ci',
      severity: 'medium',
      resolved: '0119193',
      title: 'VS Code extension tests and TypeScript lint do not run in CI',
      file: '.github/workflows/tests.yml',
      expected: 'CI runs npm run lint and npm test inside extensions/vscode-modulate/.',
      actual: 'Only PHP Pest tests executed in tests.yml.',
      fix: 'Resolved in 0119193: Added vscode-extension Node 20 CI job running npm ci, npm run lint, and npm test.',
    },

    // Category: roadmap (All 7 shipped)
    {
      id: 'R-01',
      category: 'roadmap',
      severity: 'medium',
      resolved: '8dd9679',
      title: 'Granular module artifact generators (make-controller, make-model, make-dto, make-action, make-test)',
      file: 'src/Commands/Make*Command.php',
      expected: 'Generate individual classes inside an existing module without manual boilerplate.',
      actual: 'v1.0 only shipped make, make-service, make-event, make-contract, and make-migration.',
      fix: 'Resolved in 8dd9679: Added all 9 scoped generators (make-controller, make-model, make-dto, make-action, make-request, make-resource, make-policy, make-enum, make-test) verified in MakeArtifactCommandsTest.',
    },
    {
      id: 'R-02',
      category: 'roadmap',
      severity: 'medium',
      resolved: 'dbb811a',
      title: 'Mermaid output (--format=mermaid) and interactive SVG HTML graph in modulate:graph',
      file: 'src/Commands/GraphCommand.php',
      expected: 'Embeddable Mermaid graphs for GitHub PRs and READMEs alongside the interactive SVG HTML viewer.',
      actual: 'Previously supported ascii, dot, and JSON-wrapped html only.',
      fix: 'Resolved in d43668c & dbb811a: Shipped interactive SVG HTML viewer and --format=mermaid flowchart LR output, verified in GraphCommandTest.',
    },
    {
      id: 'R-03',
      category: 'roadmap',
      severity: 'medium',
      resolved: 'dbb811a',
      title: 'SARIF 2.1.0 output and GitHub Actions inline annotations for modulate:lint',
      file: 'src/Commands/CheckCommand.php',
      expected: 'Export SARIF 2.1 reports for GitHub Code Scanning alongside --json and --ci annotations.',
      actual: 'Previously console table output only.',
      fix: 'Resolved in 5c00a22 & dbb811a: Added --format=table|json|sarif emitting valid SARIF 2.1.0 JSON plus --ci workflow annotations, verified in CheckCommandAstTest.',
    },
    {
      id: 'R-04',
      category: 'roadmap',
      severity: 'high',
      resolved: 'e3e3e80',
      title: 'Circular dependency detection across modules',
      file: 'src/Support/ModuleAnalyzer.php',
      expected: 'Detect A -> B -> A contract cycles before cyclic coupling sets in.',
      actual: 'Not previously checked by ViolationScanner or GraphCommand.',
      fix: 'Resolved in e3e3e80: Added DFS cycle detection in ModuleAnalyzer::detectCircularDependencies() surfaced in ViolationScanner and GraphCommand.',
    },
    {
      id: 'R-05',
      category: 'roadmap',
      severity: 'medium',
      resolved: 'e3e3e80',
      title: 'Declarative allowed_dependencies policy matrix per module',
      file: 'config/modulate.php · ViolationScanner.php',
      expected: 'Define explicit dependency rules (e.g. Shared has zero dependencies, Auth cannot depend on Billing).',
      actual: 'All cross-module Contract imports were permitted uniformly.',
      fix: 'Resolved in e3e3e80: Added allowed_dependencies allowlist config enforced by ViolationScanner as disallowed_dependency, verified in ArchitectureGovernanceTest.',
    },
    {
      id: 'R-06',
      category: 'roadmap',
      severity: 'medium',
      resolved: 'e3e3e80',
      title: 'Legacy adoption baseline file (modulate-baseline.json)',
      file: 'src/Support/ViolationBaseline.php',
      expected: 'Freeze existing coupling violations during incremental migrations while failing CI on new ones.',
      actual: 'All violations previously failed uniformly unless check_violations was disabled globally.',
      fix: 'Resolved in e3e3e80: Added ViolationBaseline plus --generate-baseline, --baseline=, and --no-baseline options on modulate:check and modulate:lint.',
    },
    {
      id: 'R-07',
      category: 'roadmap',
      severity: 'low',
      resolved: '7c0b32f',
      title: 'Configurable PHP / Sail / Docker runner for VS Code extension',
      file: 'extensions/vscode-modulate/src/command.ts',
      expected: 'Support ./vendor/bin/sail artisan or custom container commands in VS Code settings.',
      actual: 'Previously hardcoded local "php" binary in extension.ts.',
      fix: 'Resolved in 7c0b32f: Exposed modulate.command and modulate.useAst settings with parseCommandSpec() unit tests in src/test/command.test.ts.',
    },
    {
      id: 'F-01',
      category: 'code',
      severity: 'critical',
      resolved: 'v1.3.0',
      title: 'Regex scanner ignored custom modulate.namespace and contracts_folder',
      file: 'src/Support/ViolationScanner.php',
      expected: 'Build import regex and own-module suppression from configured namespace and contracts folder.',
      actual: 'Hardcoded App\\Modules patterns missed all cross-module imports under custom namespaces like AppModules.',
      fix: 'Resolved in v1.3.0: ViolationScanner now delegates pattern building, group-use expansion, and reference parsing to centralized ModuleContext.',
    },
    {
      id: 'F-02',
      category: 'code',
      severity: 'critical',
      resolved: 'v1.3.0',
      title: 'AST scanner ignored custom module namespace and inline FQCN type references',
      file: 'src/Support/AstViolationScanner.php',
      expected: 'Analyze normal, grouped, aliased, static, and fully qualified references relative to configured namespace.',
      actual: 'crossModuleReference() only accepted names starting with App\\Modules\\.',
      fix: 'Resolved in v1.3.0: AstViolationScanner accepts ModuleContext, resolves references via ModuleReference, and inspects FullyQualified nodes.',
    },
    {
      id: 'F-03',
      category: 'code',
      severity: 'critical',
      resolved: 'v1.3.0',
      title: 'Unnormalized module roots containing .. broke own-module detection',
      file: 'src/Support/ModuleContext.php',
      expected: 'Normalize roots and scanned files consistently across .., Windows separators, and symlinks.',
      actual: 'app_path("../app-modules") did not match realpath() output from Symfony Finder, misidentifying the current module.',
      fix: 'Resolved in v1.3.0: Added ModuleContext::normalizePath() with realpath(), lexical .. folding, symlink parent resolution, and Windows separator support.',
    },
    {
      id: 'F-04',
      category: 'code',
      severity: 'high',
      resolved: 'v1.3.0',
      title: 'Dependency graph ignored custom namespace contracts and events',
      file: 'src/Support/ModuleAnalyzer.php',
      expected: 'Detect custom-namespace contracts, grouped imports, aliased event namespaces, and inline FQCNs.',
      actual: 'contractDependencies() and eventEdgeFromClass() matched only App\\Modules\\.',
      fix: 'Resolved in v1.3.0: ModuleAnalyzer now reuses ModuleContext, expands GroupUse statements, resolves aliased prefixes, and skips same-module edges.',
    },
    {
      id: 'F-05',
      category: 'code',
      severity: 'high',
      resolved: 'v1.3.0',
      title: 'modulate:init and management commands bypassed centralized path/namespace resolver',
      file: 'src/Commands/InitCommand.php',
      expected: 'Route init, list, move, rename, delete, and provider discovery through ModuleContext.',
      actual: 'Commands computed paths and namespaces independently, duplicating logic and missing external roots during rewrites.',
      fix: 'Resolved in v1.3.0: All commands and ModulateServiceProvider now resolve roots and namespaces via ModuleContext::fromConfig().',
    },
    {
      id: 'F-06',
      category: 'code',
      severity: 'high',
      resolved: 'v1.3.0',
      title: 'modulate:health executed Blade templates and unrelated module PHP files',
      file: 'src/Commands/HealthCommand.php',
      expected: 'Load only the module provider and required class dependencies without side effects.',
      actual: 'loadModuleClassFiles() ran require_once on every *.php file, executing .blade.php views and dumping output.',
      fix: 'Resolved in v1.3.0: Replaced eager Finder require_once loops with a lazy scoped PSR-4 autoloader excluding Resources, views, lang, config, Routes, Migrations, and Tests.',
    },
    {
      id: 'F-07',
      category: 'code',
      severity: 'high',
      resolved: 'v1.3.0',
      title: 'Heuristic DB::table() ownership caused false-positive blocking violations',
      file: 'src/Support/TableOwnershipResolver.php',
      expected: 'Ignore own-module tables, honor explicit config and model $table declarations, and warn on ambiguous prefixes.',
      actual: 'Prefix guessing treated ambiguous or own-module tables as blocking cross_module_db_query errors.',
      fix: 'Resolved in v1.3.0: Added TableOwnershipResolver and table_ownership config separating certain violations from non-blocking heuristic warnings.',
    },
    {
      id: 'F-08',
      category: 'code',
      severity: 'medium',
      resolved: 'v1.3.0',
      title: 'Zero-match scans and missing custom paths returned misleading success',
      file: 'src/Commands/CheckCommand.php',
      expected: 'Report missing custom paths, zero matched namespaces, and verbose scan metadata.',
      actual: 'An unsupported namespace silently returned exit code 0 with zero violations.',
      fix: 'Resolved in v1.3.0: CheckCommand now fails clearly on missing custom paths or zero namespace matches and prints scan metadata with -v.',
    },
    {
      id: 'H-01',
      category: 'security',
      severity: 'critical',
      resolved: 'v1.3.6',
      title: 'Composite GitHub Action shell injection, pipefail soft-fail & zero-config path',
      file: '.github/actions/modulate-lint/action.yml',
      expected: 'Action inputs passed via env:, fail-on-violations=false exits 0, list --raw grep matches reliably, and config-path defaults empty.',
      actual: 'Direct ${{ inputs.* }} interpolation risked shell injection, set -e exited early on soft-fail, and missing config/modulate.php broke zero-config repos.',
      fix: 'Resolved in v1.3.6: Passed all inputs through env:, guarded execution with set +e/set -e, tightened grep -qE, defaulted config-path to empty, and added real bash execution tests in GitHubActionTest.',
    },
    {
      id: 'H-02',
      category: 'security',
      severity: 'critical',
      resolved: 'v1.3.6',
      title: 'GraphCommand HTML output vulnerable to XSS via unescaped JSON and innerHTML',
      file: 'src/Commands/GraphCommand.php',
      expected: 'Embedded JSON payloads and node inspector labels must safely escape HTML/script characters.',
      actual: 'Unescaped JSON and box.innerHTML could execute injected scripts when rendering module or edge names.',
      fix: 'Resolved in v1.3.6: Encoded embedded payloads with JSON_HEX_* flags, switched DOM rendering to textContent, and highlighted circular dependencies directly in the SVG graph.',
    },
    {
      id: 'H-03',
      category: 'code',
      severity: 'critical',
      resolved: 'v1.3.6',
      title: 'Rename/Move prefix-collision regex corruption & partial rollback risk',
      file: 'src/Commands/RenameCommand.php · MoveCommand.php',
      expected: 'Renaming or moving Order must never touch OrderItem namespaces and should roll back cleanly on failure.',
      actual: 'Unbounded string/regex replacements risked corrupting sibling modules sharing a prefix.',
      fix: 'Resolved in v1.3.6: Switched to boundary-safe regex replacements and move-first rollback safety across RenameCommand and MoveCommand.',
    },
    {
      id: 'H-04',
      category: 'perf',
      severity: 'high',
      resolved: 'v1.4.0',
      title: 'Single-pass streaming ModuleScanPipeline replaces 15 AST walks',
      file: 'src/Support/ModuleScanPipeline.php',
      expected: 'Scan each PHP file once and release its AST immediately after traversal.',
      actual: 'Multiple NodeFinder traversals and full-repo AST retention inflated CPU and memory on large monoliths.',
      fix: 'Resolved in v1.4.0: Built single-pass streaming ModuleScanPipeline combining NameResolver, ViolationNodeVisitor, and DependencyGraphNodeVisitor while reusing file contents for additive custom regex rules.',
    },
    {
      id: 'H-05',
      category: 'code',
      severity: 'high',
      resolved: 'v1.4.0',
      title: 'Static analysis blind spots across helpers, configs, joins & implicit tables',
      file: 'src/Support/ViolationScanner.php · TableOwnershipResolver.php',
      expected: 'Catch auth(), Config::*, config([...]), Schema::table(), DB::connection()->table(), joins, aliases, implicit Eloquent tables, and AST missing bindings.',
      actual: 'Several Laravel idioms bypassed coupling checks and missing-binding checks matched comments or bare use imports.',
      fix: 'Resolved in v1.4.0: Expanded ViolationNodeVisitor, TableOwnershipResolver (implicit tables + Str::plural), raw SQL warnings, use function/const checks, and AST findMissingBindings().',
    },
    {
      id: 'H-06',
      category: 'code',
      severity: 'high',
      resolved: 'v1.3.6',
      title: 'Scaffolded route collisions, unbound repositories & InitCommand Laravel 11–13 fix',
      file: 'stubs/modulate/ · src/Commands/InitCommand.php',
      expected: 'Generated modules should not collide on GET /, should wrap web/api middleware, bind --add=repositories, and handle env(AUTH_MODEL).',
      actual: 'Web routes collided on /, middleware groups were omitted, --add=repositories lacked concrete bindings, and InitCommand Step 7 recreated Controllers/.',
      fix: 'Resolved in v1.3.6: Prefixed web routes with /{module}, wrapped middleware groups in module-provider.stub, added repository.stub + provider binding, and fixed InitCommand env(AUTH_MODEL) & Step 5/7.',
    },
    {
      id: 'H-07',
      category: 'code',
      severity: 'high',
      resolved: 'v1.4.0',
      title: 'DependencyGraph & ExtractCommand blind spots for modern Laravel events & consumers',
      file: 'src/Support/DependencyGraph.php · ExtractCommand.php',
      expected: 'Track Contracts/ edges, ::dispatch(), Event::dispatch(), __invoke(), union listeners, inbound consumers, and AST signatures.',
      actual: 'Event tracking and extraction missed modern dispatch idioms and inbound cross-module dependents.',
      fix: 'Resolved in v1.4.0: Upgraded DependencyGraphNodeVisitor and ExtractCommand with owned events, inbound consumers/subscribers, AST method signatures, expanded FK macros, and recursive test counts.',
    },
    {
      id: 'H-08',
      category: 'perf',
      severity: 'high',
      resolved: 'v1.4.0',
      title: 'Compiled ProviderManifest cache & static command registry',
      file: 'src/Support/ProviderManifest.php · ModulateServiceProvider.php',
      expected: 'Production boots should avoid per-request Finder scans for both module providers and package commands.',
      actual: 'Every request scanned app/Modules and src/Commands via Symfony Finder.',
      fix: 'Resolved in v1.4.0: Added modulate:cache/modulate:clear (bootstrap/cache/modulate.php, hooked into optimize), explicit COMMANDS registry (29 commands), and singleton ModuleContext.',
    },
    {
      id: 'H-09',
      category: 'security',
      severity: 'medium',
      resolved: 'v1.4.0',
      title: 'MODULATE_CONFIG hardening, SARIF validity & baseline pruning flags',
      file: 'src/Commands/CheckCommand.php · ViolationBaseline.php',
      expected: 'Reject non-.php/forbidden config dirs, emit valid SARIF on errors, and support pruning stale baselines.',
      actual: 'Error paths could emit trailing stdout text outside SARIF JSON and stale baseline entries lingered silently.',
      fix: 'Resolved in v1.3.6–v1.4.0: Hardened MODULATE_CONFIG checks, added --no-ast, valid SARIF error notifications, partialFingerprints, --prune-baseline, --fail-on-stale-baseline, and corrupt JSON errors.',
    },
    {
      id: 'H-10',
      category: 'code',
      severity: 'medium',
      resolved: 'v1.4.0',
      title: 'CLI safety polish across Health, Doctor & Make* generators',
      file: 'src/Commands/HealthCommand.php · DoctorCommand.php · Make*Command.php',
      expected: 'Swap router cleanly in health checks, default doctor to direct deps, and guard artifact generators against silent overwrites.',
      actual: 'Health missed nested contracts, doctor scanned noisy transitive deps, and Make* silently overwrote existing classes.',
      fix: 'Resolved in v1.4.0: Added nested contract discovery, full router swap, --no-resolve, doctor direct composer.json default + --all, Make* overwrite guards + --force + keyword validation, and MakeServiceCommand suffix fix.',
    },
    {
      id: 'H-11',
      category: 'dx',
      severity: 'medium',
      resolved: 'v1.4.0',
      title: 'VS Code extension v0.2.0 security, multi-root & Quick Fix upgrades',
      file: 'extensions/vscode-modulate/',
      expected: 'Respect Workspace Trust, support multi-root repos, debounce saves, distinguish warnings, and default useAst to true.',
      actual: 'v0.1.0 lacked Workspace Trust, timeout cancellation, multi-root lookup, warning squiggles, and Quick Fix actions.',
      fix: 'Resolved in v1.3.6–v1.4.0: Shipped Workspace Trust, timeoutMs, multi-root discovery, 400ms debounce, excluded-path skip, yellow warning squiggles, Quick Fix code action, useAst=true, and 8 unit tests.',
    },
    {
      id: 'H-12',
      category: 'ci',
      severity: 'high',
      resolved: 'v1.4.1',
      title: 'Laravel 13 & PHP 8.5/8.6 matrix plus actionlint & Windows CI fixes',
      file: '.github/workflows/tests.yml · tests/Feature/GitHubActionTest.php',
      expected: 'All Linux matrix legs, Windows runner, VS Code tests, PHPStan, Pint, composer validate, and actionlint pass green.',
      actual: 'v1.4.0 CI failed on actionlint missing from $PATH (exit 127) and Windows cmd.exe mangling ^ and | in composer require.',
      fix: 'Resolved in v1.4.0–v1.4.1: Added Laravel 13 / PHP 8.5 & 8.6 matrix, exported $(go env GOPATH)/bin for actionlint, switched Windows steps to shell: bash with 13.*/11.*, and guarded POSIX bash execution test on Windows.',
    },
  ];

  const AUDIT_GROUPS = [
    {
      version: 'v1.4.x',
      badge: 'Latest',
      badgeCls: 'tag-emerald',
      title: 'Hardening, Laravel 13 & CI Audit',
      subtitle: 'Single-pass AST pipeline, compiled provider cache, security fixes (Action/XSS/config), blind-spot closures, VS Code v0.2.0, Laravel 13/PHP 8.5–8.6, and Windows/actionlint CI fixes.',
      audited: '2026-12-27',
      fixed: '2026-12-27',
    },
    {
      version: 'v1.3.0',
      badge: 'Shipped',
      badgeCls: 'tag-cobalt',
      title: 'Production Laravel 12 Audit',
      subtitle: 'Custom paths outside app/, custom namespaces, symlink normalization, safe health checks, table ownership, and scan diagnostics.',
      audited: '2026-08-05',
      fixed: '2026-12-25',
    },
    {
      version: 'v1.2.0',
      badge: 'Shipped',
      badgeCls: 'tag-cobalt',
      title: 'Governance & DX Roadmap',
      subtitle: '9 granular generators, Mermaid & SARIF 2.1.0 outputs, circular dependency detection, policies, baselines, and VS Code runner settings.',
      audited: '2026-11-30',
      fixed: '2026-12-07',
    },
    {
      version: 'v1.1.0',
      badge: 'Shipped',
      badgeCls: 'tag-cobalt',
      title: 'Initial Code-vs-Docs Audit',
      subtitle: 'Full baseline review of src/, config/, stubs/, docs/, GitHub Actions CI, and the VS Code extension.',
      audited: '2026-11-29',
      fixed: '2026-11-30',
    },
  ];

  function resolveAuditMeta(item) {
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
    const searchEl = document.getElementById('audit-search');
    const verBtns = document.querySelectorAll('[data-audit-ver]');
    const sevBtns = document.querySelectorAll('[data-audit-sev]');
    const countEl = document.getElementById('audit-count');
    const toggleAllBtn = document.getElementById('audit-toggle-all');
    if (!listEl) return;

    const params = new URLSearchParams(window.location.search);
    let activeVer = params.get('ver') || 'all';
    let activeSev = params.get('sev') || 'all';
    let query = params.get('q') || '';
    let allExpanded = false;

    if (searchEl && query) searchEl.value = query;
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

    function render() {
      const q = query.trim().toLowerCase();
      const filtered = enriched.filter((item) => {
        const verOk = activeVer === 'all' || item.version === activeVer;
        const sevOk = activeSev === 'all' || item.severity === activeSev;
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
        return verOk && sevOk && qOk;
      });

      const activeGroups = AUDIT_GROUPS.filter((group) =>
        filtered.some((item) => item.version === group.version)
      );

      if (countEl) {
        countEl.textContent = `Showing ${filtered.length} of ${enriched.length} items across ${activeGroups.length} release${activeGroups.length === 1 ? '' : 's'}`;
      }

      if (!filtered.length) {
        listEl.innerHTML =
          '<div class="callout" style="margin-top:1rem;"><strong>No matching findings.</strong><span>Try clearing the search input or switching version/severity filters.</span></div>';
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
                    <p style="margin-top:0.45rem; font-family:var(--font-mono); font-size:0.76rem; color:var(--ink-subtle);">File: ${escapeHtml(item.file)}</p>
                  </div>
                  <div>
                    <h4>Resolution Applied</h4>
                    <p>${escapeHtml(item.fix)}</p>
                    <p style="margin-top:0.45rem; font-family:var(--font-mono); font-size:0.76rem; color:var(--ink-subtle);">Audited ${escapeHtml(item.audited)} · Fixed ${escapeHtml(item.fixed)}</p>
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

    verBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeVer = btn.getAttribute('data-audit-ver') || 'all';
        verBtns.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        render();
      });
    });

    sevBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeSev = btn.getAttribute('data-audit-sev') || 'all';
        sevBtns.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        render();
      });
    });

    render();
  }

  /* ========================================================================
     7. Contributing Page: Interactive PR Pre-Flight Checklist
     ======================================================================== */
  function initPrChecklist() {
    const checkboxes = document.querySelectorAll('[data-pr-check]');
    const progressText = document.getElementById('pr-check-progress');
    const progressFill = document.getElementById('pr-progress-fill');
    if (!checkboxes.length) return;

    function updateProgress() {
      const total = checkboxes.length;
      let checked = 0;
      checkboxes.forEach((box) => {
        const label = box.closest('.pr-check-label');
        if (box.checked) checked += 1;
        if (label) label.classList.toggle('is-checked', box.checked);
      });
      if (progressText) {
        progressText.textContent = checked === total ? `${checked} / ${total} ready to open PR` : `${checked} / ${total} ready`;
      }
      if (progressFill) {
        progressFill.style.width = `${Math.round((checked / total) * 100)}%`;
      }
    }

    checkboxes.forEach((box) => box.addEventListener('change', updateProgress));
    updateProgress();
  }

  const QUICKSTART_PATHS = {
    new: {
      badge: 'Fresh project',
      title: 'Scaffold a clean modular monolith from day one',
      desc: 'Best right after laravel new. Sets up Shared/ and Auth/, aliases or moves User, and leaves all 29 commands ready (including modulate:cache for production).',
      bullets: [
        'Run modulate:install to publish config/modulate.php and customizable stubs.',
        'Run modulate:init to create Shared/ and Auth/ modules (--dry-run previews first).',
        'Scaffold your first feature with modulate:make Course and cache providers with modulate:cache.',
      ],
      linkText: 'Try the interactive Scaffold Builder →',
      linkHref: 'architecture.html#scaffold-builder',
      filename: 'Terminal (new project)',
      code: `composer require hussiensulyman/modulate:^1.0
php artisan modulate:install
php artisan modulate:init --dry-run
php artisan modulate:init
php artisan modulate:make Course --add=dtos,actions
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
      code: `composer require hussiensulyman/modulate:^1.0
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
      filename: 'config/modulate.php + Terminal',
      code: `'path' => '../app-modules',
'namespace' => 'AppModules',
'contracts_folder' => 'Ports',
'table_ownership' => ['payments' => 'Payment'],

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
      if (codeEl) codeEl.textContent = data.code;
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => render(btn.getAttribute('data-quickstart-tab')));
    });

    render('new');
  }

  /* ========================================================================
     8. Releases Page: Upgrade Path Switcher & Filterable Changelog Timeline
     ======================================================================== */
  const UPGRADE_PATHS = {
    'v13-to-v14': {
      badge: 'Zero breaking changes',
      title: 'Upgrading from v1.3.x to v1.4.x',
      desc: 'Adds Laravel 13 & PHP 8.5/8.6 support, compiled provider caching (modulate:cache), single-pass streaming AST analysis, modern Laravel event tracking, hardened DX, and green Windows/actionlint CI.',
      bullets: [
        'Run php artisan modulate:cache in production (automatic on Laravel 11+ optimize) and modulate:clear to reset.',
        'Re-run modulate:check; newly detected auth()/Config::/table-alias/implicit-table violations can be baselined or pruned with --prune-baseline.',
        'modulate:doctor defaults to direct composer.json require packages (pass --all for transitive vendor deps).',
      ],
      filename: 'Upgrade to v1.4.1',
      code: `composer update hussiensulyman/modulate
php artisan modulate:cache
php artisan modulate:check --prune-baseline
php artisan modulate:health --no-resolve`,
    },
    'v12-to-v13': {
      badge: 'Zero breaking changes',
      title: 'Upgrading from v1.2.x to v1.3.0',
      desc: 'Fixes real-world custom path, custom namespace, symlink, table ownership, and health check issues uncovered in production Laravel 12 validation. Existing default App\\Modules apps continue working unchanged.',
      bullets: [
        'Optionally add table_ownership => [] to config/modulate.php for explicit DB::table() ownership checks.',
        'Run modulate:check --use-ast -v to confirm normalized root, namespace, and matched file counts.',
        'Missing custom paths and zero-match namespaces now fail loudly instead of silently passing.',
      ],
      filename: 'Upgrade to v1.3.0',
      code: `composer update hussiensulyman/modulate
php artisan modulate:check --use-ast -v
php artisan modulate:health`,
    },
    'v11-to-v12': {
      badge: 'Zero breaking changes',
      title: 'Upgrading from v1.1.x to v1.2.x',
      desc: 'Full Laravel 12 support across PHP 8.2, 8.3, and 8.4 alongside all 27 Artisan commands, Mermaid/SARIF exports, and governance controls. Existing config/modulate.php files remain backward compatible.',
      bullets: [
        'Optionally add allowed_dependencies => [] to config/modulate.php to enforce per-module allowlist rules.',
        'Run modulate:check --generate-baseline if an existing app has legacy circular contract dependencies you want to resolve incrementally.',
        'Run modulate:publish-stubs --force if you want to refresh published stubs in stubs/modulate/.',
      ],
      filename: 'Upgrade to v1.2.x',
      code: `composer update hussiensulyman/modulate
php artisan modulate:publish-stubs --force
php artisan modulate:check --use-ast --generate-baseline
php artisan modulate:graph --format=mermaid`,
    },
    'v03-to-v10': {
      badge: 'Stable API freeze',
      title: 'Upgrading from v0.3.x to v1.0.0',
      desc: 'v1.0.0 stabilizes all v0.x features for production with an API freeze commitment for v1.x. No breaking changes were introduced.',
      bullets: [
        'No config key renames or removals were introduced in config/modulate.php.',
        'Update your Composer constraint to hussiensulyman/modulate:^1.0.',
        'Verify your CI GitHub Action pin uses @v1.4.1 and run your test suite.',
      ],
      filename: 'Upgrade to v1.0.0',
      code: `composer require hussiensulyman/modulate:^1.0
php artisan modulate:health
php artisan modulate:check`,
    },
  };

  function initUpgradeGuide() {
    const buttons = document.querySelectorAll('[data-upgrade-path]');
    const badgeEl = document.getElementById('upgrade-badge');
    const titleEl = document.getElementById('upgrade-title');
    const descEl = document.getElementById('upgrade-desc');
    const bulletsEl = document.getElementById('upgrade-bullets');
    const fileEl = document.getElementById('upgrade-filename');
    const codeEl = document.getElementById('upgrade-code');
    if (!buttons.length || !titleEl) return;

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
      if (codeEl) codeEl.textContent = data.code;
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => render(btn.getAttribute('data-upgrade-path')));
    });

    render('v13-to-v14');
  }

  const RELEASES_DATA = [
    {
      version: 'v1.4.1',
      date: '2026-12-27',
      badge: { label: 'Latest', cls: 'tag-emerald' },
      entries: [
        { type: 'fix', text: 'Fixed GitHub Actions actionlint lookup by prepending $(go env GOPATH)/bin to $PATH in the Code Quality job (exit 127).' },
        { type: 'fix', text: 'Fixed Windows (PHP 8.4 / Laravel 13) CI job by running Composer/Pest steps under shell: bash with wildcard constraints (13.*, 11.*) and guarding the POSIX bash test in GitHubActionTest.' },
        { type: 'docs', text: 'Synced all Markdown docs and all 7 GitHub Pages pages for v1.4.x (29 commands, v1.3/v1.4 roadmap rows, H-01..H-12 audit cycle, restored v1.3.4 entry, cache_path & table_ownership config rows, and fixed audit.html typo).' },
        { type: 'feat', text: 'Added global Ctrl+K/Cmd+K Command Palette (<dialog>), system-aware zero-FOUC dark mode, URL deep-linking, copy buttons + toast, sticky section jump bars, Expand/Collapse All, Back-to-Top, and :focus-visible rings.' },
      ],
    },
    {
      version: 'v1.4.0',
      date: '2026-12-27',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'feat', text: 'Added Laravel 13 (^13.0 / Testbench ^11 / Symfony Finder ^8 / Pest ^4) and PHP 8.5 / 8.6 support plus Windows CI, composer validate --strict, and actionlint.' },
        { type: 'feat', text: 'Added modulate:cache and modulate:clear compiled provider manifest (bootstrap/cache/modulate.php) wired into Laravel 11+ optimizes() — 29 commands total.' },
        { type: 'perf', text: 'Introduced single-pass streaming ModuleScanPipeline (15 AST walks -> 1, O(largest file) AST heap memory) and static COMMANDS registry.' },
        { type: 'feat', text: 'Closed blind spots: auth(), Config::*, config([...]), SQL table aliases, Schema::table, DB::connection()->table(), fluent joins, implicit Eloquent tables + Str::plural, AST findMissingBindings, Contracts/ graph edges, Event::dispatch / ::dispatch / __invoke / union listeners, and ExtractCommand owned events & inbound consumers.' },
        { type: 'feat', text: 'Upgraded VS Code extension to v0.2.0 (multi-root, 400ms debounce, warnings squiggles, Quick Fix action, useAst default true, 8 unit tests) and added SECURITY.md, issue/PR templates, and dependabot.yml.' },
      ],
    },
    {
      version: 'v1.3.6',
      date: '2026-12-27',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'security', text: 'Hardened composite GitHub Action (env vars instead of ${{ inputs.* }} interpolation), escaped GraphCommand HTML JSON/DOM rendering against XSS, restricted MODULATE_CONFIG to .php outside storage/public/vendor/node_modules, and required VS Code Workspace Trust.' },
        { type: 'fix', text: 'Fixed GitHub Action bash -eo pipefail exit handling, Symfony Console list --raw grep matching, and zero-config default config-path with real bash execution tests.' },
        { type: 'fix', text: 'Prefixed generated web routes to avoid GET / collisions, wrapped web/api middleware groups in module-provider.stub, matched flat/http controller routes, and bound concrete repositories for --add=repositories.' },
        { type: 'fix', text: 'Fixed InitCommand Laravel 11/12/13 env(AUTH_MODEL) config replacement and Step 5/7 Controllers directory conflict; hardened Rename/Move with boundary-safe regex and rollback.' },
        { type: 'fix', text: 'Unified ListCommand folder-based contract discovery, added --no-ast and valid SARIF error notifications, and added .gitattributes export-ignore rules.' },
      ],
    },
    {
      version: 'v1.3.5',
      date: '2026-12-25',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'fix', text: 'Collapsed duplicate cross_module_db_query violations in ViolationScanner::deduplicateViolations() when the same file, line, and target already report direct_model_import or direct_service_import.' },
        { type: 'docs', text: 'Updated UPGRADING.md with v1.3.2/v1.3.3 notes and accurate patch behavior guidance, and corrected the v1.3.1/v1.3.2 Packagist changelog entry.' },
      ],
    },
    {
      version: 'v1.3.4',
      date: '2026-12-25',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'feat', text: 'Identified contracts strictly by folder across DependencyGraph, ModuleAnalyzer, and missing-binding checks so interfaces without an Interface suffix are tracked everywhere.' },
        { type: 'feat', text: 'Unified import rule IDs across regex and AST modes (direct_model_import, direct_service_import, cross_module_import).' },
        { type: 'perf', text: 'Added PhpFileParser cache so AST scanning and DependencyGraph parse each PHP file only once per run.' },
        { type: 'fix', text: 'Ran custom regex patterns additively alongside AST scanning with de-duplication by type|file|line|target.' },
        { type: 'fix', text: 'Renamed modulate:health Boot column to Provider (matching actual checks) and updated JSON output key to provider.' },
      ],
    },
    {
      version: 'v1.3.3',
      date: '2026-12-25',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'feat', text: 'Unified cross-module import rules in one shared predicate: Events and Shared non-Model/non-Service primitives are legal across both regex and AST scanners.' },
        { type: 'feat', text: 'Enabled AST scanning by default (config/modulate.php and composite action), added AST-fed DependencyGraph, baseline v2 keyed on type|file|target (v1 compatible), and real line/column reporting.' },
        { type: 'fix', text: 'Made modulate:init non-destructive with --force, automatic backups under storage/modulate-init-backup-<timestamp>/, and full User model migration.' },
        { type: 'fix', text: 'Fixed README YAML indentation (verified by DocumentationYamlTest), wired modulate:doctor exit codes (--strict for unknown), and hardened modulate:health with isolated route checks and error messages.' },
        { type: 'fix', text: 'Restricted MODULATE_CONFIG to files inside base_path() and computed ../ relative paths in CI/SARIF output when modules live outside base_path().' },
      ],
    },
    {
      version: 'v1.3.2',
      date: '2026-12-25',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'chore', text: 'Republished the verified green v1.3.1 commit (e780b6c) as v1.3.2 after removing the stale v1.3.1 Packagist entry created when the tag was moved post-crawl.' },
      ],
    },
    {
      version: 'v1.3.1',
      date: '2026-12-25',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'fix', text: 'Excluded non-production directories (Tests, Migrations, Resources) and *.blade.php templates from regex scanning, AST scanning, and ModuleAnalyzer dependency graphing via configurable modulate.exclude_paths.' },
        { type: 'fix', text: 'Changed check_on_optimize default to false in config/modulate.php and ModulateServiceProvider so architecture linting runs in CI rather than blocking php artisan optimize (opt in explicitly with true).' },
        { type: 'fix', text: 'Normalized --generate-baseline and heuristic_warnings file paths in modulate:check (table and --json) to repo-relative paths via ModuleContext::normalizePath().' },
        { type: 'fix', text: 'Skipped manual register()/boot() calls in modulate:health when a module service provider is already registered on the Laravel application.' },
        { type: 'docs', text: 'Added Pest regression tests for all four polish fixes and updated configuration docs for exclude_paths and check_on_optimize.' },
      ],
    },
    {
      version: 'v1.3.0',
      date: '2026-12-25',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'feat', text: 'Added centralized ModuleContext and ModuleReference resolver with realpath, .., Windows separator, and symlink normalization.' },
        { type: 'feat', text: 'Added TableOwnershipResolver and table_ownership config combining explicit config, model $table declarations, naming conventions, and non-blocking prefix warnings.' },
        { type: 'feat', text: 'Added verbose -v scan diagnostics plus loud failures on missing custom paths and zero-match module namespaces in modulate:check.' },
        { type: 'fix', text: 'Regex, AST, graph (ASCII/DOT/HTML/Mermaid), init, list, move, rename, delete, and provider auto-discovery now honor custom path, namespace, and contracts_folder.' },
        { type: 'fix', text: 'HealthCommand now uses a lazy scoped PSR-4 autoloader and never executes Blade templates or unrelated module PHP files.' },
        { type: 'docs', text: 'Added the interactive Start in 2 Minutes onboarding switcher on docs/index.html and documented all 8 production Laravel 12 audit fixes on docs/audit.html.' },
      ],
    },
    {
      version: 'v1.2.1',
      date: '2026-12-08',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'chore', text: 'Enriched composer.json and extensions/vscode-modulate/package.json metadata for Packagist and VS Code Marketplace indexing.' },
        { type: 'docs', text: 'Added PHPStan level 6 static analysis, Laravel Pint code formatting, and a dedicated Code Quality job to GitHub Actions alongside Actions v6.' },
        { type: 'fix', text: 'Removed emoji markers from CLI status output and markdown/HTML documentation for cleaner terminal and CI logs.' },
        { type: 'docs', text: 'Aligned roadmap milestones on docs/index.html so backward-compatible governance features appear under v1.2 and reserve v2.0 for breaking changes.' },
      ],
    },
    {
      version: 'v1.2.0',
      date: '2026-12-07',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'feat', text: 'Full Laravel 12 support verified in CI (PHP 8.2 / 8.3 / 8.4 x Laravel 10 / 11 / 12 + VS Code Extension).' },
        { type: 'feat', text: 'Added 9 granular module artifact generators: make-controller, make-model, make-dto, make-action, make-request, make-resource, make-policy, make-enum, and make-test.' },
        { type: 'feat', text: 'Added --format=mermaid output to modulate:graph and --format=sarif (SARIF 2.1.0) output to modulate:check and modulate:lint.' },
        { type: 'feat', text: 'Added circular dependency detection, declarative allowed_dependencies module policies, and violation baselines (--generate-baseline, --baseline, --no-baseline).' },
        { type: 'feat', text: 'Added configurable modulate.command and modulate.useAst runner settings to the VS Code extension for Sail, Docker Compose, and custom PHP binaries.' },
        { type: 'fix', text: 'Deterministic contract loading and temporary PSR-4 autoloading in modulate:health.' },
        { type: 'docs', text: 'Validated with 76 Pest tests (438 assertions) and 6 VS Code extension tests.' },
      ],
    },
    {
      version: 'v1.1.0',
      date: '2026-11-30',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'feat', text: 'Added modulate:publish-stubs command with --force flag to refresh stub templates after upgrades.' },
        { type: 'feat', text: 'Added --json output (with line, column, and fix hints), --ci GitHub Actions annotations, and MODULATE_CONFIG override to modulate:check and modulate:lint.' },
        { type: 'feat', text: 'Upgraded modulate:graph --format=html to a self-contained interactive SVG dependency graph with edge filtering and a module inspector.' },
        { type: 'feat', text: 'Scaffolded complete Shared/ infrastructure base classes (BaseDTO, Exceptions, Enums/Status, Http base classes) in modulate:init.' },
        { type: 'fix', text: 'Auto-bound ServiceInterface in modulate:make stubs and wired contracts_folder, controllers_structure, testing (native Pest + Dusk stubs), and e2e config options.' },
        { type: 'fix', text: 'Eliminated ViolationScanner false positives (Auth self-exemption, module-scoped config checks), added regex DB::table() detection, and honored custom namespaces.' },
        { type: 'fix', text: 'Guarded optional register()/boot() hooks in modulate:health, expanded rename/move/delete reference scanning, and resolved composer.json PSR-4 namespaces in modulate:move.' },
        { type: 'docs', text: 'Indexed all 15 documented packages in docs/compatibility.md for modulate:doctor, fixed broken links, and launched the 7-page GitHub Pages site.' },
        { type: 'docs', text: 'Added Laravel 12 (orchestra/testbench ^10.0) and VS Code extension lint/test jobs to .github/workflows/tests.yml.' },
      ],
    },
    {
      version: 'v1.0.0',
      date: '2026-05-02',
      badge: { label: 'Stable', cls: 'tag-emerald' },
      entries: [
        { type: 'feat', text: 'First stable production-ready release with v1.x API freeze commitment.' },
        { type: 'feat', text: 'Complete command suite for install, init, make, make-*, module management, health, graph, extract, and doctor.' },
        { type: 'feat', text: 'Auto-discovery of module ServiceProviders, regex + AST violation checking, reusable GitHub Action, and VS Code extension.' },
        { type: 'docs', text: 'Validated through 51 passing tests (236 assertions) and real-world Laravel project adoption.' },
      ],
    },
    {
      version: 'v0.3.1',
      date: '2026-05-02',
      badge: { label: 'Patch', cls: '' },
      entries: [
        { type: 'fix', text: 'Resolved Laravel 12 dependency constraint issue discovered during real-world project validation.' },
        { type: 'fix', text: 'Resolved modulate:doctor default compatibility file fallback lookup.' },
      ],
    },
    {
      version: 'v0.3.0',
      date: '2026-05-02',
      badge: { label: 'Minor', cls: '' },
      entries: [
        { type: 'feat', text: 'Added VS Code extension MVP in extensions/vscode-modulate/ for inline violation highlighting.' },
      ],
    },
    {
      version: 'v0.2.2',
      date: '2026-05-02',
      badge: { label: 'Patch', cls: '' },
      entries: [
        { type: 'feat', text: 'Added reusable composite GitHub Action (.github/actions/modulate-lint) for CI pipelines.' },
      ],
    },
    {
      version: 'v0.2.1',
      date: '2026-05-02',
      badge: { label: 'Patch', cls: '' },
      entries: [
        { type: 'feat', text: 'Added optional AST-based violation detection powered by nikic/php-parser with per-file regex fallback.' },
      ],
    },
    {
      version: 'v0.2.0',
      date: '2026-05-02',
      badge: { label: 'Minor', cls: '' },
      entries: [
        { type: 'feat', text: 'Implemented modulate:doctor third-party package compatibility scanner with YAML parsing and colored status tables.' },
      ],
    },
    {
      version: 'v0.1.0',
      date: '2026-05-01',
      badge: { label: 'Initial', cls: '' },
      entries: [
        { type: 'feat', text: 'Implemented modulate:install, modulate:init, modulate:make, sub-generators, module management, violation scanner, health, graph, and extract commands.' },
        { type: 'docs', text: 'Added multi-version PHP/Laravel GitHub Actions test workflow and Phase 1 Markdown documentation.' },
      ],
    },
  ];

  function initReleasesExplorer() {
    const container = document.getElementById('release-list');
    const buttons = document.querySelectorAll('[data-changelog-filter]');
    if (!container) return;

    let activeType = 'all';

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
      const html = RELEASES_DATA.map((rel) => {
        const visibleEntries = rel.entries.filter(matchesFilter);
        if (!visibleEntries.length) return '';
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

      container.innerHTML =
        html ||
        '<div class="callout" style="margin-top:1rem;"><strong>No entries for this filter.</strong><span>Switch back to All Changes to see every release.</span></div>';
    }

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        activeType = btn.getAttribute('data-changelog-filter') || 'all';
        buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
        render();
      });
    });

    render();
  }

  document.addEventListener('DOMContentLoaded', () => {
    initBoundaryExplorer();
    initRulesSwitcher();
    initScaffoldBuilder();
    initCommandsExplorer();
    initMigrationStepper();
    initExtractionToggle();
    initCompatMatrix();
    initCheckSimulator();
    initRoadmapFilter();
    initAuditReport();
    initPrChecklist();
    initQuickStart();
    initUpgradeGuide();
    initReleasesExplorer();
  });
})();
