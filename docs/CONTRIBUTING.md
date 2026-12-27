# Contributing to Modulate

Thank you for your interest in contributing. This document explains how to get started, what we expect, and how to get your changes merged.

---

## Before You Start

- Check [open issues](../../issues) to see if your idea or bug is already being discussed
- For significant changes, open an issue first to discuss the approach — this avoids wasted effort
- For small fixes (typos, docs, minor bugs), a PR is fine without an issue

---

## Local Setup

### Requirements

- PHP 8.3+ (tested through PHP 8.6)
- Composer
- Laravel 11, 12, or 13 (for testing inside a project)
- Node.js 22+ (when modifying `extensions/vscode-modulate/`)

### Clone and install

```bash
git clone https://github.com/hussiensulyman/modulate.git
cd modulate
composer install
composer run hooks:install  # Enables .githooks/commit-msg
```

### Run tests & quality checks

```bash
composer validate --no-check-lock --strict
./vendor/bin/pest
composer run analyse       # PHPStan Level 8
composer run format:check  # Laravel Pint
```

### Test inside a Laravel project

In your Laravel project's `composer.json`, add a local path repository:

```json
"repositories": [
    {
        "type": "path",
        "url": "../modulate"
    }
]
```

Then:

```bash
composer require hussiensulyman/modulate:@dev
```

---

## Project Structure

```
src/
├── Commands/           — 29 Artisan commands (registered in ModulateServiceProvider::COMMANDS)
│   └── Concerns/       — Shared command traits
├── Support/            — Core analyzers & pipeline (ModuleScanPipeline, ViolationScanner, AstViolationScanner, DependencyGraph, ModuleAnalyzer, ProviderManifest, etc.)
└── ModulateServiceProvider.php
stubs/
└── modulate/           — Default stub templates published via modulate-stubs
config/
└── modulate.php
extensions/
└── vscode-modulate/    — Companion VS Code extension
tests/
├── Unit/
└── Feature/
```

---

## Code Standards

- Follow [PSR-12](https://www.php-fig.org/psr/psr-12/) coding style
- All new features must include tests
- All public methods must have docblocks
- Keep commands focused — one command does one thing
- Stub files use `{{ ModuleName }}` as the placeholder pattern (double curly braces, spaces inside)

---

## Adding a New Command

1. Create `src/Commands/YourCommand.php` extending `Illuminate\Console\Command` and register it in `ModulateServiceProvider::COMMANDS`
2. Add its stub(s) to `stubs/modulate/` if needed
3. Add tests in `tests/Feature/`
4. Document it in `docs/commands.md` and `docs/commands.html` / `docs/assets/js/diagrams.js`

---

## Adding a New Stub

Stubs live in `stubs/modulate/`. Available placeholders:

| Placeholder | Replaced with |
|---|---|
| `{{ ModuleName }}` | The module name, e.g. `Order` |
| `{{ ModuleNameLower }}` | Lowercase, e.g. `order` |
| `{{ ModuleNamespace }}` | Full namespace, e.g. `App\Modules\Order` |
| `{{ ContractsFolder }}` | Configured contracts folder, e.g. `Contracts` |
| `{{ ControllerNamespace }}` | Controller sub-namespace (`Controllers` or `Http\Controllers`) |
| `{{ ClassName }}` | The generated class name |
| `{{ Timestamp }}` | Current timestamp for migrations |

---

## Pull Request Process

1. Fork the repo and create a branch: `git checkout -b feat/your-feature`
2. Make your changes with tests
3. Run `composer validate --no-check-lock --strict`, `./vendor/bin/pest`, `composer run analyse`, and `composer run format:check` (plus `npm run lint && npm test` in `extensions/vscode-modulate` if modifying editor integration)
4. Ensure code adheres to PSR-12 style and `declare(strict_types=1);`
5. Update `CHANGELOG.md` under `[Unreleased]`
6. Open a PR with a clear description of what and why

---

## Commit Style

Use unscoped [Conventional Commits](https://www.conventionalcommits.org/) with no em dashes and a short bullet body. Enable the local hook once with `composer run hooks:install` (`.githooks/commit-msg`). CI also checks every commit on pushes and pull requests via `scripts/validate-commit-msg.php`.

Allowed prefixes: `feat:`, `fix:`, `docs:`, `chore:`, `refactor:`, `test:`, `ci:`, `perf:`, `build:`, `style:` (no scopes like `docs(site):` and no `release:` prefix).

```
feat: add modulate:make-contract command

• Add MakeContractCommand extending Illuminate\Console\Command
• Add contract stub and feature test coverage
```

Both `• ` and `- ` bullet prefixes are accepted in the body. Indented continuation lines (2+ spaces) and standard Git trailers (`Co-authored-by:`, `Signed-off-by:`, `Reviewed-by:`, `BREAKING CHANGE:`, `Refs:`, `Fixes:`, `Closes:`) are also allowed. Merge commits, `Revert "..."`, and Dependabot commits in CI are exempt.

---

## Reporting Bugs

Open an issue with:
- Laravel version
- PHP version
- Modulate version
- The command you ran
- The full error output
- What you expected vs what happened

---

## Security

To report a security vulnerability privately, please follow [SECURITY.md](../SECURITY.md) rather than opening a public issue.

---

## Code of Conduct

Be respectful. Constructive criticism of code is welcome. Personal attacks are not.
