<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;

class LintCommand extends Command
{
    protected $signature = 'modulate:lint
        {--ci : Emit GitHub Actions annotations alongside table output}
        {--use-ast : Enable AST-based scanning when available}
        {--no-ast : Disable AST-based scanning and force regex mode}
        {--json : Output machine-readable JSON for IDEs and tooling}
        {--format=table : Output format: table, json, sarif}
        {--generate-baseline : Save current violations to modulate-baseline.json}
        {--baseline= : Path to a baseline JSON file (auto-loads modulate-baseline.json if present)}
        {--no-baseline : Ignore any existing baseline file}';

    protected $description = 'Alias of modulate:check for CI pipelines.';

    public function handle(): int
    {
        $arguments = [
            '--ci' => (bool) $this->option('ci'),
            '--use-ast' => (bool) $this->option('use-ast'),
            '--no-ast' => (bool) $this->option('no-ast'),
            '--json' => (bool) $this->option('json'),
            '--format' => (string) ($this->option('format') ?: 'table'),
            '--generate-baseline' => (bool) $this->option('generate-baseline'),
            '--no-baseline' => (bool) $this->option('no-baseline'),
        ];

        $baseline = $this->option('baseline');
        if (is_string($baseline) && trim($baseline) !== '') {
            $arguments['--baseline'] = $baseline;
        }

        return (int) $this->call('modulate:check', $arguments);
    }
}
