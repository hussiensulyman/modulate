# Modulate VS Code Extension

The Modulate extension highlights architecture violations (`Error`) and heuristic DB warnings (`Warning`) in your editor using inline diagnostics.

## Features

- Runs `php artisan modulate:check --json` on PHP file save (debounced, skipping excluded directories like `Tests/`, `Migrations/`, `Resources/`, and `vendor/`).
- Supports multi-root workspaces by locating the Laravel project containing `artisan`.
- Enforces VS Code Workspace Trust (`capabilities.untrustedWorkspaces`) before executing workspace-configured commands.
- Maps both blocking violations (red squiggles) and heuristic DB warnings (yellow squiggles) across full line ranges when open.
- Provides a lightweight Quick Fix code action to re-run architecture checks and detailed hover messages with fix hints.
- Supports custom PHP binaries, Laravel Sail, and Docker Compose via `modulate.command` with configurable timeout cancellation (`modulate.timeoutMs`).

## Configuration

| Setting | Default | Description |
| --- | --- | --- |
| `modulate.command` | `"php artisan modulate:check --json"` | Command used to execute Modulate checks (e.g. `"./vendor/bin/sail artisan modulate:check --json"` or `"docker compose exec -T app php artisan modulate:check --json"`). |
| `modulate.useAst` | `true` | Appends `--use-ast` for deep AST static analysis. |
| `modulate.debounceMs` | `400` | Debounce delay (ms) before re-running checks after saving a PHP file. |
| `modulate.timeoutMs` | `30000` | Maximum execution time (ms) before cancelling the subprocess. |

Example `.vscode/settings.json` for Laravel Sail:

```json
{
  "modulate.command": "./vendor/bin/sail artisan modulate:check --json",
  "modulate.useAst": true,
  "modulate.debounceMs": 400,
  "modulate.timeoutMs": 45000
}
```

## Development

```bash
npm install
npm run lint
npm test
```

Then press `F5` in VS Code to launch an Extension Development Host.
