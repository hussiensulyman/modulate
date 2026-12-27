/* Modulate Docs — Releases & Upgrade Guides Data (loaded only on releases.html) */
window.MODULATE_RELEASES = {
  upgradePaths: {
    'v14-to-v20': {
      badge: 'Major release (breaking)',
      title: 'Upgrading from v1.4.x to v2.0.0',
      desc: 'Drops PHP 8.2 & Laravel 10, enforces strict discovery and Shared sub-namespace allowlists, switches health checks to side-effect-free bound() by default, uses JSON compatibility registry, Tarjan SCC cycles, and PHPStan Level 8.',
      bullets: [
        'Upgrade runtime to PHP 8.3+ and Laravel 11, 12, or 13; require hussiensulyman/modulate:^2.0.',
        'Replace discovery=hybrid with auto or manual (invalid values throw InvalidArgumentException).',
        'Review infrastructure_allowed_namespaces if modules import Shared sub-namespaces outside DTOs/Enums/Exceptions/Traits/Http/Support/ValueObjects.',
        'Pass --resolve to modulate:health if you want constructor DI instantiation via make().',
      ],
      filename: 'Upgrade to v2.0.0',
      code: `composer require hussiensulyman/modulate:^2.0
php artisan modulate:publish-stubs --force
php artisan modulate:cache
php artisan modulate:check --prune-baseline
php artisan modulate:health --resolve`,
    },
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
  },
  releases: [
    {
      version: 'v2.0.0',
      date: '2026-12-27',
      badge: { label: 'Latest', cls: 'tag-emerald' },
      entries: [
        { type: 'breaking', text: 'Dropped PHP 8.2 & Laravel 10; requires PHP ^8.3 (tested to 8.6) and Laravel 11, 12, or 13.' },
        { type: 'breaking', text: 'Removed deprecated hybrid discovery mode (throws InvalidArgumentException on invalid values) and added strict infrastructure_allowed_namespaces allowlist for Shared.' },
        { type: 'breaking', text: 'Switched modulate:health to side-effect-free bound() checks by default (opt-in --resolve for make()) and switched modulate:doctor default registry to resources/compatibility.json.' },
        { type: 'feat', text: 'Upgraded cycle detection to Tarjan O(V+E) SCC with capped elementary cycles, added --include-violations to modulate:graph, and extracted resources/graph-template.html with zoom/pan/search.' },
        { type: 'quality', text: 'Upgraded PHPStan static analysis from Level 6 to Level 8 (0 errors).' },
      ],
    },
    {
      version: 'v1.4.1',
      date: '2026-12-27',
      badge: { label: 'Stable', cls: 'tag-cobalt' },
      entries: [
        { type: 'fix', text: 'Fixed GitHub Actions actionlint lookup by prepending $(go env GOPATH)/bin to $PATH, scoping actionlint to .github/workflows/*.yml, and fixing SC2155.' },
        { type: 'fix', text: 'Fixed Windows (PHP 8.4 / Laravel 13) CI job with shell: bash, wildcard constraints (13.*, 11.*), ext-fileinfo, and normalized Windows path separators in ModuleContext, DeleteCommand, RenameCommand, and MoveCommand.' },
        { type: 'fix', text: 'Fixed 1-second backup timestamp race in InitCommandTest (16 / 16 GitHub Actions CI jobs green).' },
        { type: 'docs', text: 'Overhauled all 7 documentation pages with Deep Petrol-Ink + Warm Porcelain UI, zero-dependency syntax highlighting, split JS data modules, responsive SVG/mobile cards, and generalized Order domain examples.' },
        { type: 'feat', text: 'Added global Ctrl+K/Cmd+K Command Palette (<dialog>), system-aware zero-FOUC dark mode, URL deep-linking, quick-copy commands, 4-scenario simulator, and Back-to-Top.' },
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
        { type: 'feat', text: 'Upgraded VS Code extension to v0.2.0 (multi-root, 400ms debounce, warning squiggles, Quick Fix action, useAst default true, 8 unit tests) and added SECURITY.md, issue/PR templates, and dependabot.yml.' },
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
  ],
};
