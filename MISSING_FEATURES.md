# Modulate — Missing Features, Code-vs-Docs Gaps & Audit Report

This document tracks the line-by-line audit of `hussiensulyman/modulate`, comparing all Markdown documentation (`README.md`, `docs/*.md`, `extensions/vscode-modulate/README.md`) against the PHP/TypeScript implementation (`src/`, `config/`, `stubs/`, `extensions/`, `.github/`).

> **Status Update:** All **31 tracked items** — all 24 audit findings (`A-01`–`A-12`, `B-01`–`B-08`, `C-01`–`C-04`) AND all 7 roadmap capabilities (`R-01`–`R-07`) — have been **implemented and test-verified**. See `docs/CHANGELOG.md` for subsequent `v1.3.x` and `v1.4.0` improvements (130 Pest tests / 778 assertions + 8 VS Code extension tests passing).

---

## Executive Summary

| Category | Total | Status | Commits |
| --- | --- | --- | --- |
| **Documented features missing or broken in code** (`A-01`–`A-12`) | 12 | **12 / 12 Resolved** | `5c00a22`, `1fd5319`, `84d19af`, `5a9d35e`, `d43668c`, `0119193` |
| **Implemented code features missing or outdated in docs** (`B-01`–`B-08`) | 8 | **8 / 8 Resolved** | `0119193` |
| **CI & repository hygiene gaps** (`C-01`–`C-04`) | 4 | **4 / 4 Resolved** | `0119193` |
| **Roadmap features (`R-01`–`R-07`)** | 7 | **7 / 7 Shipped** | `8dd9679`, `dbb811a`, `e3e3e80`, `7c0b32f` |

---

## 1. Documented Features Missing or Broken in Code — All Resolved

### 1.1 `modulate:publish-stubs` command (`A-03`) — Resolved (`5a9d35e`)
- **Resolution:** Added `src/Commands/PublishStubsCommand.php` (`modulate:publish-stubs {--f|force}`), auto-discovered by `ModulateServiceProvider`, wrapping `vendor:publish --tag=modulate-stubs`. Verified in `tests/Feature/PublishStubsCommandTest.php`.

### 1.2 `modulate:check --json` flag & VS Code extension parity (`A-01`) — Resolved (`5c00a22`)
- **Resolution:** Added `{--json}` to `CheckCommand` and `LintCommand`, emitting `{"violations": [...]}` with `type`, `file`, `line`, `column`, `message`, and `fix` hint metadata from both `ViolationScanner` and `AstViolationScanner`. Verified in `tests/Feature/CheckCommandAstTest.php` and `extensions/vscode-modulate` (`npm test`).

### 1.3 Three unused `config/modulate.php` keys (`A-04`) — Resolved (`84d19af`)
- **Resolution:**
  - **`contracts_folder`** wired across `StubPublisher`, `InteractsWithModuleStubs`, `MakeCommand`, `MakeContractCommand`, `MakeServiceCommand`, `ListCommand`, `HealthCommand`, `ModuleAnalyzer`, `ViolationScanner`, and `AstViolationScanner`.
  - **`controllers_structure`** (`split`, `flat`, `http`) wired in `MakeCommand` with new `stubs/modulate/make/controller-flat.stub`.
  - **`testing`** (`pest` vs `phpunit`) wired in `MakeCommand` with native Pest stubs (`test-unit-pest.stub`, `test-feature-pest.stub`, `test-e2e-pest.stub`), and `test-dusk.stub` updated to extend `Tests\DuskTestCase` with `Laravel\Dusk\Browser`.

### 1.4 Freshly scaffolded `modulate:make` modules passing `check` & `health` (`A-02`) — Resolved (`84d19af`)
- **Resolution:** Updated `stubs/modulate/make/service.stub` to implement `{{ ClassName }}Interface` and `stubs/modulate/make/module-provider.stub` to bind `{{ ModuleName }}ServiceInterface::class` to `{{ ModuleName }}Service::class` inside `register()`, guarding `loadMigrationsFrom` with `is_dir()`. Verified in `tests/Feature/MakeCommandTest.php`.

### 1.5 `modulate:init` `Shared/` infrastructure scaffolding & config compliance (`A-05`) — Resolved (`5a9d35e`)
- **Resolution:** Updated `src/Commands/InitCommand.php` with `ensureSharedModule()` generating `DTOs/BaseDTO.php`, `Exceptions/{AppException,ValidationException,NotFoundException}.php`, `Enums/Status.php`, `Http/{BaseController,BaseRequest,BaseResource}.php`, `Traits/.gitkeep`, `Support/.gitkeep`, and `SharedServiceProvider.php` without `Routes/` or `Models/`. `InitCommand` now honors `config('modulate.path')`, `config('modulate.namespace')`, `contracts_folder`, and published `base_path('stubs/modulate/')` stubs. Verified in `tests/Feature/InitCommandTest.php`.

### 1.6 `ViolationScanner` / `AstViolationScanner` false positives & regex DB parity (`A-06`) — Resolved (`1fd5319`)
- **Resolution:** Exempted the `Auth` module from `Auth::*` `facade_bypass`, restricted `cross_module_config` to prefixes matching other discovered modules (ignoring `config('app.*')` and same-module keys), added regex `DB::table()` cross-module query detection, and removed hardcoded `App\Modules\` namespaces in favor of `config('modulate.namespace')`. Verified in `tests/Unit/ViolationScannerTest.php`.

### 1.7 GitHub Action `MODULATE_CONFIG` & `--ci` annotations (`A-07`) — Resolved (`5c00a22`)
- **Resolution:** `CheckCommand` now loads `MODULATE_CONFIG` when set in the environment and emits GitHub Actions `::error file=...,line=...,col=...::` workflow annotations under `--ci`. Verified in `tests/Feature/CheckCommandAstTest.php`.

### 1.8 `modulate:graph --format=html` interactive visual graph (`A-08`) — Resolved (`d43668c`)
- **Resolution:** Upgraded `GraphCommand::renderHtml()` to output a self-contained interactive SVG module dependency graph with contract/event edge filters, clickable nodes, a module inspector sidebar, and a collapsible raw JSON drawer. Verified in `tests/Feature/GraphCommandTest.php`.

### 1.9 `modulate:health` infrastructure & optional directory handling (`A-09`) — Resolved (`d43668c`)
- **Resolution:** Guarded optional `register()`/`boot()` hooks via `method_exists()`, replaced the hardcoded `Shared` check with configurable `infrastructure_modules` (default: `['Shared']`), isolated route checks on a throwaway router, reported failure reasons per module, and documented `module_migrations`, `module_routes`, and `module_tests` in `config/modulate.php` and `docs/commands.md`. Verified in `tests/Feature/HealthCommandTest.php`.

### 1.10 `modulate:make` root `tests/E2E/` gating on `config('modulate.e2e')` (`A-10`) — Resolved (`84d19af`)
- **Resolution:** Gated `createRootE2EFolder()` behind `$e2eEnabled` so setting `'e2e' => false` skips both module and root E2E folders. Verified in `tests/Feature/MakeCommandTest.php`.

### 1.11 `modulate:move`, `modulate:rename`, and `modulate:delete` scanning & PSR-4 resolution (`A-11`) — Resolved (`d43668c`)
- **Resolution:** Expanded reference scanning across `app/`, `config/`, `routes/`, `tests/`, and `database/`; updated `MoveCommand::namespaceFromPath()` to inspect `composer.json` PSR-4 mappings for targets outside `app/` and fixed the relative-path regex bug in `isAbsolutePath()`. Verified in `tests/Feature/ManagementCommandsTest.php`.

### 1.12 `modulate:doctor` indexing all 15 documented packages (`A-12`) — Resolved (`0119193`)
- **Resolution:** Added YAML frontmatter metadata blocks for all 15 documented packages in `docs/compatibility.md` and replaced standalone `---` HR dividers with `***` so `CompatibilityScanner` cleanly indexes every package. Verified in `tests/Unit/CompatibilityScannerTest.php`.

---

## 2. Implemented Features Missing or Outdated in Docs — All Resolved (`0119193`)

- **`B-01`** Added full `modulate:doctor` command reference (`--compatibility`, `--installed`, `--json`) in `docs/commands.md`.
- **`B-02`** Documented `--use-ast`, `--json`, `--ci`, and `MODULATE_CONFIG` in `README.md` and `docs/commands.md`.
- **`B-03`** Synced `docs/commands.md` Config Reference with `use_ast` and custom `check_violations` rule arrays.
- **`B-04`** Documented `modulate:install --force` (`-f`), `modulate:publish-stubs --force`, and `vendor:publish` tags.
- **`B-05`** Added a VS Code Extension section to `README.md` linking `extensions/vscode-modulate/`.
- **`B-06`** Aligned PHP (`8.2+`) and Laravel (`10, 11, or 12`) requirements across `README.md` and `docs/CONTRIBUTING.md`.
- **`B-07`** Fixed broken `UPGRADING.md` / `CONTRIBUTING.md` links in `README.md` and `docs/compatibility.md`, and updated `docs/CONTRIBUTING.md` project structure, auto-discovery instructions, stub placeholders, and test workflow.
- **`B-08`** Documented the Laravel 11+ caveat for `check_on_optimize` in `docs/commands.md`.

---

## 3. CI & Repository Hygiene Gaps — All Resolved (`0119193`)

- **`C-01`** Added Laravel `12.*` (`orchestra/testbench:^10.0`) to `.github/workflows/tests.yml`.
- **`C-02`** Removed orphaned duplicate `src/Stubs/` directory.
- **`C-03`** Removed tracked `phpunit.xml.bak` and kept `coverage.xml` gitignored.
- **`C-04`** Added the `vscode-extension` Node 20 CI job running `npm ci && npm run lint && npm test` in `extensions/vscode-modulate`.

---

## 4. Roadmap Features (`R-01`–`R-07`) — All Shipped

1. **`R-01` Granular module artifact generators — Shipped (`8dd9679`):**
   - Added `modulate:make-controller`, `modulate:make-model`, `modulate:make-dto`, `modulate:make-action`, `modulate:make-request`, `modulate:make-resource`, `modulate:make-policy`, `modulate:make-enum`, and `modulate:make-test`. Verified in `tests/Feature/MakeArtifactCommandsTest.php`.
2. **`R-02` Mermaid output & interactive SVG HTML graph — Shipped (`d43668c`, `dbb811a`):**
   - Added `--format=mermaid` (`flowchart LR`) alongside interactive SVG `--format=html`. Verified in `tests/Feature/GraphCommandTest.php`.
3. **`R-03` SARIF 2.1.0 & GitHub Actions annotations — Shipped (`5c00a22`, `dbb811a`):**
   - Added `--format=sarif` for GitHub Code Scanning alongside `--json` and `--ci` workflow annotations. Verified in `tests/Feature/CheckCommandAstTest.php`.
4. **`R-04` Circular dependency detection — Shipped (`e3e3e80`):**
   - Added DFS cycle detection in `ModuleAnalyzer::detectCircularDependencies()`, flagged by `ViolationScanner` as `circular_dependency` and annotated in `GraphCommand`.
5. **`R-05` Declarative `allowed_dependencies` policy matrix — Shipped (`e3e3e80`):**
   - Added `'allowed_dependencies' => []` in `config/modulate.php` enforced by `ViolationScanner` as `disallowed_dependency`.
6. **`R-06` Legacy adoption baseline (`modulate-baseline.json`) — Shipped (`e3e3e80`):**
   - Added `ViolationBaseline` plus `--generate-baseline`, `--baseline=`, and `--no-baseline` options on `modulate:check` and `modulate:lint`. Verified in `tests/Feature/ArchitectureGovernanceTest.php`.
7. **`R-07` Configurable PHP / Sail / Docker runner for VS Code extension — Shipped (`7c0b32f`):**
   - Exposed `modulate.command` and `modulate.useAst` in `extensions/vscode-modulate/package.json` with `parseCommandSpec()` unit tests in `src/test/command.test.ts`.
