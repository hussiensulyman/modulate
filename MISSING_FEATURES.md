# Modulate — Missing Features, Code-vs-Docs Gaps & Audit Report

This document is a complete line-by-line audit of `hussiensulyman/modulate` (`v1.0.0`), comparing all Markdown documentation (`README.md`, `docs/*.md`, `extensions/vscode-modulate/README.md`) against the actual PHP/TypeScript implementation (`src/`, `config/`, `stubs/`, `extensions/`, `.github/`).

---

## Executive Summary

| Category | Count | Highest-Priority Examples |
| --- | --- | --- |
| **Documented features missing or broken in code** | 12 | `modulate:publish-stubs` missing, `modulate:check --json` missing (breaks VS Code extension), 3 config keys ignored (`contracts_folder`, `controllers_structure`, `testing`), freshly scaffolded modules fail `modulate:check` & `modulate:health` |
| **Implemented code features missing or outdated in docs** | 8 | `modulate:doctor` flags undocumented, `--use-ast` / `--ci` undocumented, custom `check_violations` array undocumented, VS Code extension absent from `README.md`, broken doc links |
| **CI & repository hygiene gaps** | 4 | Laravel 12 missing from CI test matrix, orphaned `src/Stubs/` directory, `docs/compatibility.md` only indexes 5 of 15+ packages for `modulate:doctor` |
| **Roadmap features missing from both docs & code** | 7 | Per-artifact generators (`make-controller`, `make-model`, `make-dto`, `make-action`, `make-test`), true interactive HTML graph, GitHub Actions annotations |

---

## 1. Documented Features Missing or Broken in Code

### 1.1 `modulate:publish-stubs` command does not exist
- **Documented in:** `README.md:177`, `docs/commands.md:23-29`
- **Actual code:** `src/Commands/` contains 17 commands and has **no** `PublishStubsCommand.php`.
- **Current workaround:** `php artisan vendor:publish --tag=modulate-stubs --force` (registered in `src/ModulateServiceProvider.php:32-34`).
- **Recommended fix:** Add `src/Commands/PublishStubsCommand.php` wrapping `vendor:publish --tag=modulate-stubs` (with `--force`), or replace mentions in docs with the `vendor:publish` command.

### 1.2 `modulate:check --json` flag is missing (breaks VS Code extension)
- **Documented / relied on in:** `extensions/vscode-modulate/README.md:7-8`, `extensions/vscode-modulate/src/extension.ts:115` (`php artisan modulate:check --json`), `extensions/vscode-modulate/src/diagnostics.ts:3-10` (expects `type`, `file`, `line`, `column`, `message`, optional `fix`).
- **Actual code:** `src/Commands/CheckCommand.php:12` only declares `{--ci}` and `{--use-ast}`. Passing `--json` causes Symfony Console to throw `The "--json" option does not exist.` Additionally, `ViolationScanner` and `AstViolationScanner` do not populate `column` or `fix` fields.
- **Recommended fix:** Add `{--json : Output violations as JSON}` to `CheckCommand` and `LintCommand`, emit `{"violations": [...]}` with `file`, `line`, `column`, `type`, `message`, and `fix` suggestions.

### 1.3 Three `config/modulate.php` keys are declared & documented but never read in `src/`
1. **`contracts_folder`** (`config/modulate.php:21`, `docs/commands.md:422`)
   - Hardcoded to `/Contracts` and `\\Contracts\\` across `MakeCommand`, `MakeContractCommand`, `MakeServiceCommand`, `ListCommand`, `HealthCommand`, `ModuleAnalyzer`, `ViolationScanner`, and `AstViolationScanner`.
2. **`controllers_structure`** (`'split' | 'flat' | 'http'`, `config/modulate.php:26`, `docs/commands.md:427`)
   - `src/Commands/MakeCommand.php:118-130` always writes to `Controllers/Web/` and `Controllers/Api/` regardless of config.
3. **`testing`** (`'pest' | 'phpunit'`, `config/modulate.php:30`, `docs/commands.md:431`)
   - `MakeCommand` ignores `config('modulate.testing')` and always writes PHPUnit `TestCase` classes (`stubs/modulate/make/test-*.stub`), even though the default config value is `'pest'`. Furthermore, `stubs/modulate/make/test-dusk.stub` extends `PHPUnit\Framework\TestCase` instead of `Laravel\Dusk\DuskTestCase`.

### 1.4 Freshly scaffolded `modulate:make` modules fail `modulate:check` and `modulate:health` immediately
- **Files:** `stubs/modulate/make/service.stub`, `stubs/modulate/make/module-provider.stub`, `src/Support/ViolationScanner.php:278-333`, `src/Commands/HealthCommand.php:95-114`
- **Problem:**
  - `service.stub` generates `class CourseService` **without** `implements CourseServiceInterface`.
  - `module-provider.stub` leaves `register()` empty (`//`), so `CourseServiceInterface` is never bound to `CourseService`.
  - Immediately running `php artisan modulate:check` or `php artisan modulate:health` after `php artisan modulate:make Course` fails with `missing_binding` and `Bindings: ✗`.
- **Recommended fix:** Update `service.stub` to implement `{{ ModuleName }}ServiceInterface` and update `module-provider.stub` to bind `{{ ModuleName }}ServiceInterface::class` to `{{ ModuleName }}Service::class` inside `register()`.

### 1.5 `modulate:init` does not create the documented `Shared/` base classes & folders
- **Documented in:** `README.md:67`, `README.md:281-298`, `docs/commands.md:43`
  - Lists `Shared/DTOs/` (`BaseDTO`), `Shared/Exceptions/` (`AppException`, `ValidationException`, `NotFoundException`), `Shared/Traits/`, `Shared/Enums/` (`Status`, `Locale`, `Environment`), `Shared/Http/` (`BaseController`, `BaseRequest`, `BaseResource`), `Shared/Support/`, and explicitly states *"Shared contains no business logic, no routes, and no module-specific code"*.
- **Actual code:** `src/Commands/InitCommand.php:82-93` calls `ensureModuleSkeleton()` (`lines 190-243`), which creates `Contracts/`, `Services/`, `Routes/routes.php`, `Migrations/`, `Models/`, and `Tests/` instead — contradicting the "no routes / no domain models" rule and generating none of the documented base classes.
- **Additional `InitCommand` gaps:**
  - Hardcodes `app_path('Modules/Shared')` and `app_path('Modules/Auth')` (`lines 90, 97`) instead of honoring `config('modulate.path')` and `config('modulate.namespace')`.
  - `readStub()` (`line 305`) always reads from package `stubs/modulate/` instead of checking published `base_path('stubs/modulate/')` first.

### 1.6 Violation detection discrepancies & false positives in `ViolationScanner` / `AstViolationScanner`
- **Default regex scanner (`use_ast => false`) does not detect cross-module DB queries:**
  - Documented in `README.md:312` and `docs/commands.md:309`, but `src/Support/ViolationScanner.php:192-211` has no DB query pattern — `cross_module_db_query` only exists in `AstViolationScanner` (`--use-ast`).
- **`Auth::*` facade bypass flags the `Auth` module itself:**
  - Documented as *"calling `Auth::user()` in a non-Auth module"* (`README.md:314`, `docs/architecture.md:167`), but neither `ViolationScanner.php:201-204` nor `AstViolationScanner.php:206-213` exempts files inside the `Auth` module.
- **Cross-module config rule produces false positives on Laravel built-in & same-module config keys:**
  - Both `ViolationScanner.php:206-208` and `AstViolationScanner.php:248-275` flag **any** `config('foo.bar')` call (including `config('app.name')`, `config('services.stripe.key')`, or the current module's own config) instead of checking whether the prefix matches another discovered module.
- **Hardcoded `App\Modules\` namespace in scanners & analyzer:**
  - `ViolationScanner.php:197,232`, `AstViolationScanner.php:334`, and `ModuleAnalyzer.php:102,389` hardcode `App\\Modules\\` instead of reading `config('modulate.namespace')`.

### 1.7 GitHub Action `config-path` input (`MODULATE_CONFIG`) and `--ci` flag are effectively no-ops
- **Documented in:** `README.md:237`, `docs/github-action.md:17`, `.github/actions/modulate-lint/action.yml:9-12,53-54`
- **Actual code:** `action.yml` exports `MODULATE_CONFIG` and `MODULATE_FAIL_ON_VIOLATIONS`, and runs `php artisan modulate:lint --ci`. However, nothing in `src/` reads `MODULATE_CONFIG`, and `--ci` in `CheckCommand` / `LintCommand` does not change output behavior (e.g., it does not emit GitHub Actions `::error file=...,line=...::` annotations).

### 1.8 `modulate:graph --format=html` is not an interactive visual graph
- **Documented in:** `docs/commands.md:327` (*"interactive HTML page"*)
- **Actual code:** `src/Commands/GraphCommand.php:149-188` outputs an HTML page containing a `<pre id="graph">` block populated with `JSON.stringify(graph, null, 2)`. There is no SVG/Canvas graph rendering or interactive node exploration.

### 1.9 `modulate:health` fails modules scaffolded with `--skip=migrations` or `--skip=tests`
- **Documented in:** `docs/architecture.md:141` (*"Projects that prefer centralized migrations can configure this per module"*), `docs/commands.md:282` (*"Migration folder exists if configured as module-owned"*).
- **Actual code:** There is no per-module migration configuration key, and `src/Commands/HealthCommand.php:131-132` unconditionally requires both `Migrations/` and `Tests/` directories to exist — causing valid modules created with `--skip=migrations` or `--skip=tests` to fail health checks.

### 1.10 `modulate:make` creates root `tests/E2E/` even when `config('modulate.e2e')` is `false`
- **File:** `src/Commands/MakeCommand.php:206,265-267`
- **Problem:** Line 206 correctly checks `(bool) config('modulate.e2e', true)` before creating module E2E tests, but line 265 omits the config check and creates `tests/E2E/` anyway unless `--skip=e2e` is explicitly passed on the CLI.

### 1.11 `modulate:move`, `modulate:rename`, and `modulate:delete` reference-scanning & namespace gaps
- **Only `app/` is scanned:** `RenameCommand.php:107`, `MoveCommand.php:104`, and `DeleteCommand.php:85` only search `app_path()`, missing references in `config/` (`config/modulate.php`, `config/auth.php`), `tests/E2E/`, `routes/`, and `database/` (factories/seeders).
- **`modulate:move` outside `app/` produces wrong namespaces:** `docs/commands.md:262` shows `php artisan modulate:move Course src/Modules/Course`, but `MoveCommand::namespaceFromPath()` (`lines 151-163`) only computes namespaces for paths under `app_path()` and falls back to `App\Modules\Course` for anything outside `app/`.
- **`modulate:rename` only renames `{From}ServiceProvider.php`:** Internal class files (`CourseService`, `CourseController`, `Course`, `CourseServiceInterface`, etc.) keep the old prefix.

### 1.12 `modulate:doctor` only recognizes 5 of 15+ documented packages in `docs/compatibility.md`
- **Files:** `docs/compatibility.md`, `src/Support/CompatibilityScanner.php:22-52`
- **Problem:** `CompatibilityScanner` exclusively parses YAML frontmatter blocks (`--- ... ---`). Only **5 packages** in `docs/compatibility.md` currently have YAML blocks (`laravel/sanctum`, `spatie/laravel-permission`, `tymon/jwt-auth`, `laravel/breeze`, `filament/filament`).
- All other documented packages — including `laravel/telescope`, `barryvdh/laravel-debugbar`, `laravel/horizon`, `spatie/laravel-activitylog`, `spatie/laravel-backup`, `laravel/passport`, `laravel/jetstream`, `laravel/nova`, `livewire/livewire`, and `inertiajs/inertia-laravel` — are reported as **`❓ Unknown`** when running `php artisan modulate:doctor`.

---

## 2. Implemented Features Missing or Outdated in Docs

### 2.1 `modulate:doctor` is missing its full reference section in `docs/commands.md`
- `src/Commands/DoctorCommand.php:12-15` implements `--compatibility=`, `--installed=`, and `--json`, plus colored status tables and `Composer\InstalledVersions` lookup with `composer show` fallback.
- `README.md:249` and `docs/commands.md:395` only mention `modulate:doctor` in a single passing sentence without documenting its signature, options, or sample output.

### 2.2 `--use-ast` and `--ci` flags are missing from `modulate:check` / `modulate:lint` docs
- `CheckCommand.php:12` and `LintCommand.php:11` both accept `--use-ast` and `--ci`, neither of which appears in `README.md` or `docs/commands.md:294-317`.

### 2.3 `use_ast` and custom `check_violations` rule arrays are missing from the Config Reference
- `config/modulate.php:39` defines `'use_ast' => false`, which is omitted from the Config Reference in `docs/commands.md:399-443`.
- `src/Support/ViolationScanner.php:148-187` supports passing a custom array of regex rules to `config('modulate.check_violations')` (with `{match}` message interpolation), which is completely undocumented.

### 2.4 `modulate:install --force` (`-f`) and Laravel publish tags are undocumented
- `InstallCommand.php:40` supports `--force` / `-f`, and `ModulateServiceProvider.php:28-39` registers three publish tags: `modulate-config`, `modulate-stubs`, and `modulate-install`. None are documented in `docs/commands.md`.

### 2.5 Bundled VS Code extension is absent from `README.md` and `docs/`
- `extensions/vscode-modulate/` was released in `v0.3.0` and mentioned in `docs/CHANGELOG.md:25,40`, but is never linked or explained in `README.md` or any file in `docs/`.

### 2.6 Contradictory PHP and Laravel version requirements across docs
- `composer.json:7-8` and `README.md:11-12` specify **PHP `^8.2`** and **Laravel `^10.0 | ^11.0 | ^12.0`**.
- `README.md:47` says *"Laravel 10 or 11"* (missing Laravel 12).
- `docs/CONTRIBUTING.md:19-21` says *"PHP 8.1+"* and *"Laravel 10 or 11"*.

### 2.7 Broken links & outdated internal documentation in `README.md` and `docs/`
- `README.md:333,345` links to `[UPGRADING.md](UPGRADING.md)` — file is at `docs/UPGRADING.md`.
- `README.md:351` links to `[CONTRIBUTING.md](CONTRIBUTING.md)` — file is at `docs/CONTRIBUTING.md`.
- `docs/compatibility.md:167` links to `../CONTRIBUTING.md` — file is at `docs/CONTRIBUTING.md` (`CONTRIBUTING.md`).
- `docs/CONTRIBUTING.md` contains four outdated contributor instructions:
  - Lists `ModuleRegistry` (`line 64`), which does not exist (actual classes: `AstViolationScanner`, `CompatibilityScanner`, `ModuleAnalyzer`, `StubPublisher`, `ViolationScanner`).
  - Instructs contributors to register commands in `ModulateServiceProvider::$commands` (`line 88`), whereas commands are auto-discovered via Symfony Finder.
  - Instructs contributors to place stubs in `src/Stubs/` (`lines 63, 89, 97`) and tests in `tests/Feature/Commands/` (`line 90`), whereas active stubs live in `stubs/modulate/` and tests live in `tests/Feature/`.
  - Instructs contributors to run `./vendor/bin/pint` (`line 114`), but `laravel/pint` is not in `composer.json`.

### 2.8 Laravel 10 `check_on_optimize` caveat is undocumented
- `src/ModulateServiceProvider.php:42-47` relies on `$this->optimizes()`, which was introduced in **Laravel 11**. On Laravel 10, `check_on_optimize` is silently skipped; this should be noted in `docs/commands.md`.

---

## 3. CI & Repository Hygiene Gaps

1. **Laravel 12 is not tested in CI:** `.github/workflows/tests.yml:22` only runs `laravel: ['10.*', '11.*']`, even though `composer.json` declares `illuminate/support: ^10.0|^11.0|^12.0` and `orchestra/testbench: ^8.0|^9.0|^10.0`.
2. **Duplicate unused stub directory (`src/Stubs/`):** Both `src/Stubs/` and `stubs/modulate/` exist in the repository with near-identical contents, while all runtime code loads exclusively from `stubs/modulate/`. This creates drift risk when editing stubs.
3. **Committed backup file (`phpunit.xml.bak`) & generated coverage report (`coverage.xml`):** Both are tracked in the repo root; consider removing `phpunit.xml.bak` and gitignoring `coverage.xml`.
4. **No GitHub Actions workflow validating the VS Code extension:** `extensions/vscode-modulate/` has `npm run compile`, `npm run lint`, and `npm test`, but is not run in `.github/workflows/tests.yml`.

---

## 4. Recommended Roadmap Features (Missing from Both Docs & Code)

These are high-impact capabilities that would significantly strengthen Modulate in `v1.1+`:

1. **Granular module artifact generators:**
   - `modulate:make-controller {Module} {Name} [--api|--web]`
   - `modulate:make-model {Module} {Name} [--migration]`
   - `modulate:make-dto {Module} {Name}`
   - `modulate:make-action {Module} {Name}`
   - `modulate:make-request {Module} {Name}` / `modulate:make-resource {Module} {Name}`
   - `modulate:make-policy {Module} {Name}` / `modulate:make-enum {Module} {Name}`
   - `modulate:make-test {Module} {Name} [--unit|--feature|--e2e]`
2. **True interactive SVG / Mermaid output in `modulate:graph`:**
   - Render clickable nodes/edges in `--format=html` and add `--format=mermaid` for instant embedding in GitHub PRs and READMEs.
3. **GitHub Actions annotation & SARIF output for `modulate:check` / `modulate:lint`:**
   - Emit `::error file=...,line=...::...` when `--ci` is passed, and add `--format=json|sarif|table` so CI and the VS Code extension share a first-class machine-readable contract.
4. **Circular dependency detection in `modulate:check` and `modulate:graph`:**
   - Detect `Module A -> Module B -> Module A` cycles across contracts and fail CI before cyclic coupling sets in.
5. **Module-level allowlist / dependency matrix in `config/modulate.php`:**
   - Let teams declare explicit `allowed_dependencies` or `private` modules (e.g., `Shared` can depend on nothing; `Auth` cannot depend on `Billing`).
6. **Baseline / ignore file for gradual legacy adoption (`modulate-baseline.json`):**
   - Allow existing projects migrating incrementally to freeze existing violations while blocking any *new* coupling violations in PRs.
7. **Publishable VS Code Marketplace packaging + configurable PHP binary/Sail/Docker command:**
   - Allow `modulate.phpPath` or `modulate.command` (e.g., `./vendor/bin/sail artisan modulate:check --json`) in `extensions/vscode-modulate/package.json` settings so Docker/Sail users can use inline diagnostics.
