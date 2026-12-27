# Changelog

All notable changes to Modulate will be documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Modulate follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

---

## [2.0.0] — 2026-12-27

### Breaking Changes
- **platform:** drop PHP 8.2 and Laravel 10 — require **PHP `^8.3`** (tested up to `8.6`), **Laravel `^11.0|^12.0|^13.0`**, `symfony/finder: ^7.0|^8.0`, `orchestra/testbench: ^9.0|^10.0|^11.0`, and `pestphp/pest: ^3.0|^4.0`
- **discovery:** remove deprecated `'hybrid'` mode; invalid `modulate.discovery` values outside `['auto', 'manual']` now throw `\InvalidArgumentException`
- **shared boundaries:** introduce `infrastructure_allowed_namespaces` (`['DTOs', 'Enums', 'Exceptions', 'Traits', 'Http', 'Support', 'ValueObjects']`) — importing `Shared\Actions`, `Shared\Controllers`, `Shared\Repositories`, etc. is now a violation unless explicitly allowlisted
- **health:** make `modulate:health` side-effect-free by default (`$app->bound()` only); pass `--resolve` to instantiate bound contracts via `make()` (replaces `--no-resolve`)
- **doctor:** switch bundled compatibility registry default to structured JSON (`resources/compatibility.json`); Markdown files remain supported when passed via `--compatibility=*.md`

### Added & Changed
- **graph:** upgrade `ModuleAnalyzer::detectCircularDependencies()` to **Tarjan's $O(V + E)$ SCC algorithm** with capped elementary cycle extraction (`maxCycles = 50`)
- **graph:** add `--include-violations` to `modulate:graph` across ASCII, DOT, Mermaid, and HTML outputs
- **graph:** extract HTML/SVG viewer into `resources/graph-template.html` with wheel zoom, drag-to-pan, module search filter, dynamic `viewBox` scaling, and cycle highlighting
- **quality:** upgrade PHPStan static analysis from **Level 6 to Level 8** (0 errors) and remove the Laravel 10 `ignoreErrors` rule

---

## [1.4.1] — 2026-12-27

- fix(ci): add `$(go env GOPATH)/bin` to `$PATH` and scope `actionlint` to `.github/workflows/*.yml` (fixes exit 127 and `SC2155`)
- fix(ci): run `Windows (PHP 8.4 / Laravel 13)` Composer/Pest steps under `shell: bash` with `ext-fileinfo` and wildcard constraints (`13.*`, `11.*`), normalize Windows path separators in `ModuleContext`, `DeleteCommand`, `RenameCommand`, and `MoveCommand`, guard the POSIX bash test in `GitHubActionTest`, and eliminate the 1-second backup timestamp race in `InitCommandTest`
- docs: sync `README.md`, `docs/commands.md`, `docs/architecture.md`, `docs/microservices-extraction.md`, `docs/CONTRIBUTING.md`, `docs/github-action.md`, and `docs/UPGRADING.md` with `v1.4.x` (`cache_path`, `modulate:cache`/`modulate:clear`, single-pass `ModuleScanPipeline`, `ModulateServiceProvider::COMMANDS` registry, `--force` overwrite guards, `modulate:extract` inbound consumers/events, and `SECURITY.md`)
- docs(site): complete `v1.4.x` parity across all 7 GitHub Pages pages (`All (29)` commands, `v1.3`/`v1.4` roadmap rows & filters, `v1.4.x` audit cycle `H-01`–`H-12`, restored `v1.3.4` changelog entry, accurate changelog type tags/filters, `cache_path` & `table_ownership` config rows, and fixed `audit.html` typo)
- feat(site): add global `Ctrl+K`/`Cmd+K` Command Palette (`<dialog>`), system-aware zero-FOUC dark mode, URL deep-linking, universal code copy buttons + toast notifications, sticky section jump bars, Expand/Collapse All toggles, Back-to-Top button, `:focus-visible` focus rings, and undefined CSS shadow variable fix

---

## [1.4.0] — 2026-12-27

- feat: add **Laravel 13** (`illuminate/support:^13.0`, `orchestra/testbench:^11.0`, `symfony/finder:^8.0`, `pestphp/pest:^4.0`) and **PHP 8.5 / 8.6** support in `composer.json` and CI matrix (plus a Windows CI job, `composer validate --strict`, and `actionlint`)
- feat: add `modulate:cache` and `modulate:clear` commands compiling discovered providers to `bootstrap/cache/modulate.php` (`ProviderManifest`), wired into Laravel 11+ `optimizes()`, bringing total commands to **29**
- perf: replace 15 redundant `NodeFinder` traversals and full-repo AST retention with single-pass streaming `ModuleScanPipeline` (`NameResolver` + `ViolationNodeVisitor` + `DependencyGraphNodeVisitor`), releasing each file's AST immediately after traversal and reusing loaded file contents for additive custom regex rules
- perf: replace `Finder` command discovery in `ModulateServiceProvider` with an explicit `COMMANDS` registry, bind `ModuleContext` as a container singleton, and warn on invalid `discovery` values or Laravel 10 `check_on_optimize`
- feat: close static-analysis blind spots — detect `auth()` helper, `Config::*` facade and `config([...])` array syntax, `Schema::table()`, `DB::connection()->table()`, fluent `->join()`, SQL table aliases (`courses as c`), expanded Eloquent static methods, `use function`/`const`, raw SQL heuristic warnings, implicit Eloquent model tables + `Str::plural()` in `TableOwnershipResolver`, and AST-based `findMissingBindings()` (ignoring comments and bare `use` imports)
- feat: upgrade `DependencyGraph` to track cross-module `Contracts/` edges, `EventClass::dispatch*()`, `Event::dispatch(new ...)`, `__invoke()`, union-typed listener params, `Event::listen()`, and module-owned dispatched events
- feat: upgrade `modulate:extract` with module-owned events, inbound contract consumers, inbound event subscribers, AST-parsed contract method signatures, expanded FK detection (`constrained()`, `foreignUuid`, `foreignUlid`, `foreignIdFor`), dynamic migration paths, and recursive test counts
- feat: add `--prune-baseline`, `--fail-on-stale-baseline`, and explicit malformed-JSON errors in `ViolationBaseline` / `modulate:check` / `modulate:lint`
- fix: polish `modulate:health` (nested `Contracts/*` FQCNs, full container `'router'` swap, `--no-resolve`), `modulate:doctor` (direct `composer.json` `require` default + `--all`), and `modulate:make-*` (overwrite protection with `--force`, PHP reserved-keyword validation, `MakeServiceCommand` suffix fix + binding reminder)
- feat: upgrade VS Code extension to `v0.2.0` (multi-root workspace lookup, 400ms save debounce, excluded-path skip, warning-severity squiggles, full-line ranges when open, Quick Fix re-run code action, `modulate.useAst` default `true`, 8 unit tests, gitignore compiled `dist/`)
- chore: add OSS governance files (`SECURITY.md`, GitHub issue/PR templates, `dependabot.yml`) and sync docs/website to `v1.4.0`

---

## [1.3.6] — 2026-12-27

- security: pass all inputs via `env:` instead of direct `${{ inputs.* }}` interpolation inside `.github/actions/modulate-lint/action.yml` to prevent shell injection
- fix: guard `modulate:lint` inside composite GitHub Action with `set +e`/`set -e` so `fail-on-violations: 'false'` actually exits `0`, fix `grep -qE '^modulate:lint([[:space:]]|$)'` for Symfony Console `list --raw` output, default `config-path` to `''` for zero-config repos, and test real `bash -eo pipefail` execution in `GitHubActionTest`
- fix: prefix scaffolded `routes-web.stub` routes with `/{{ ModuleNameKebab }}` to eliminate `GET /` collisions, wrap `web.php`/`api.php`/`routes.php` with `Route::middleware('web')` and `Route::middleware('api')->prefix('api')` in `module-provider.stub`, and match controller FQCNs in route stubs for `flat` and `http` structures
- fix: generate concrete `Repositories/{Module}Repository.php` and register its provider binding when passing `--add=repositories` to `modulate:make` so freshly generated modules pass `modulate:check` and `modulate:health`
- fix: update `modulate:init --strict` to match Laravel 11/12/13 `env('AUTH_MODEL', App\Models\User::class)` in `config/auth.php` and stop Step 7 from recreating the empty `app/Http/Controllers/` directory deleted in Step 5
- security: escape HTML/script characters in `GraphCommand::renderHtml()` JSON payloads (`JSON_HEX_*`), replace `box.innerHTML` with safe DOM creation (`textContent`), and highlight circular dependencies directly in the SVG graph
- fix: use boundary-safe regex replacements and move-first rollback safety in `RenameCommand` and `MoveCommand` so sibling modules sharing a prefix (e.g. `Order` vs `OrderItem`) are never corrupted
- fix: unify `ListCommand` contract discovery via `ModuleAnalyzer::moduleContracts()` (folder-based, no `*Interface.php` filter)
- fix: emit valid SARIF JSON notifications on errors instead of trailing stdout text, add `partialFingerprints`, add `--no-ast` flag to `modulate:check` and `modulate:lint`, and restrict `MODULATE_CONFIG` to `.php` files outside `storage/`, `public/`, `vendor/`, and `node_modules/`
- chore: add `.gitattributes` `export-ignore` rules so Composer `vendor/` installs stay lean while preserving `docs/compatibility.md`
- security: add VS Code Workspace Trust declaration (`capabilities.untrustedWorkspaces`), `artisan` presence check, and configurable `modulate.timeoutMs` cancellation to `extensions/vscode-modulate` (`v0.1.1`)

---

## [1.3.5] — 2026-12-25

- fix: collapse duplicate `cross_module_db_query` violations in `ViolationScanner::deduplicateViolations()` when the same file, line, and target already report `direct_model_import` or `direct_service_import`, while preserving raw `DB::table()` cross-module query detections
- docs: update `docs/index.html` `modulate:health` description and roadmap status line, add `v1.3.3 → v1.3.4` and `v1.3.4 → v1.3.5` entries to `docs/UPGRADING.md`, add custom namespace/path note to `README.md`, and sync version badges to `v1.3.5`

---

## [1.3.4] — 2026-12-25

- feat: identify contracts strictly by folder (`Contracts/` or configured `contracts_folder`) across `DependencyGraph`, `ModuleAnalyzer`, and `ViolationScanner::findMissingBindings()`, keeping `*Interface` as a naming convention only so interfaces like `PaymentGateway` participate in cycle detection, `allowed_dependencies`, `modulate:graph`, and missing-binding checks
- feat: unify import violation rule IDs between regex and AST modes (`direct_model_import`, `direct_service_import`, `cross_module_import`) so SARIF suppressions and IDE filters match identically regardless of `use_ast`
- perf: add memoized `PhpFileParser` sharing one AST parse and `NameResolver` pass per file across `AstViolationScanner`, `DependencyGraph`, and `ModuleAnalyzer`
- fix: run custom regex patterns in `check_violations` additively alongside AST (or default regex) scanning and de-duplicate violations by `type|file|line|target`
- fix: replace the `Boot` column in `modulate:health` with `Provider` (verifying provider file and class existence without calling `boot()`), update JSON output key to `provider`, and report binding registration errors cleanly
- docs: update `docs/UPGRADING.md` with `v1.3.2` and `v1.3.3` migration notes and remove the claim that patch releases never change defaults or CI exit behavior; document folder-based contract discovery and exact `modulate:health` checks in `docs/commands.md`

---

## [1.3.3] — 2026-12-25

- feat: unify cross-module import rules in a single shared predicate (`ModuleContext::isLegalCrossModuleReference()` / `ModuleReference::isLegalCrossModuleReference()`) used by both regex and AST scanners: same module, `Contracts/`, `Events/`, and non-`Models`/non-`Services` primitives from `infrastructure_modules` (default: `['Shared']`) are legal; `Shared\Models\*`, `Shared\Services\*`, and other module internals remain violations
- feat: introduce AST-powered `DependencyGraph` (with comment-stripped regex fallback via `PhpToken::tokenize()`) feeding `ModuleAnalyzer`, cycle detection, and `allowed_dependencies` identically under `use_ast=true` and `use_ast=false`
- feat: enable `use_ast` by default in `config/modulate.php` and pass `--use-ast` in `.github/actions/modulate-lint/action.yml`, paired with baseline format `v2` (`canonicalType|file|target`) and backward-compatible `v1` reading so toggling between regex and AST never wipes existing baselines
- feat: report real `line` and `column` positions in `AstViolationScanner` (via `getStartFilePos()`), `missing_binding` (at `register()`), `circular_dependency`, and `disallowed_dependency` (at offending import/event lines)
- fix: make `modulate:init` non-destructive by default (skip existing files unless `--force`, back up every overwritten/deleted file to `storage/modulate-init-backup-<timestamp>/`, preserve existing `app/Models/User.php` body including traits and relations when migrating, and print a per-file summary)
- fix: repair invalid YAML indentation in `README.md` CI workflow and add `DocumentationYamlTest` validating fenced YAML blocks in `README.md` and `docs/*.md` plus GitHub workflow/action YAML via `symfony/yaml`
- fix: wire `modulate:doctor` exit codes (`needs-setup` exits `1` in both table and `--json` modes; `unknown` warns by default and exits `1` with `--strict`)
- fix: harden `modulate:health` with accurate description, captured failure reasons (table and `--json`), configurable `infrastructure_modules`, `module_migrations`, `module_routes`, and `module_tests`, and isolated route validation on a throwaway `Router` so routes are never registered twice
- fix: emit relative `../` paths in `modulate:check` (`--ci` and SARIF) for module directories located genuinely outside `base_path()` while keeping paths under `base_path()` (such as `../app-modules` relative to `app/`) clean (`app-modules/...`)
- security: restrict `MODULATE_CONFIG` in `CheckCommand` to real files located inside `base_path()`, rejecting external paths with a logged warning and error before `require`

---

## [1.3.2] — 2026-12-25

- release: republished the verified green `v1.3.1` commit (`e780b6c`) as `v1.3.2` after the `v1.3.1` git tag was force-updated from `1a209b0` to `e780b6c` post-crawl; Packagist does not overwrite already-crawled tag references on update, so stale `1.3.1` (and `1.2.0`) entries were removed from Packagist while keeping the git tags intact

---

## [1.3.1] — 2026-12-25

- fix: exclude non-production directories (`Tests`, `Migrations`, `Resources`) and `*.blade.php` templates from regex scanning, AST scanning, and `ModuleAnalyzer` dependency graphing via configurable `modulate.exclude_paths`
- fix: default `modulate.check_on_optimize` to `false` in `config/modulate.php` and `ModulateServiceProvider` so architecture linting runs in CI rather than blocking `php artisan optimize` during deployments (explicit opt-in via `'check_on_optimize' => true`)
- fix: normalize `--generate-baseline` output paths and `heuristic_warnings` file paths to repo-relative paths in `modulate:check` (table and `--json` output) using `ModuleContext::normalizePath()`
- fix: avoid double-booting already-registered module providers in `modulate:health` by checking `$this->laravel->getProvider($providerClass) !== null` before manually invoking `register()` and `boot()`
- test: add regression tests covering excluded paths and Blade templates in regex/AST scanners, phantom contract test edges in `ModuleAnalyzer`, `check_on_optimize` default, normalized baseline and warning paths, and single-boot provider handling in `modulate:health`

---

## [1.3.0] — 2026-12-25

- feat: introduce centralized `ModuleContext` and `ModuleReference` resolver (with `realpath`, `..`, Windows separator, and symlink normalization) across scanners, analyzers, provider auto-discovery, and all Artisan commands
- feat: add `TableOwnershipResolver` and optional `table_ownership` config in `config/modulate.php` combining explicit config, static model `$table` declarations, exact naming conventions, and non-blocking heuristic prefix warnings
- feat: add scan diagnostics to `modulate:check` (verbose `-v` metadata, failure on missing custom `modulate.path`, and failure when discovered modules do not match configured `modulate.namespace`)
- fix: regex (`ViolationScanner`) and AST (`AstViolationScanner`) scanners now honor custom `modulate.path` (including `../app-modules`), `modulate.namespace`, and `modulate.contracts_folder`, plus group/aliased/FQCN imports
- fix: `ModuleAnalyzer` (`modulate:graph` ASCII, DOT, HTML, Mermaid) now parses custom namespaces, group imports, aliased event namespaces, and inline FQCNs while skipping same-module edges
- fix: `HealthCommand` no longer eagerly `require_once`s Blade templates or arbitrary PHP files; uses a lazy scoped PSR-4 autoloader excluding `Resources`, `views`, `lang`, `config`, `Routes`, `Migrations`, and `Tests`
- fix: `modulate:init` (including `--dry-run` and `--strict`), `list`, `move`, `rename`, and `delete` now resolve paths and namespaces consistently via `ModuleContext`
- quality: validated with 86 Pest tests (529 assertions), PHPStan level 6 (0 errors across 38 files), Laravel Pint, and 6 VS Code extension tests

---

## [1.2.1] — 2026-12-08

- chore: enrich `composer.json` and `extensions/vscode-modulate/package.json` metadata for Packagist and VS Code Marketplace
- quality: add PHPStan level 6 static analysis (`phpstan.neon.dist`), Laravel Pint (`pint.json`), and a dedicated `Code Quality` GitHub Actions job on Actions v6
- fix: remove emoji markers from `CompatibilityScanner` CLI status output and documentation for clean terminal logs
- docs: align roadmap milestones in `docs/index.html` and sync documentation badges to `v1.2.1`

---

## [1.2.0] — 2026-12-07

- feat: full Laravel 12 support verified in CI (`PHP 8.2 / 8.3 / 8.4` × `Laravel 10 / 11 / 12` + `VS Code Extension (Node 22)`)
- feat: add 9 granular module artifact generators (`make-controller`, `make-model`, `make-dto`, `make-action`, `make-request`, `make-resource`, `make-policy`, `make-enum`, `make-test`)
- feat: add `--format=mermaid` output to `modulate:graph` and `--format=sarif` (SARIF 2.1.0) output to `modulate:check` and `modulate:lint`
- feat: add circular dependency detection across modules, declarative `allowed_dependencies` policy matrix in `config/modulate.php`, and violation baseline support (`--generate-baseline`, `--baseline`, `--no-baseline`)
- feat: add configurable `modulate.command` and `modulate.useAst` runner settings to `extensions/vscode-modulate` for Laravel Sail, Docker Compose, and custom PHP binaries
- fix: deterministic contract loading and temporary PSR-4 autoloading in `modulate:health`
- quality: validated with 76 Pest tests (438 assertions) and 6 VS Code extension tests

---

## [1.1.0] — 2026-11-30

- feat: add `modulate:publish-stubs` command with `--force` support
- feat: add `--json` output (with `column` and `fix` hints), `--ci` GitHub Actions annotations, and `MODULATE_CONFIG` override to `modulate:check` and `modulate:lint`
- feat: upgrade `modulate:graph --format=html` to a self-contained interactive SVG dependency graph
- feat: scaffold complete `Shared/` infrastructure base classes (`BaseDTO`, `Exceptions`, `Enums/Status`, `Http` base classes) in `modulate:init`
- fix: auto-bind `ServiceInterface` in `modulate:make` stubs and wire `contracts_folder`, `controllers_structure`, `testing` (native Pest + Dusk stubs), and `e2e` config options
- fix: eliminate `ViolationScanner` false positives (`Auth` self-exemption, module-scoped `config()` checks), add regex `DB::table()` detection, and honor custom namespaces
- fix: guard optional `register()`/`boot()` hooks and `Shared` handling in `modulate:health`, expand `rename`/`move`/`delete` scanning across `app`, `config`, `routes`, `tests`, and `database`, and resolve `composer.json` PSR-4 mappings in `modulate:move`
- docs: index all 15 documented packages in `docs/compatibility.md` for `modulate:doctor`, fix broken documentation links, and publish 7-page interactive GitHub Pages documentation
- ci: add Laravel 12 (`orchestra/testbench:^10.0`) and VS Code extension lint/test jobs to GitHub Actions

---

## [1.0.0] — 2026-05-02

- release: first stable production-ready release
- feat: modular monolith scaffolding with enforced module boundaries
- feat: complete command suite for install/init/make/make-* and module management workflows
- feat: auto-discovery of module ServiceProviders
- feat: violation checker with regex and AST analysis via nikic/php-parser
- feat: compatibility scanner via `modulate:doctor` for third-party package validation
- feat: health, graph, and extract tooling for architecture governance and microservice readiness
- feat: reusable GitHub Action for `modulate:lint` in CI pipelines
- feat: VS Code extension for inline violation highlighting
- quality: validated through 51 passing tests and 236 assertions, plus real-world project adoption
- policy: API freeze commitment for v1.x with non-breaking minor releases and bug-fix-only patches

---

## [0.3.1] — 2026-05-02

- fix: resolve Laravel 12 dependency constraint issue found in real-world Laravel 12 validation
- fix: resolve modulate:doctor default compatibility file lookup issue found in real-world Laravel 12 validation

---

## [0.3.0] — 2026-05-02

- feat: add VS Code extension MVP for inline violation highlighting

---

## [0.2.2] — 2026-05-02

- feat: add reusable GitHub Action for modulate:lint in CI pipelines

---

## [0.2.1] — 2026-05-02

- feat: add AST-based violation detection with nikic/php-parser (optional, backward compatible)

---

## [0.2.0] — 2026-05-02

- feat: implement modulate:doctor compatibility scanner skeleton
- feat: complete modulate:doctor compatibility scanner with YAML parsing and colored output

---

## [0.1.0] — 2026-05-01

- ci: add GitHub Actions workflow for multi-version PHP/Laravel testing
- feat: implement modulate:install and modulate:init commands with full testing
- feat: implement modulate:make and scaffolding commands with full testing
- feat: add module management commands, violation scanner, and lint/check with dry-run
- feat: add health, graph, extract commands and finalize Phase 1 documentation
