<div align="center">

# modulate

**The pragmatic middle ground between monolith spaghetti and microservices complexity.**

A Laravel package that scaffolds a clean modular monolith architecture — with enforced boundaries, self-contained modules, a built-in violation checker, and a natural extraction path to microservices when you actually need it.

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![Status: Stable](https://img.shields.io/badge/status-stable-brightgreen)](https://packagist.org/packages/hussiensulyman/modulate)
[![PHP: ^8.3](https://img.shields.io/badge/PHP-%5E8.3%20(tested%20to%208.6)-777BB4)](https://php.net)
[![Laravel: ^11|^12|^13](https://img.shields.io/badge/Laravel-%5E11%7C%5E12%7C%5E13-FF2D20)](https://laravel.com)
[![Packagist Version](https://img.shields.io/packagist/v/hussiensulyman/modulate)](https://packagist.org/packages/hussiensulyman/modulate)
[![Packagist Downloads](https://img.shields.io/packagist/dt/hussiensulyman/modulate)](https://packagist.org/packages/hussiensulyman/modulate)
[![Tests](https://github.com/hussiensulyman/modulate/actions/workflows/tests.yml/badge.svg)](https://github.com/hussiensulyman/modulate/actions/workflows/tests.yml)

</div>

---

## Why Modulate?

Every Laravel project eventually faces the same crossroads:

- **Stay monolithic** → controllers call models call models, no boundaries, refactoring becomes archaeology
- **Go microservices** → Kubernetes, Docker, service meshes, distributed tracing — for an app with 200 users

Modulate is the third option. Your app stays a single deployable unit, but internally it's divided into strict, self-contained modules that can be extracted into real microservices later — without rewriting everything.

```
app/
└── Modules/
    ├── Shared/          ← base classes, DTOs, exceptions, enums
    ├── Auth/            ← owns User model, authentication
    ├── Order/
    ├── Billing/
    └── Notification/
```

Each module owns its routes, models, migrations, services, events, and tests. Modules talk to each other only through published contracts and events. When a module needs to become its own service, you move the folder and swap the bindings. That's it.

---

## Requirements

- PHP 8.3+ (tested through PHP 8.6)
- Laravel 11, 12, or 13

---

## Installation

```bash
composer require hussiensulyman/modulate:^2.0
```

### New project

Run `modulate:init` immediately after creating a fresh Laravel project. It cleans up the default boilerplate and sets up the modular structure:

```bash
php artisan modulate:init
```

This will:

- Generate a `Shared/` module with base classes (DTOs, Exceptions, Traits, Enums, Http, Support)
- Generate an `Auth/` module with `User` model already inside
- Move `app/Models/User.php` to `Auth` module + keep a compatibility alias in `app/Models/`
- Update `config/auth.php` to reflect the new `User` location (with `--strict`)
- Replace root `routes/web.php` and `routes/api.php` with thin comment stubs
- Delete the now-empty `app/Http/Controllers/` folder
- Keep `app/Http/Middleware/` with a README explaining it is for global middleware only
- Add `.gitkeep` + README in any emptied folders

**Options:**

```bash
php artisan modulate:init --strict        # move User with no alias (clean, no backward compat)
php artisan modulate:init --skip=shared   # skip generating the Shared/ module
php artisan modulate:init --dry-run       # preview all changes without applying them
```

### Existing project

See [docs/migration-guide.md](docs/migration-guide.md) for a step-by-step incremental adoption guide.

Modulate also works out of the box with a custom root namespace and a custom module folder outside `app/` — for example, `'namespace' => 'AppModules'` and `'path' => '../app-modules'` in `config/modulate.php`. See [docs/guides.html](docs/guides.html) for the full configuration example.

---

## Quickstart

### Create a module

```bash
php artisan modulate:make Order
```

Generated structure:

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
│   └── E2E/
└── OrderServiceProvider.php
```

Plus a root-level `tests/E2E/` folder for cross-module journey tests (generated once on first `modulate:make`).

---

## Flags

### Preset flags

```bash
php artisan modulate:make Order --minimal    # bare bones, single routes.php, no Events/Listeners/Resources
php artisan modulate:make Order --api-only   # no web routes or Web/ controllers
```

### Granular control

```bash
# Add optional folders
php artisan modulate:make Order --add=repositories,actions,dtos,enums,policies

# Remove specific defaults
php artisan modulate:make Order --skip=events,listeners,e2e

# Add Dusk E2E stubs alongside default HTTP E2E stubs
php artisan modulate:make Order --add=dusk

# Combine freely
php artisan modulate:make Order --api-only --add=actions,dtos --skip=resources
```

### `--add` available values

| Value          | Generates                                                         |
| -------------- | ----------------------------------------------------------------- |
| `repositories` | `Repositories/` + `OrderRepositoryInterface.php` in `Contracts/`  |
| `actions`      | `Actions/` — single-responsibility action classes                 |
| `dtos`         | `DTOs/` — immutable `readonly` DTO classes                        |
| `enums`        | `Enums/`                                                          |
| `policies`     | `Policies/` + `OrderPolicy.php`                                   |
| `dusk`         | Dusk browser test stubs alongside HTTP E2E tests                  |

### `--skip` available values

`events`, `listeners`, `resources`, `requests`, `migrations`, `tests`, `e2e`

---

## All Commands

### Setup

```bash
php artisan modulate:install        # publish config and stubs
php artisan modulate:publish-stubs  # re-publish stubs only (after package upgrade)
php artisan modulate:init           # clean up Laravel boilerplate for a fresh project
php artisan modulate:cache          # compile discovered module providers into bootstrap/cache/modulate.php
php artisan modulate:clear          # clear the compiled module provider manifest
```

### Scaffolding

```bash
php artisan modulate:make {Name}
php artisan modulate:make-service {Module} {Name}
php artisan modulate:make-event {Module} {Name}
php artisan modulate:make-contract {Module} {Name}
php artisan modulate:make-migration {Module} {Name}
php artisan modulate:make-controller {Module} {Name} [--api|--web]
php artisan modulate:make-model {Module} {Name} [-m|--migration]
php artisan modulate:make-dto {Module} {Name}
php artisan modulate:make-action {Module} {Name}
php artisan modulate:make-request {Module} {Name}
php artisan modulate:make-resource {Module} {Name}
php artisan modulate:make-policy {Module} {Name}
php artisan modulate:make-enum {Module} {Name}
php artisan modulate:make-test {Module} {Name} [--unit|--feature|--e2e|--dusk]
```

### Module management

```bash
php artisan modulate:list
php artisan modulate:rename {OldName} {NewName} [--dry-run]
php artisan modulate:delete {Name} [--dry-run]
php artisan modulate:move {Name} {NewPath} [--dry-run]
```

### Health & integrity

```bash
php artisan modulate:health [--resolve]         # verify providers & bindings (opt-in make() with --resolve)
php artisan modulate:check                      # detect coupling, cycles & policy violations
php artisan modulate:check --use-ast            # run AST-powered deep static analysis (default)
php artisan modulate:check --no-ast             # force regex fallback mode
php artisan modulate:check --json               # machine-readable JSON output for IDE/tools
php artisan modulate:check --format=sarif       # SARIF 2.1.0 output for GitHub Code Scanning
php artisan modulate:check --generate-baseline  # freeze legacy violations in modulate-baseline.json
php artisan modulate:check --prune-baseline     # remove stale baseline entries
php artisan modulate:check --fail-on-stale-baseline  # fail CI on stale baseline entries
php artisan modulate:lint --ci                  # CI alias with GitHub Actions annotations
php artisan modulate:graph [--format=mermaid] [--include-violations]  # visualize dependency graph
php artisan modulate:doctor [--all] [--strict]  # audit direct (or all) Composer packages for compatibility
```

### CI with GitHub Actions

```yaml
name: Modulate Lint

on:
  pull_request:
  push:
    branches: [main, master]

jobs:
  modulate-lint:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          tools: composer:v2

      - name: Install dependencies
        run: composer install --prefer-dist --no-progress --no-interaction

      - name: Run Modulate lint
        uses: hussiensulyman/modulate/.github/actions/modulate-lint@v2.0.0
        with:
          working-directory: ./
          fail-on-violations: 'true'
```

The reusable action works the same whether `hussiensulyman/modulate` is installed from Packagist or via a Composer path repository, as long as dependencies are installed before running the action.

### Microservices

```bash
php artisan modulate:extract {Name}   # generate tailored extraction checklist
```

Use `php artisan modulate:doctor` to scan installed packages against known compatibility notes.

---

## The Three Rules

### 1. Modules never touch each other's internals

```php
// Avoid: direct cross-module model access
$order = \App\Modules\Order\Models\Order::find($id);

// Good: depend on a published contract
$order = app(OrderRepositoryInterface::class)->find($id);
```

### 2. Queries use contracts. Side effects use events.

```php
// Need data from another module → contract
$user = app(UserServiceInterface::class)->find($userId);

// Something happened → event
event(new SubscriptionActivated($userId, $planId));
```

### 3. Each module is self-contained

A module registers its own routes, migrations, and bindings through its `ServiceProvider`. No central wiring required.

---

## The Shared Module

`modulate:init` generates a `Shared/` module that provides base infrastructure for all other modules:

```
app/Modules/Shared/
├── DTOs/           ← abstract BaseDTO, other modules extend this
├── Exceptions/     ← AppException, ValidationException, NotFoundException
├── Traits/         ← shared traits across modules
├── Enums/          ← global enums: Status, Locale, Environment
├── Http/
│   ├── BaseController.php
│   ├── BaseRequest.php
│   └── BaseResource.php
└── Support/        ← helper classes, value objects
```

**Rule:** Shared contains no business logic, no routes, and no module-specific code — only infrastructure primitives.

**Cross-module coupling rule:** same-module references, `Contracts/`, `Events/`, and allowlisted sub-namespaces in `infrastructure_allowed_namespaces` (default: `DTOs`, `Enums`, `Exceptions`, `Traits`, `Http`, `Support`, `ValueObjects`) inside `infrastructure_modules` (default: `['Shared']`) are legal. Everything else (including `Shared/Actions`, `Shared/Models`, `Shared/Services`, and any internal class in other modules) is flagged identically by both regex and AST scanners.

---

## Coupling Violation Detection

```bash
php artisan modulate:check
```

Detects:

- Direct Model imports across module boundaries
- Direct Service class imports not going through a contract
- Cross-module DB queries hitting another module's tables
- Missing contract bindings in a module's ServiceProvider
- Facade usage bypassing contracts (e.g. `Auth::user()` in a non-Auth module)
- Direct access to another module's config keys

Runs automatically on `php artisan optimize` when enabled. Detection combines fast regex rules and AST analysis via `nikic/php-parser`.

---

## Third-Party Package Compatibility

Most Laravel packages work with Modulate without issues. The ones that generate code (Breeze, Jetstream, Filament) will place files in default Laravel locations — move them into the correct module afterward.

Packages that extend the `User` model (Sanctum, Spatie Permission, JWT) work fine as long as they reference the correct `User` class location. See [docs/compatibility.md](docs/compatibility.md) for a curated list of popular packages and their setup notes.

`modulate:doctor` is available and can be used in CI or locally to flag compatibility risks before deployment.

---

## VS Code Extension

A companion VS Code extension lives in [`extensions/vscode-modulate`](extensions/vscode-modulate). It runs `modulate:check --json` on PHP file save, surfaces inline diagnostics and quick-fix hints, and supports Laravel Sail, Docker Compose, or custom PHP binaries via the `modulate.command` and `modulate.useAst` settings.

---

## Versioning

Modulate follows [Semantic Versioning](https://semver.org). Breaking changes are always a major version bump and always come with an upgrade guide in [docs/UPGRADING.md](docs/UPGRADING.md).

---

## Further Reading

- [docs/architecture.md](docs/architecture.md) — philosophy, Ports & Adapters, bounded contexts
- [docs/commands.md](docs/commands.md) — full command reference
- [docs/migration-guide.md](docs/migration-guide.md) — adopting Modulate in an existing project
- [docs/microservices-extraction.md](docs/microservices-extraction.md) — extracting a module into a standalone service
- [docs/compatibility.md](docs/compatibility.md) — third-party package compatibility notes
- [docs/github-action.md](docs/github-action.md) — reusable `modulate:lint` GitHub Action and manual CI validation
- [docs/UPGRADING.md](docs/UPGRADING.md) — upgrade guides between major versions

---

## Contributing

See [docs/CONTRIBUTING.md](docs/CONTRIBUTING.md). Package compatibility entries in `docs/compatibility.md` are especially welcome as community contributions.

---

## License

Modulate is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
