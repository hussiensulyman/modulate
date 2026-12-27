# Upgrading Modulate

This file documents breaking changes between major versions and how to migrate.

Modulate follows [Semantic Versioning](https://semver.org). Breaking API changes happen on major version bumps; patch and minor releases may change defaults or CI exit outcomes, so check [CHANGELOG.md](CHANGELOG.md) before upgrading.

---

## v1.4.x → v2.0.0

### Breaking Changes

1. **Minimum PHP & Laravel versions raised:**
   - PHP `^8.3` required (PHP 8.2 dropped)
   - Laravel `^11.0 | ^12.0 | ^13.0` required (Laravel 10 dropped)
   - Update your Composer constraint to `hussiensulyman/modulate:^2.0`.
2. **Strict `modulate.discovery` validation:**
   - Deprecated `'hybrid'` mode is removed. Set `'discovery'` to `'auto'` or `'manual'`. Any other value throws `\InvalidArgumentException`.
3. **Strict `infrastructure_allowed_namespaces` allowlist:**
   - Cross-module imports from `Shared` (or custom `infrastructure_modules`) are now restricted to `['DTOs', 'Enums', 'Exceptions', 'Traits', 'Http', 'Support', 'ValueObjects']`.
   - If your app imports other sub-namespaces (e.g., `Shared\Helpers`), add them to `infrastructure_allowed_namespaces` in `config/modulate.php` or freeze legacy imports with `php artisan modulate:check --generate-baseline`.
4. **Side-effect-free `modulate:health` default:**
   - `modulate:health` now verifies `$app->bound()` without invoking constructors via `make()`.
   - Replace `--no-resolve` with nothing (now the default), and pass `--resolve` in integration pipelines where you explicitly want full DI instantiation checks.
5. **Compatibility registry switched to JSON:**
   - `modulate:doctor` now loads `resources/compatibility.json` by default. Custom Markdown files still work via `--compatibility=path/to/compatibility.md`.

### New Features
- Tarjan's $O(V + E)$ SCC cycle detection with capped elementary cycle output (`maxCycles = 50`).
- `modulate:graph --include-violations` overlays illegal cross-module import edges.
- Extracted `resources/graph-template.html` adds zoom, drag-pan, module search, and dynamic `viewBox` scaling.
- PHPStan upgraded to **Level 8**.

```bash
composer require hussiensulyman/modulate:^2.0
php artisan modulate:publish-stubs --force
php artisan modulate:cache
php artisan modulate:check --prune-baseline
php artisan modulate:health --resolve
```

---

## v1.4.0 → v1.4.1

Patch release fixing GitHub Actions CI (`actionlint` `$PATH`/workflow target, Windows `shell: bash` + `ext-fileinfo` + path normalization, and `InitCommandTest` backup race) and completing documentation/website parity across `v1.4.x` with UI/UX enhancements (global `Ctrl+K`/`Cmd+K` Command Palette, zero-FOUC system-aware dark mode, deep-linking, and section jump bars). No code or config changes are required.

---

## v1.3.x → v1.4.0

No breaking API changes. **Laravel 13** and **PHP 8.5 / 8.6** are now supported alongside Laravel 10–12 and PHP 8.2–8.4.

New optional capabilities and behavioral improvements:
- Run `php artisan modulate:cache` during deployment (automatic with `php artisan optimize` on Laravel 11+) to eliminate per-request provider filesystem scanning; clear with `php artisan modulate:clear`.
- Expanded AST/regex detection (`auth()`, `Config::*`, `config([...])`, table aliases, `Schema::table`, implicit Eloquent tables, AST `findMissingBindings()`, `Contracts/` cross-module edges, `::dispatch()`, `__invoke()`) may surface real violations that earlier versions missed — freeze legacy debt with `php artisan modulate:check --generate-baseline` and prune fixed debt with `--prune-baseline`.
- `modulate:doctor` now defaults to direct `require` packages from `composer.json`; pass `--all` to scan all transitive vendor packages.
- `modulate:make-*` artifact generators now refuse to overwrite existing files unless `--force` (`-f`) is passed.
- VS Code extension `v0.2.0` defaults `modulate.useAst` to `true`, adds `modulate.debounceMs` (`400`), and displays heuristic DB warnings as yellow squiggles.

---

## v1.3.5 → v1.3.6

- Composite GitHub Action `config-path` now defaults to `''` (empty) so zero-config repos work without publishing `config/modulate.php`. Pass `config-path: config/modulate.php` explicitly only if you want an override.
- `modulate:make` web route stubs now use `/{{ ModuleNameKebab }}` instead of `/`, and `module-provider.stub` wraps routes in `Route::middleware('web')` / `Route::middleware('api')->prefix('api')`. Run `php artisan modulate:publish-stubs --force` to refresh published stubs.
- `MODULATE_CONFIG` must point to a `.php` file outside `storage/`, `public/`, `vendor/`, and `node_modules/`.
- `modulate:check` and `modulate:lint` now accept `--no-ast` to force regex scanning.
- VS Code extension `v0.1.1` requires Workspace Trust before executing `modulate.command` and adds `modulate.timeoutMs` (default `30000`).

---

## v1.3.4 → v1.3.5

- Duplicate violations for the same statement and target (`direct_model_import` / `direct_service_import` paired with `cross_module_db_query` on the same file, line, and target) are collapsed, so reported counts drop and an existing baseline will report a lower suppressed count. Regenerating the baseline is optional and only removes entries that can no longer match.

---

## v1.3.3 → v1.3.4

- `check_violations` as an array is now additive to the built-in AST (or default regex) rules rather than replacing them.
- `modulate:health --json` renamed the `boot` key to `provider` (and the table column from `Boot` to `Provider`).
- Contracts are identified by folder (`Contracts/` or configured `contracts_folder`), so an interface without the `Interface` suffix is now tracked by cycle detection, `allowed_dependencies`, `modulate:graph`, and missing-binding checks.

---

## v1.3.2 → v1.3.3

Behavioral changes that can affect existing CI pipelines:
- **`use_ast` now defaults to `true`** in `config/modulate.php` and the composite GitHub Action, which changes import rule IDs and can surface previously missed AST-only violations. Set `'use_ast' => false` to opt out, or run `php artisan modulate:check --generate-baseline` to baseline existing issues.
- **`modulate:doctor` now exits `1`** when `needs-setup` packages are detected (in both table and `--json` output). Pass `--strict` to also fail on `unknown` packages.
- **`modulate:init` no longer overwrites existing routes or files by default.** Pass `--force` to overwrite (original files are copied to `storage/modulate-init-backup-<timestamp>/` first).
- **Baseline files now write `version: 2`** keyed on `canonicalType|file|target`. Existing `version: 1` baselines continue to be read and suppress matching violations.

---

## v1.3.1 → v1.3.2

Republishes the verified green commit (`e780b6c`) after the `v1.3.1` tag was moved post-crawl and Packagist retained the earlier reference (`1a209b0`). Stale `1.3.1` was removed from Packagist; pin `hussiensulyman/modulate:^1.3.2` or newer.

---

## v1.2.x → v1.3.0

No breaking API or config changes. Custom module paths (such as `../app-modules`), custom namespaces (such as `AppModules`), and custom contracts folders now work consistently across regex/AST scanners, `modulate:graph`, `modulate:init`, `modulate:health`, and all management commands.

Migration notes:
- Existing `config/modulate.php` files remain valid. You can optionally add `'table_ownership' => ['table_name' => 'ModuleName']` to explicitly declare ownership for `DB::table()` checks.
- Run `php artisan modulate:check --use-ast -v` to inspect normalized root, namespace, module count, and matched-namespace file counts.
- `modulate:check` now fails clearly instead of silently returning zero violations if an explicitly configured custom `modulate.path` does not exist or if discovered PHP files do not match `modulate.namespace`.
- `modulate:health` no longer executes `.blade.php` views or unrelated module PHP files.

---

## v1.1.x → v1.2.0

No breaking API or config changes. Full Laravel 12 support is verified across PHP 8.2, 8.3, and 8.4 alongside all 27 Artisan commands.

Migration notes:
- Existing `config/modulate.php` files remain valid; you can optionally add `'allowed_dependencies' => []` to enforce per-module allowlist policies.
- Run `php artisan modulate:publish-stubs --force` if you want to refresh published stubs.
- `modulate:check` now detects circular contract dependencies (`circular_dependency`). If an existing project has legacy cycles you want to address incrementally, freeze them with `php artisan modulate:check --generate-baseline` (`modulate-baseline.json`).

---

## v1.0.x → v1.1.0

No breaking changes. All existing `contracts_folder`, `controllers_structure`, and `testing` keys in `config/modulate.php` now take effect automatically.

Migration notes:
- Run `php artisan modulate:publish-stubs --force` if you want the updated auto-binding `module-provider.stub` and native Pest test stubs.
- Run `php artisan modulate:doctor` to verify third-party package notes across all 15 indexed packages.

---

## Unreleased → v1.0.0

Initial release. No upgrade needed.

---

## v0.3.x → v1.0.0

No breaking changes. This release stabilizes all existing features for production use.

Migration notes:
- No config key renames or removals were introduced.
- Existing `config/modulate.php` files remain valid as-is.
- You can safely update Composer constraints to `hussiensulyman/modulate:^1.0`.

---

*Future upgrade guides will be added here as major versions are released.*
