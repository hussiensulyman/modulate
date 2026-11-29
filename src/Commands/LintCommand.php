<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;

class LintCommand extends Command
{
    protected $signature = 'modulate:lint
        {--ci : Emit GitHub Actions annotations alongside table output}
        {--use-ast : Enable AST-based scanning when available}
        {--json : Output machine-readable JSON for IDEs and tooling}
        {--format=table : Output format: table, json, sarif}';

    protected $description = 'Alias of modulate:check for CI pipelines.';

    public function handle(): int
    {
        return (int) $this->call('modulate:check', [
            '--ci' => (bool) $this->option('ci'),
            '--use-ast' => (bool) $this->option('use-ast'),
            '--json' => (bool) $this->option('json'),
            '--format' => (string) ($this->option('format') ?: 'table'),
        ]);
    }
}
