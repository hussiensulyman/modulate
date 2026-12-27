# GitHub Action: Modulate Lint

Modulate ships a reusable composite GitHub Action at:

`.github/actions/modulate-lint/action.yml`

This action runs `php artisan modulate:lint --ci --use-ast` under `bash -eo pipefail` (with `set +e`/`set -e` guarding soft-fail mode and all inputs passed via `env:` to prevent script injection). It works identically whether Modulate is installed from Packagist (`composer require hussiensulyman/modulate`) or a Composer path repository, as long as `composer install` has completed.

## Inputs

- `working-directory` (default: `./`)
- `config-path` (default: `''` — empty uses `config/modulate.php` automatically if published, or package defaults without failing zero-config repos)
- `fail-on-violations` (default: `'true'`)

## Usage

Blocking mode (recommended for CI):

```yaml
- name: Run Modulate lint
  uses: hussiensulyman/modulate/.github/actions/modulate-lint@v1.4.1
```

Optional non-blocking mode while migrating a legacy monolith:

```yaml
- name: Run Modulate lint (non-blocking)
  uses: hussiensulyman/modulate/.github/actions/modulate-lint@v1.4.1
  with:
    fail-on-violations: 'false'
```

Custom config file override:

```yaml
- name: Run Modulate lint (custom config)
  uses: hussiensulyman/modulate/.github/actions/modulate-lint@v1.4.1
  with:
    working-directory: ./backend
    config-path: config/modulate.php
```
