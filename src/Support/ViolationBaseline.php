<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Filesystem\Filesystem;

class ViolationBaseline
{
    public const DEFAULT_FILENAME = 'modulate-baseline.json';

    /**
     * @param  array<int, array{type: string, file: string, line: int, column: int, target?: string, message: string, fix: ?string}>  $violations
     */
    public function write(array $violations, string $path): int
    {
        $grouped = [];

        foreach ($violations as $violation) {
            $key = $this->signatureV2($violation);
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'type' => $violation['type'],
                    'file' => $violation['file'],
                    'target' => $this->extractTarget($violation),
                    'message' => $violation['message'],
                    'count' => 0,
                ];
            }

            $grouped[$key]['count']++;
        }

        ksort($grouped);

        $payload = [
            'version' => 2,
            'entries' => array_values($grouped),
        ];

        $files = new Filesystem;
        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        return count($violations);
    }

    /**
     * Filter violations against a baseline file, throwing a RuntimeException on malformed JSON.
     *
     * @param  array<int, array{type: string, file: string, line: int, column: int, target?: string, message: string, fix: ?string}>  $violations
     * @return array{
     *   violations: array<int, array{type: string, file: string, line: int, column: int, target?: string, message: string, fix: ?string}>,
     *   suppressed: int,
     *   stale: array<int, array{type: string, file: string, target: string, message: string, count: int}>
     * }
     */
    public function filter(array $violations, string $path): array
    {
        if (! is_file($path)) {
            return ['violations' => $violations, 'suppressed' => 0, 'stale' => []];
        }

        $raw = (string) file_get_contents($path);
        $decoded = json_decode($raw, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException(sprintf(
                'Invalid baseline JSON in [%s]: %s',
                $path,
                json_last_error_msg()
            ));
        }

        if (! is_array($decoded) || ! isset($decoded['entries']) || ! is_array($decoded['entries'])) {
            throw new \RuntimeException(sprintf(
                'Invalid baseline format in [%s]: expected object with an "entries" array.',
                $path
            ));
        }

        $version = isset($decoded['version']) && is_numeric($decoded['version']) ? (int) $decoded['version'] : 1;
        $allowanceV2 = [];
        $allowanceV1 = [];
        $metaV2 = [];
        $metaV1 = [];

        foreach ($decoded['entries'] as $entry) {
            if (! is_array($entry) || ! isset($entry['type'], $entry['file'])) {
                continue;
            }

            $count = isset($entry['count']) && is_numeric($entry['count']) ? max(1, (int) $entry['count']) : 1;
            $type = (string) $entry['type'];
            $file = (string) $entry['file'];
            $message = isset($entry['message']) ? (string) $entry['message'] : '';

            if ($version >= 2 && isset($entry['target']) && is_string($entry['target']) && $entry['target'] !== '') {
                $target = $entry['target'];
                $keyV2 = $this->signatureV2([
                    'type' => $type,
                    'file' => $file,
                    'target' => $target,
                    'message' => $message,
                ]);
                $allowanceV2[$keyV2] = ($allowanceV2[$keyV2] ?? 0) + $count;
                $metaV2[$keyV2] ??= [
                    'type' => $type,
                    'file' => $file,
                    'target' => $target,
                    'message' => $message,
                ];

                continue;
            }

            if (isset($entry['message'])) {
                $keyV1 = $this->signatureV1([
                    'type' => $type,
                    'file' => $file,
                    'message' => $message,
                ]);
                $allowanceV1[$keyV1] = ($allowanceV1[$keyV1] ?? 0) + $count;
                $inferredTarget = $this->extractTarget([
                    'type' => $type,
                    'file' => $file,
                    'message' => $message,
                ]);
                $metaV1[$keyV1] ??= [
                    'type' => $type,
                    'file' => $file,
                    'target' => $inferredTarget,
                    'message' => $message,
                ];

                if ($inferredTarget !== '') {
                    $fallbackV2 = $this->signatureV2([
                        'type' => $type,
                        'file' => $file,
                        'target' => $inferredTarget,
                        'message' => $message,
                    ]);
                    $allowanceV2[$fallbackV2] = ($allowanceV2[$fallbackV2] ?? 0) + $count;
                    $metaV2[$fallbackV2] ??= [
                        'type' => $type,
                        'file' => $file,
                        'target' => $inferredTarget,
                        'message' => $message,
                    ];
                }
            }
        }

        $remaining = [];
        $suppressed = 0;

        foreach ($violations as $violation) {
            $keyV2 = $this->signatureV2($violation);
            $keyV1 = $this->signatureV1($violation);

            if (($allowanceV2[$keyV2] ?? 0) > 0) {
                $allowanceV2[$keyV2]--;
                $suppressed++;

                continue;
            }

            if (($allowanceV1[$keyV1] ?? 0) > 0) {
                $allowanceV1[$keyV1]--;
                $suppressed++;

                continue;
            }

            $remaining[] = $violation;
        }

        $stale = [];
        foreach ($allowanceV2 as $key => $leftover) {
            if ($leftover > 0 && isset($metaV2[$key])) {
                $stale[] = [
                    'type' => $metaV2[$key]['type'],
                    'file' => $metaV2[$key]['file'],
                    'target' => $metaV2[$key]['target'],
                    'message' => $metaV2[$key]['message'],
                    'count' => $leftover,
                ];
            }
        }

        return [
            'violations' => $remaining,
            'suppressed' => $suppressed,
            'stale' => $stale,
        ];
    }

    /**
     * Rewrite a baseline containing only violations that still exist (pruning stale entries).
     *
     * @param  array<int, array{type: string, file: string, line: int, column: int, target?: string, message: string, fix: ?string}>  $violations
     * @return array{kept: int, pruned: int}
     */
    public function prune(array $violations, string $path): array
    {
        $filtered = $this->filter($violations, $path);
        $staleCount = array_sum(array_map(static fn (array $item): int => $item['count'], $filtered['stale']));

        $keptViolations = [];
        $remainingIds = [];
        foreach ($filtered['violations'] as $v) {
            $sig = $this->signatureV2($v).'|'.$v['line'];
            $remainingIds[$sig] = ($remainingIds[$sig] ?? 0) + 1;
        }

        foreach ($violations as $v) {
            $sig = $this->signatureV2($v).'|'.$v['line'];
            if (($remainingIds[$sig] ?? 0) > 0) {
                $remainingIds[$sig]--;

                continue;
            }

            $keptViolations[] = $v;
        }

        $this->write($keptViolations, $path);

        return [
            'kept' => count($keptViolations),
            'pruned' => $staleCount,
        ];
    }

    /**
     * Canonical v2 signature keyed on violation identity (type|file|target),
     * normalizing import violation subtypes so regex and AST baselines stay interchangeable.
     *
     * @param  array{type: string, file: string, target?: string, message: string}  $violation
     */
    private function signatureV2(array $violation): string
    {
        $file = str_replace('\\', '/', $violation['file']);
        $type = $this->canonicalType($violation['type']);
        $target = $this->extractTarget($violation);

        return $type.'|'.$file.'|'.$target;
    }

    /**
     * Legacy v1 signature kept for backward compatibility with existing baseline files.
     *
     * @param  array{type: string, file: string, message: string}  $violation
     */
    private function signatureV1(array $violation): string
    {
        $file = str_replace('\\', '/', $violation['file']);

        return $violation['type'].'|'.$file.'|'.$violation['message'];
    }

    private function canonicalType(string $type): string
    {
        return match ($type) {
            'cross_module_import', 'direct_model_import', 'direct_service_import' => 'import',
            default => $type,
        };
    }

    /**
     * @param  array{type: string, file: string, target?: string, message: string}  $violation
     */
    private function extractTarget(array $violation): string
    {
        if (isset($violation['target']) && $violation['target'] !== '') {
            return $violation['target'];
        }

        $message = $violation['message'];
        if (preg_match('/:\s*([A-Za-z_][A-Za-z0-9_\\\\]+)\.?$/', $message, $match)) {
            return $match[1];
        }

        if (preg_match('/table\s+"([^"]+)"/i', $message, $match)) {
            return $match[1];
        }

        return $message;
    }
}
