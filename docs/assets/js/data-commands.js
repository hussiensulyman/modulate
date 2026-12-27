/* Modulate Docs — Commands Reference Data (loaded only on commands.html) */
window.MODULATE_COMMANDS = [
  {
    name: 'modulate:cache',
    category: 'setup',
    signature: 'php artisan modulate:cache',
    summary: 'Compiles discovered module service providers into bootstrap/cache/modulate.php to eliminate per-request filesystem scanning.',
    flags: [],
    output: 'INFO  Cached 12 module provider(s) to [bootstrap/cache/modulate.php].',
  },
  {
    name: 'modulate:clear',
    category: 'setup',
    signature: 'php artisan modulate:clear',
    summary: 'Removes the compiled module service provider manifest file.',
    flags: [],
    output: 'INFO  Cleared module provider cache [bootstrap/cache/modulate.php].',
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
      "--strict : Deletes legacy app/Models/User.php alias and updates config/auth.php (including env('AUTH_MODEL', ...)).",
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
    output: '  INFO  Module [Order] scaffolded successfully.',
  },
  {
    name: 'modulate:make-service',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-service {module} {name} [--force|-f]',
    summary: 'Generates a concrete {Name}Service class and matching {Name}ServiceInterface contract inside an existing module (with suffix normalization, keyword validation, and binding reminder).',
    flags: [
      '{module} : Existing module name (StudlyCase normalized).',
      '{name} : Base service name (e.g. Fulfillment or FulfillmentService creates FulfillmentService + FulfillmentServiceInterface).',
      '--force, -f : Overwrite existing files if present.',
    ],
    output: '  INFO  Service [FulfillmentService] generated in module [Order].',
  },
  {
    name: 'modulate:make-event',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-event {module} {name} [--force|-f]',
    summary: 'Generates a domain event in Events/ and its matching Handle{Event} listener in Listeners/ (validates PHP reserved keywords).',
    flags: [
      '{module} : Existing module name.',
      '{name} : Past-tense event class name (e.g. OrderPlaced).',
      '--force, -f : Overwrite existing files if present.',
    ],
    output: '  INFO  Event [OrderPlaced] and listener [HandleOrderPlaced] generated.',
  },
  {
    name: 'modulate:make-contract',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-contract {module} {name} [--force|-f]',
    summary: 'Creates a standalone Contract interface inside a module Contracts/ directory (auto-appends Interface suffix; validates PHP reserved keywords).',
    flags: [
      '{module} : Existing module name.',
      '{name} : Interface base name (e.g. OrderRepository -> OrderRepositoryInterface).',
      '--force, -f : Overwrite existing file if present.',
    ],
    output: '  INFO  Contract [OrderRepositoryInterface] generated in module [Order].',
  },
  {
    name: 'modulate:make-migration',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-migration {module} {name}',
    summary: 'Generates a timestamped Laravel migration scoped inside app/Modules/{Module}/Migrations/.',
    flags: [
      '{module} : Existing module name.',
      '{name} : Migration snake_case name (e.g. create_orders_table).',
    ],
    output: '  INFO  Migration [2026_12_27_120000_create_orders_table.php] generated in module [Order].',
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
    output: '  INFO  Controller [OrderItemController] generated in module [Order].',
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
    output: `  INFO  Model [OrderItem] generated in module [Order].
  INFO  Migration [2026_12_27_120000_create_order_items_table.php] generated in module [Order].`,
  },
  {
    name: 'modulate:make-dto',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-dto {module} {name} [--force|-f]',
    summary: 'Generates an immutable PHP 8.2+ readonly DTO class inside a module DTOs/ directory (refuses overwrite without --force).',
    flags: [
      '{module} : Existing module name.',
      '{name} : DTO class name (e.g. OrderData).',
      '--force, -f : Overwrite existing file if present.',
    ],
    output: '  INFO  DTO [OrderData] generated in module [Order].',
  },
  {
    name: 'modulate:make-action',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-action {module} {name} [--force|-f]',
    summary: 'Generates a single-responsibility Action class inside a module Actions/ directory (refuses overwrite without --force).',
    flags: [
      '{module} : Existing module name.',
      '{name} : Action class name (e.g. PlaceOrder).',
      '--force, -f : Overwrite existing file if present.',
    ],
    output: '  INFO  Action [PlaceOrder] generated in module [Order].',
  },
  {
    name: 'modulate:make-request',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-request {module} {name} [--force|-f]',
    summary: 'Generates a Laravel FormRequest inside Requests/ (auto-appends Request suffix; refuses overwrite without --force).',
    flags: [
      '{module} : Existing module name.',
      '{name} : Request base name (e.g. StoreOrder -> StoreOrderRequest).',
      '--force, -f : Overwrite existing file if present.',
    ],
    output: '  INFO  Request [StoreOrderRequest] generated in module [Order].',
  },
  {
    name: 'modulate:make-resource',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-resource {module} {name} [--force|-f]',
    summary: 'Generates an API JsonResource inside Resources/ (auto-appends Resource suffix; refuses overwrite without --force).',
    flags: [
      '{module} : Existing module name.',
      '{name} : Resource base name (e.g. OrderItem -> OrderItemResource).',
      '--force, -f : Overwrite existing file if present.',
    ],
    output: '  INFO  Resource [OrderItemResource] generated in module [Order].',
  },
  {
    name: 'modulate:make-policy',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-policy {module} {name} [--force|-f]',
    summary: 'Generates an authorization Policy class inside Policies/ (auto-appends Policy suffix; refuses overwrite without --force).',
    flags: [
      '{module} : Existing module name.',
      '{name} : Policy base name (e.g. OrderItem -> OrderItemPolicy).',
      '--force, -f : Overwrite existing file if present.',
    ],
    output: '  INFO  Policy [OrderItemPolicy] generated in module [Order].',
  },
  {
    name: 'modulate:make-enum',
    category: 'scaffolding',
    signature: 'php artisan modulate:make-enum {module} {name} [--force|-f]',
    summary: 'Generates a PHP backed Enum inside a module Enums/ directory (refuses overwrite without --force).',
    flags: [
      '{module} : Existing module name.',
      '{name} : Enum name (e.g. OrderStatus).',
      '--force, -f : Overwrite existing file if present.',
    ],
    output: '  INFO  Enum [OrderStatus] generated in module [Order].',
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
    output: '  INFO  Test [CheckoutTest] generated in module [Order] (Unit).',
  },
  {
    name: 'modulate:list',
    category: 'management',
    signature: 'php artisan modulate:list',
    summary: 'Displays a table of discovered modules, all contracts inside Contracts/ (folder-based, not limited to *Interface suffix), and ServiceProvider load status.',
    flags: [
      'Statuses: Loaded, Configured, Present, or Provider missing.',
    ],
    output: `+--------+-----------------------+--------+
| Module | Contracts             | Status |
+--------+-----------------------+--------+
| Auth   | UserServiceInterface  | Loaded |
| Order  | OrderServiceInterface | Loaded |
| Shared |  -                    | Loaded |
+--------+-----------------------+--------+`,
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
- app/Modules/Order/OrderServiceProvider.php
- app/Modules/Billing/Services/CheckoutService.php
  INFO  Module [Order] renamed to [Fulfillment].`,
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
- app/Modules/Order

  WARN  Potential broken dependencies detected:
- app/Modules/Billing/Services/CheckoutService.php:7 use App\\Modules\\Order\\Contracts\\OrderServiceInterface;`,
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
- move app/Modules/Order -> packages/Order
  INFO  Module [Order] moved to [packages/Order].`,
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
    output: `+---------------------+-------------------------------------------+------+--------------------------------------------+
| Type                | File                                      | Line | Message                                    |
+---------------------+-------------------------------------------+------+--------------------------------------------+
| direct_model_import | app/Modules/Billing/Services/Pay.php      | 8    | Direct model import detected from Order.   |
| circular_dependency | app/Modules/Alpha/AlphaServiceProvider    | 1    | Circular module dependency: Alpha -> Beta. |
+---------------------+-------------------------------------------+------+--------------------------------------------+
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
    output: '  INFO  No violations detected.',
  },
  {
    name: 'modulate:health',
    category: 'integrity',
    signature: 'php artisan modulate:health [--resolve] [--json]',
    summary: 'Verifies each module provider, contract bindings via side-effect-free bound() (opt-in --resolve for make()), isolated routes, migrations, and tests without calling boot().',
    flags: [
      '--resolve : Instantiate bound contracts via make() to verify constructor DI (default is side-effect-free bound()).',
      '--json : Machine-readable JSON output using provider/bindings/routes/migrations/tests keys.',
      'Exits with code 1 if any module fails Provider, Bindings, Routes, Migrations, or Tests checks.',
    ],
    output: `+--------+----------+----------+--------+------------+-------+--------+
| Module | Provider | Bindings | Routes | Migrations | Tests | Status |
+--------+----------+----------+--------+------------+-------+--------+
| Shared | ✓        | ✓        | —      | —          | —     | ✓      |
| Auth   | ✓        | ✓        | ✓      | ✓          | ✓     | ✓      |
| Order  | ✓        | ✓        | ✓      | ✓          | ✓     | ✓      |
+--------+----------+----------+--------+------------+-------+--------+
  INFO  All modules passed health checks.`,
  },
  {
    name: 'modulate:graph',
    category: 'integrity',
    signature: 'php artisan modulate:graph [--format=ascii|dot|html|mermaid] [--include-violations]',
    summary: 'Analyzes cross-module Contracts/ edges, modern Laravel events, Tarjan O(V+E) SCC cycles, and optional violation edges, exporting to four formats.',
    flags: [
      '--format=ascii : Default terminal text graph (includes Tarjan SCC cycle warnings).',
      '--format=dot : Graphviz DOT digraph output (pipe into dot -Tsvg).',
      '--format=html : XSS-safe interactive SVG graph (resources/graph-template.html) with wheel zoom, drag-pan, module search, and cycle highlighting.',
      '--format=mermaid : GitHub-embeddable Mermaid flowchart LR markup for PRs and READMEs.',
      '--include-violations : Overlay illegal cross-module import edges on the graph.',
    ],
    output: `Module Dependency Graph
===========================================
Billing
  depends on (contracts):
    <- Auth via UserServiceInterface
    <- Order via OrderServiceInterface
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
    output: `Microservices Extraction Checklist - Order Module
============================================================
Contracts this module exposes (need HTTP/gRPC endpoints):
  [ ] OrderServiceInterface::find(int $id): OrderDTO
      -> GET /api/orders/{id}
Contracts this module depends on (need HTTP clients):
  [ ] UserServiceInterface (from Auth)
      -> Replace binding with UserServiceHttpClient`,
  },
  {
    name: 'modulate:doctor',
    category: 'microservices',
    signature: 'php artisan modulate:doctor [--compatibility=] [--installed=] [--all] [--strict] [--json]',
    summary: 'Cross-references direct composer.json require packages (or all transitive packages with --all) against resources/compatibility.json (or custom Markdown) and exits 1 on needs-setup.',
    flags: [
      '--compatibility= : Custom path to a compatibility JSON or Markdown file.',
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
