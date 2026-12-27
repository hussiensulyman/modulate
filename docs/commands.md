# Commands Reference

Full reference for all Modulate artisan commands, organized by category.

---

## Setup

### `modulate:install`

Publishes config and stubs to your project. Run once after installation.

```bash
php artisan modulate:install
php artisan modulate:install --force   # overwrite existing config and stubs
```

Publishes (via the `modulate-install` tag; you can also publish individually with `--tag=modulate-config` or `--tag=modulate-stubs`):
- `config/modulate.php`
- `stubs/modulate/` — all stub files, fully editable

---

### `modulate:publish-stubs`

Re-publishes stubs only. Use after upgrading Modulate when new stubs are added.

```bash
php artisan modulate:publish-stubs
php artisan modulate:publish-stubs --force
```

---

### `modulate:cache`

Compiles discovered module service providers into `bootstrap/cache/modulate.php` (configurable via `modulate.cache_path`) to eliminate per-request filesystem scanning in production. Automatically hooked into `php artisan optimize` on Laravel 11+.

```bash
php artisan modulate:cache
```

---

### `modulate:clear`

Removes the compiled module service provider manifest file. Automatically hooked into `php artisan optimize:clear` on Laravel 11+.

```bash
php artisan modulate:clear
```

---

### `modulate:init`

Cleans up Laravel's default boilerplate and bootstraps the modular structure. Run once on a fresh Laravel project.

```bash
php artisan modulate:init
```

**What it does (in order):**

1. Generates `Shared/` module with base infrastructure classes
2. Generates `Auth/` module and migrates existing `app/Models/User.php` (preserving traits, relations, casts, and methods) or writes a default stub on a fresh project
3. Creates a compatibility alias in `app/Models/User.php` (or removes it and updates `config/auth.php` with `--strict`), backing up touched files under `storage/modulate-init-backup-<timestamp>/`
4. Skips existing `routes/web.php` and `routes/api.php` unless `--force` is passed (backing them up first when overwriting)
5. Deletes empty `app/Http/Controllers/` folder
6. Keeps `app/Http/Middleware/` — adds README explaining global-only rule
7. Adds `.gitkeep` + README in any emptied folders
8. Prints a summary of created, updated, backed-up, and skipped files

**Options:**

| Option | Effect |
|---|---|
| `--strict` | Removes legacy `app/Models/User.php` alias and updates `config/auth.php`. |
| `--skip=shared` | Skips generating the `Shared/` module |
| `--force` | Overwrites existing files after copying them into `storage/modulate-init-backup-<timestamp>/` |
| `--dry-run` | Shows every change without applying anything |

```bash
php artisan modulate:init --dry-run       # preview first (recommended)
php artisan modulate:init                 # apply
php artisan modulate:init --strict        # no User alias
php artisan modulate:init --skip=shared   # no Shared/ module
```

> Always run `--dry-run` on an existing project before applying.

---

## Scaffolding

### `modulate:make`

Scaffolds a complete new module.

```bash
php artisan modulate:make {Name}
```

**Preset flags:**

| Flag | Effect |
|---|---|
| `--minimal` | Bare minimum: no Events, Listeners, Resources. Single `routes.php` instead of web/api split. |
| `--api-only` | No `Controllers/Web/`, no `Routes/web.php`. |

**Granular flags:**

| Flag | Effect |
|---|---|
| `--add=x,y,z` | Add optional folders on top of defaults |
| `--skip=x,y,z` | Remove specific folders from defaults |

**`--add` values:**

| Value | Generates |
|---|---|
| `repositories` | `Repositories/` + `{Name}RepositoryInterface.php` |
| `actions` | `Actions/` |
| `dtos` | `DTOs/` — immutable `readonly` classes |
| `enums` | `Enums/` |
| `policies` | `Policies/` + `{Name}Policy.php` |
| `dusk` | Dusk browser test stubs in `Tests/E2E/` |

**`--skip` values:** `events`, `listeners`, `resources`, `requests`, `migrations`, `tests`, `e2e`

**Default generated structure:**

```
app/Modules/Order/
├── Contracts/
│   └── OrderServiceInterface.php
├── Controllers/
│   ├── Web/
│   └── Api/
├── Models/
├── Migrations/
├── Requests/
├── Resources/
├── Services/
│   └── OrderService.php
├── Events/
├── Listeners/
├── Routes/
│   ├── web.php
│   └── api.php
├── Tests/
│   ├── Unit/
│   ├── Feature/
│   └── E2E/                   ← HTTP-based E2E tests per module
└── OrderServiceProvider.php
```

On the **first** `modulate:make` in a project, a root-level `tests/E2E/` folder is also created for cross-module journey tests.

---

### `modulate:make-service`

Adds a Service class + Contract interface to an existing module.

```bash
php artisan modulate:make-service {Module} {Name}
```

```bash
php artisan modulate:make-service Order Fulfillment
# Modules/Order/Services/FulfillmentService.php
# Modules/Order/Contracts/FulfillmentServiceInterface.php
```

> Contracts are identified by folder (`Contracts/` or your configured `contracts_folder`). The `*Interface` suffix is a naming convention only — any PHP interface inside `Contracts/` (such as `PaymentGateway.php`) is tracked by `modulate:check`, `modulate:graph`, cycle detection, and `allowed_dependencies`.

---

### `modulate:make-event`

Adds an Event class + Listener to an existing module.

```bash
php artisan modulate:make-event {Module} {Name}
```

```bash
php artisan modulate:make-event Auth SubscriptionActivated
# Modules/Auth/Events/SubscriptionActivated.php
# Modules/Auth/Listeners/HandleSubscriptionActivated.php
```

> Name events in past tense — `SubscriptionActivated`, not `ActivateSubscription`.

---

### `modulate:make-contract`

Adds a Contract interface to an existing module without a concrete implementation.

```bash
php artisan modulate:make-contract {Module} {Name}
```

```bash
php artisan modulate:make-contract Order OrderRepository
# Modules/Order/Contracts/OrderRepositoryInterface.php
```

---

### `modulate:make-migration`

Creates a migration scoped to a module, placed inside the module's `Migrations/` folder.

```bash
php artisan modulate:make-migration {Module} {Name}
```

```bash
php artisan modulate:make-migration Order create_orders_table
# Modules/Order/Migrations/2026_12_27_000000_create_orders_table.php

php artisan modulate:make-migration Order add_shipped_at_to_orders
# Modules/Order/Migrations/2026_12_27_000001_add_shipped_at_to_orders.php
```

---

### Granular Module Artifact Generators

Generate individual classes inside an existing module without manual boilerplate. All `modulate:make-*` generators validate PHP reserved keywords and refuse to overwrite existing files unless `--force` (`-f`) is passed:

```bash
php artisan modulate:make-controller Order OrderItem --api    # respects controllers_structure (split/flat/http)
php artisan modulate:make-model Order OrderItem --migration   # generates Model + optional module migration
php artisan modulate:make-dto Order OrderData                 # immutable readonly DTO
php artisan modulate:make-action Order PlaceOrder             # single-responsibility Action
php artisan modulate:make-request Order StoreOrder            # FormRequest (auto-appends Request)
php artisan modulate:make-resource Order OrderItem            # JsonResource (auto-appends Resource)
php artisan modulate:make-policy Order OrderItem              # Policy (auto-appends Policy)
php artisan modulate:make-enum Order OrderStatus              # PHP backed Enum
php artisan modulate:make-test Order Checkout --unit          # --unit | --feature | --e2e | --dusk (Pest or PHPUnit)
```

---

## Module Management

### `modulate:list`

Lists all registered modules, their contracts, and load status.

```bash
php artisan modulate:list
```

```
┌─────────────┬──────────────────────────────────────┬────────────┐
│ Module      │ Contracts                            │ Status     │
├─────────────┼──────────────────────────────────────┼────────────┤
│ Shared      │ —                                    │ ✓ Loaded   │
├─────────────┼──────────────────────────────────────┼────────────┤
│ Auth        │ UserServiceInterface                 │ ✓ Loaded   │
│             │ UserSubscriptionInterface            │            │
├─────────────┼──────────────────────────────────────┼────────────┤
│ Order       │ OrderServiceInterface                │ ✓ Loaded   │
│             │ FulfillmentServiceInterface          │            │
└─────────────┴──────────────────────────────────────┴────────────┘
```

---

### `modulate:rename`

Renames a module — updates the folder, all internal namespaces, and all cross-module imports.

```bash
php artisan modulate:rename Order Fulfillment --dry-run   # always preview first
php artisan modulate:rename Order Fulfillment
```

`--dry-run` shows every file that would be touched and every namespace that would change before anything is written to disk.

---

### `modulate:delete`

Deletes a module and warns about broken dependencies in other modules.

```bash
php artisan modulate:delete Order --dry-run   # always preview first
php artisan modulate:delete Order             # prompts for confirmation
```

`--dry-run` output lists every file that would be deleted and every cross-module import or listener that would break.

---

### `modulate:move`

Moves a module to a different base path. Updates all namespaces and imports.

```bash
php artisan modulate:move Order src/Modules/Order --dry-run
php artisan modulate:move Order src/Modules/Order
```

---

## Health & Integrity

### `modulate:health`

Verifies each module's provider, contract bindings, routes, migrations, and tests. Does not call `boot()` (Laravel boots registered module providers during application startup).

```bash
php artisan modulate:health
php artisan modulate:health --resolve  # instantiate bound contracts via make() to verify constructor DI
php artisan modulate:health --json
```

Table columns and checks per module:
- `Provider` — provider file and class exist
- `Bindings` — all contract interfaces in `Contracts/` are referenced in the provider and resolve from the container
- `Routes` — route files exist (unless infrastructure module or `module_routes=false`) and load cleanly on an isolated throwaway router
- `Migrations` — `Migrations/` directory exists (unless infrastructure module or `module_migrations=false`)
- `Tests` — `Tests/` directory exists (unless infrastructure module or `module_tests=false`)

```
  Module   Provider  Bindings  Routes  Migrations  Tests  Status
  Shared   ✓         ✓         —       —           —      ✓
  Auth     ✓         ✓         ✓       ✓           ✓      ✓
  Billing  ✓         ✗         ✓       ✓           ✓      ✗
  [Billing] Missing binding reference for InvoiceServiceInterface in BillingServiceProvider.
```

---

### `modulate:check` / `modulate:lint`

Scans all modules for architectural violations. `modulate:lint` is an identical alias for CI pipelines.

```bash
php artisan modulate:check
php artisan modulate:check --use-ast             # force AST scanning with nikic/php-parser
php artisan modulate:check --json                # emit JSON payload with line, column, and fix hints
php artisan modulate:check --format=sarif        # emit SARIF 2.1.0 for GitHub Code Scanning
php artisan modulate:check --generate-baseline   # freeze legacy violations in modulate-baseline.json
php artisan modulate:lint --ci                   # CI mode with GitHub Actions ::error annotations
```

**Options:**

| Option | Effect |
|---|---|
| `--use-ast` | Enable AST scanning via `nikic/php-parser` (default: `true`) |
| `--no-ast` | Disable AST scanning and force regex fallback mode |
| `--json` | Shorthand for `--format=json`: output `{"violations":[...]}` with `file`, `line`, `column`, `type`, `message`, and `fix` fields |
| `--format=` | Output format: `table` (default), `json`, or `sarif` (SARIF 2.1.0 with `partialFingerprints` and valid JSON error notifications) |
| `--ci` | CI-friendly mode that emits GitHub Actions `::error` workflow annotations alongside the table |
| `--generate-baseline` | Write current violations into `modulate-baseline.json` (or `--baseline=` path) so gradual legacy migrations block only new violations |
| `--prune-baseline` | Remove stale entries from the baseline file that no longer match any violation |
| `--fail-on-stale-baseline` | Exit non-zero if the baseline file contains stale entries |
| `--baseline=` | Custom path to a baseline JSON file (auto-loads `modulate-baseline.json` if present) |
| `--no-baseline` | Ignore any existing baseline file for the current run |

You can also point `MODULATE_CONFIG=/path/to/modulate.php` to override configuration at runtime (used by the GitHub Action).

**Detects:**

| Violation | Example |
|---|---|
| Direct Model import across modules | `Billing` importing `Order\Models\Order` |
| Direct Service import not through contract | `Billing` importing `OrderService` directly |
| Cross-module DB query | `Billing` querying `orders` table directly |
| Missing contract binding | `OrderServiceInterface` declared but not bound |
| Facade bypassing contract | `Auth::user()` called inside `Order` module |
| Cross-module config access | `config('order.*')` read from `Billing` |
| Circular dependency | `Alpha -> Beta -> Alpha` cycle across contracts |
| Disallowed dependency | Dependency violating `allowed_dependencies` policy in `config/modulate.php` |

Detection combines **regex scanning** and AST analysis via `nikic/php-parser` for higher accuracy.

Runs automatically on `php artisan optimize` only when you explicitly opt in with `'check_on_optimize' => true` in `config/modulate.php` (defaults to `false`; requires Laravel 11+; on Laravel 10, run `php artisan modulate:check` explicitly in your CI or deploy script).

---

### `modulate:doctor`

Scans installed Composer packages against `docs/compatibility.md` and flags packages that need setup or are unknown.

```bash
php artisan modulate:doctor
php artisan modulate:doctor --json
php artisan modulate:doctor --compatibility=docs/compatibility.md
php artisan modulate:doctor --installed=laravel/sanctum --installed=laravel/breeze
```

**Options:**

| Option | Effect |
|---|---|
| `--compatibility=` | Custom path to a compatibility JSON or Markdown file (defaults to project/bundled `resources/compatibility.json`) |
| `--installed=*` | Override detected Composer packages with one or more explicit package names |
| `--all` | Scan all transitive Composer packages instead of direct `composer.json` `require` dependencies |
| `--strict` | Fail with exit code `1` when unknown packages are detected (by default, `needs-setup` exits `1` and `unknown` warns) |
| `--json` | Emit machine-readable JSON results for CI pipelines with matching exit code |

---

### `modulate:graph`

Outputs a visual dependency graph of all modules.

```bash
php artisan modulate:graph                  # ASCII (default)
php artisan modulate:graph --format=dot     # Graphviz .dot file
php artisan modulate:graph --format=html    # interactive SVG HTML page
php artisan modulate:graph --format=mermaid # GitHub-embeddable Mermaid flowchart
```

ASCII example:

```
Module Dependency Graph
═══════════════════════════════════════════
Order
  depends on (contracts):
    ← Auth        via UserServiceInterface
  listens to (events):
    ← Auth        SubscriptionActivated

Billing
  depends on (contracts):
    ← Auth        via UserServiceInterface
    ← Order       via OrderServiceInterface
  fires (events):
    → Notification  PaymentCompleted
═══════════════════════════════════════════
```

---

## Microservices

### `modulate:extract`

Analyzes a module and generates a tailored microservices extraction checklist based on its actual contracts, events, and dependencies.

```bash
php artisan modulate:extract Order
```

```
Microservices Extraction Checklist — Order Module
════════════════════════════════════════════════════

Contracts this module exposes (need HTTP/gRPC endpoints):
  [ ] OrderServiceInterface::find(int $id): OrderDTO
        → GET /api/orders/{id}
  [ ] OrderServiceInterface::enablePriorityForUser(int $userId): void
        → POST /api/users/{userId}/enable-priority

Contracts this module depends on (need HTTP clients):
  [ ] UserServiceInterface (from Auth)
        → Replace binding with AuthServiceHttpClient

Events this module fires (need message broker publishing):
  [ ] OrderPlaced → topic: order.placed

Events this module listens to (need broker consumers):
  [ ] SubscriptionActivated (from Auth)

Migrations to move:
  [ ] Modules/Order/Migrations/ → order-service/database/migrations/

Foreign keys to remove:
  [ ] orders.user_id → users.id (enforce at app level instead)

Tests to verify:
  [ ] Tests/Unit/    (12 tests)
  [ ] Tests/Feature/ (8 tests)
  [ ] Tests/E2E/     (3 tests)
════════════════════════════════════════════════════
```

`modulate:doctor` is available and scans your installed packages against known compatibility guidance.

---

## Config Reference

```php
// config/modulate.php

return [

    // Path to modules directory, relative to app/
    'path' => 'Modules',

    // Base namespace for all modules
    'namespace' => 'App\\Modules',

    // 'auto'   — scan modules path and register all providers
    // 'manual' — only register providers listed below
    // All modes always register providers listed in 'providers' (invalid values throw InvalidArgumentException)
    'discovery' => 'auto',

    // Optional path to compiled provider manifest written by `php artisan modulate:cache`.
    // Defaults to bootstrap/cache/modulate.php when null.
    'cache_path' => null,

    'providers' => [
        // \App\Modules\Legacy\LegacyServiceProvider::class,
    ],

    // Contracts folder name inside each module
    'contracts_folder' => 'Contracts',

    // 'split' — Controllers/Web/ + Controllers/Api/ (default)
    // 'flat'  — Controllers/ with no subfolders
    // 'http'  — Http/Controllers/ (default Laravel style)
    'controllers_structure' => 'split',

    // 'pest'    — generate Pest test stubs
    // 'phpunit' — generate PHPUnit test stubs
    'testing' => 'pest',

    // Generate E2E test folders by default
    'e2e' => true,

    // Warn on coupling violations.
    // Can also be an array to register custom regex rules:
    // ['enabled' => true, 'custom_rules' => ['no_dd' => '/\bdd\s*\(/']]
    'check_violations' => true,

    // Directories excluded from violation scanning and dependency graphing (e.g. tests, migrations, views)
    'exclude_paths' => ['Tests', 'Migrations', 'Resources'],

    // Enable AST-based scanning (requires nikic/php-parser)
    'use_ast' => true,

    // Architecture linting belongs in CI by default. Set to true to opt in to
    // running modulate:check during php artisan optimize (Laravel 11+ only).
    'check_on_optimize' => false,

    // Optional module dependency allowlist matrix.
    // Modules listed here may only depend on modules in their allowlist.
    // Example: ['Shared' => [], 'Auth' => ['Shared'], 'Order' => ['Shared', 'Auth']]
    'allowed_dependencies' => [],

    // Optional explicit database table ownership map for DB::table() checks.
    // Overrides model $table inspection and naming convention heuristics.
    'table_ownership' => [],

    // Infrastructure modules exempt from Routes/, Migrations/, and Tests/ requirements in modulate:health.
    'infrastructure_modules' => ['Shared'],

    // Sub-namespaces inside infrastructure modules that other modules may import directly.
    'infrastructure_allowed_namespaces' => [
        'DTOs', 'Enums', 'Exceptions', 'Traits', 'Http', 'Support', 'ValueObjects',
    ],

    // Health check directory requirements for non-infrastructure modules.
    'module_migrations' => true,
    'module_routes' => true,
    'module_tests' => true,

];
```
