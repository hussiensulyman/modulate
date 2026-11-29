<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Support\ViolationScanner;

class CheckCommand extends Command
{
    protected $signature = 'modulate:check
        {--ci : Emit GitHub Actions annotations alongside table output}
        {--use-ast : Enable AST-based scanning when available}
        {--json : Output machine-readable JSON for IDEs and tooling}';

    protected $description = 'Scan modules for architecture and coupling violations.';

    public function handle(): int
    {
        $this->applyEnvConfigOverride();

        if ((bool) $this->option('use-ast')) {
            config()->set('modulate.use_ast', true);
        }

        $asJson = (bool) $this->option('json');
        $configuration = config('modulate.check_violations', true);

        if ($configuration === false) {
            if ($asJson) {
                $this->line((string) json_encode(['violations' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::SUCCESS;
            }

            $this->components->info('Violation checks are disabled by config: modulate.check_violations=false.');

            return self::SUCCESS;
        }

        $violations = (new ViolationScanner())->scan();

        $normalized = array_map(static function (array $violation): array {
            $relativeFile = str_replace(base_path().'/', '', str_replace('\\', '/', $violation['file']));

            return [
                'type' => $violation['type'],
                'file' => $relativeFile,
                'line' => (int) $violation['line'],
                'column' => (int) ($violation['column'] ?? 1),
                'message' => $violation['message'],
                'fix' => $violation['fix'] ?? null,
            ];
        }, $violations);

        if ($asJson) {
            $this->line((string) json_encode(['violations' => $normalized], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $normalized === [] ? self::SUCCESS : self::FAILURE;
        }

        if ($normalized === []) {
            $this->components->info('No violations detected.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('ci')) {
            foreach ($normalized as $violation) {
                $this->line(sprintf(
                    '::error file=%s,line=%d,col=%d::[%s] %s',
                    $violation['file'],
                    $violation['line'],
                    $violation['column'],
                    $violation['type'],
                    $violation['message']
                ));
            }
        }

        $rows = array_map(static function (array $violation): array {
            return [
                $violation['type'],
                $violation['file'],
                (string) $violation['line'],
                $violation['message'],
            ];
        }, $normalized);

        $this->table(['Type', 'File', 'Line', 'Message'], $rows);
        $this->components->error(sprintf('Found %d violation(s).', count($normalized)));

        return self::FAILURE;
    }

    private function applyEnvConfigOverride(): void
    {
        $envPath = getenv('MODULATE_CONFIG');
        if (! is_string($envPath) || trim($envPath) === '') {
            return;
        }

        $candidate = str_starts_with($envPath, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $envPath) === 1
            ? $envPath
            : base_path($envPath);

        if (! is_file($candidate)) {
            return;
        }

        $loaded = require $candidate;
        if (! is_array($loaded)) {
            return;
        }

        config()->set('modulate', array_merge((array) config('modulate', []), $loaded));
    }
}
