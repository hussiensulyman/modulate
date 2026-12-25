# Upgrading Modulate

This file documents breaking changes between major versions and how to migrate.

Modulate follows [Semantic Versioning](https://semver.org). Breaking changes only happen on major version bumps. Minor and patch updates are always backward compatible.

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
