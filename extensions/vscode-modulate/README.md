# Modulate VS Code Extension

The Modulate extension highlights architecture violations in your editor using inline diagnostics (red squiggles).

## Features

- Runs `php artisan modulate:check --json` automatically when PHP files are saved.
- Adds diagnostics for each violation with exact file, line, and column mapping.
- Provides detailed hover messages that include violation type and suggested fix.
- Includes the `Modulate: Run Architecture Check` command for manual checks.
- Supports custom PHP binaries, Laravel Sail, and Docker Compose via `modulate.command`.

## Configuration

| Setting | Default | Description |
| --- | --- | --- |
| `modulate.command` | `"php artisan modulate:check --json"` | Command used to execute Modulate checks (e.g. `"./vendor/bin/sail artisan modulate:check --json"` or `"docker compose exec -T app php artisan modulate:check --json"`). |
| `modulate.useAst` | `false` | Appends `--use-ast` for deep AST static analysis. |

Example `.vscode/settings.json` for Laravel Sail:

```json
{
  "modulate.command": "./vendor/bin/sail artisan modulate:check --json",
  "modulate.useAst": true
}
```

## Development

```bash
npm install
npm run lint
npm test
```

Then press `F5` in VS Code to launch an Extension Development Host.
