<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Console\Command;
use Symfony\Component\Console\Helper\Table;

class CompatibilityScanner
{
    private ?Command $command;

    public function __construct(?Command $command = null)
    {
        $this->command = $command;
    }

    /**
     * Parse structured JSON compatibility registry (v2 default format).
     *
     * @return array<string, array{package: string, status: string, notes: string, action: string}>
     */
    public function parseCompatibilityJson(string $json): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            throw new \RuntimeException(sprintf('Invalid compatibility JSON: %s', json_last_error_msg()));
        }

        $items = isset($decoded['packages']) && is_array($decoded['packages'])
            ? $decoded['packages']
            : $decoded;

        $entries = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['package']) || ! is_string($item['package'])) {
                continue;
            }

            $package = strtolower(trim($item['package']));
            if ($package === '') {
                continue;
            }

            $entries[$package] = [
                'package' => $package,
                'status' => $this->normalizeStatus(isset($item['status']) && is_string($item['status']) ? $item['status'] : 'unknown'),
                'notes' => isset($item['notes']) && is_string($item['notes']) ? trim($item['notes']) : 'No additional notes.',
                'action' => isset($item['action']) && is_string($item['action']) ? trim($item['action']) : '-',
            ];
        }

        return $entries;
    }

    /**
     * @return array<string, array{package: string, status: string, notes: string, action: string}>
     */
    public function parseCompatibilityList(string $markdown): array
    {
        $entries = [];

        foreach ($this->extractFrontmatterBlocks($markdown) as $block) {
            $parsed = $this->parseSimpleYamlBlock($block);
            if (! isset($parsed['package'])) {
                continue;
            }

            $package = strtolower(trim($parsed['package']));
            if ($package === '') {
                continue;
            }

            $entries[$package] = [
                'package' => $package,
                'status' => $this->normalizeStatus($parsed['status'] ?? 'unknown'),
                'notes' => isset($parsed['notes']) ? trim($parsed['notes']) : 'No additional notes.',
                'action' => isset($parsed['action']) ? trim($parsed['action']) : '-',
            ];
        }

        return $entries;
    }

    /**
     * @param  array<int, string>  $installed
     * @param  array<string, array{package: string, status: string, notes: string, action: string}>  $compatibility
     * @return array<int, array{package: string, status: string, notes: string, action: string}>
     */
    public function checkInstalledPackages(array $installed, array $compatibility): array
    {
        $results = [];
        $installed = array_values(array_unique(array_map(static function (string $package): string {
            return strtolower(trim($package));
        }, $installed)));

        foreach ($installed as $package) {
            if ($package === '') {
                continue;
            }

            if (isset($compatibility[$package])) {
                $entry = $compatibility[$package];
                $results[] = [
                    'package' => $package,
                    'status' => $this->normalizeStatus($entry['status']),
                    'notes' => $entry['notes'],
                    'action' => $entry['action'],
                ];

                continue;
            }

            $results[] = [
                'package' => $package,
                'status' => 'unknown',
                'notes' => 'Package is not listed in docs/compatibility.md.',
                'action' => 'Review package docs and add compatibility metadata.',
            ];
        }

        usort($results, static fn (array $left, array $right): int => strcmp($left['package'], $right['package']));

        return $results;
    }

    /**
     * @param  array<int, array{package: string, status: string, notes: string, action: string}>  $results
     */
    public function renderTable(array $results): void
    {
        if (! $this->command instanceof Command) {
            return;
        }

        $rows = array_map(function (array $row): array {
            return [
                $row['package'],
                $this->colorizeStatus($row['status']),
                $row['notes'],
                $row['action'],
            ];
        }, $results);

        $table = new Table($this->command->getOutput());
        $table->setHeaders(['Package', 'Status', 'Notes', 'Action']);
        $table->setRows($rows);
        $table->render();
    }

    /**
     * @return array<int, string>
     */
    private function extractFrontmatterBlocks(string $markdown): array
    {
        $lines = preg_split('/\R/', $markdown) ?: [];
        $count = count($lines);
        $blocks = [];
        $index = 0;

        while ($index < $count) {
            if (! isset($lines[$index]) || trim((string) $lines[$index]) !== '---') {
                $index++;

                continue;
            }

            $end = $index + 1;
            while ($end < $count && trim((string) ($lines[$end] ?? '')) !== '---') {
                $end++;
            }

            if ($end < $count) {
                $blockLines = array_slice($lines, $index + 1, $end - $index - 1);
                $blocks[] = implode(PHP_EOL, $blockLines);
                $index = $end + 1;

                continue;
            }

            $index++;
        }

        return $blocks;
    }

    /**
     * @return array<string, string>
     */
    private function parseSimpleYamlBlock(string $block): array
    {
        $parsed = [];
        $lines = preg_split('/\R/', $block) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (! str_contains($line, ':')) {
                continue;
            }

            [$key, $value] = array_map('trim', explode(':', $line, 2));
            if ($key === '') {
                continue;
            }

            $value = trim($value, "\"'");
            $parsed[strtolower($key)] = $value;
        }

        return $parsed;
    }

    private function normalizeStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'ok', 'compatible', 'no-action-needed', 'no_action_needed' => 'compatible',
            'needs-setup', 'needs_setup', 'warning' => 'needs-setup',
            default => 'unknown',
        };
    }

    private function colorizeStatus(string $status): string
    {
        return match ($this->normalizeStatus($status)) {
            'compatible' => '<fg=green>✓ Compatible</>',
            'needs-setup' => '<fg=yellow>! Needs Setup</>',
            default => '<fg=red>? Unknown</>',
        };
    }
}
