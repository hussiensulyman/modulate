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
     * @param  array<int, array{type: string, file: string, line: int, column: int, target?: string, message: string, fix: ?string}>  $violations
     * @return array{violations: array<int, array{type: string, file: string, line: int, column: int, target?: string, message: string, fix: ?string}>, suppressed: int}
     */
    public function filter(array $violations, string $path): array
    {
        if (! is_file($path)) {
            return ['violations' => $violations, 'suppressed' => 0];
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || ! isset($decoded['entries']) || ! is_array($decoded['entries'])) {
            return ['violations' => $violations, 'suppressed' => 0];
        }

        $version = isset($decoded['version']) && is_numeric($decoded['version']) ? (int) $decoded['version'] : 1;
        $allowanceV2 = [];
        $allowanceV1 = [];

        foreach ($decoded['entries'] as $entry) {
            if (! is_array($entry) || ! isset($entry['type'], $entry['file'])) {
                continue;
            }

            $count = isset($entry['count']) && is_numeric($entry['count']) ? max(1, (int) $entry['count']) : 1;

            if ($version >= 2 && isset($entry['target']) && is_string($entry['target']) && $entry['target'] !== '') {
                $keyV2 = $this->signatureV2([
                    'type' => (string) $entry['type'],
                    'file' => (string) $entry['file'],
                    'target' => $entry['target'],
                    'message' => isset($entry['message']) ? (string) $entry['message'] : '',
                ]);
                $allowanceV2[$keyV2] = ($allowanceV2[$keyV2] ?? 0) + $count;

                continue;
            }

            if (isset($entry['message'])) {
                $message = (string) $entry['message'];
                $keyV1 = $this->signatureV1([
                    'type' => (string) $entry['type'],
                    'file' => (string) $entry['file'],
                    'message' => $message,
                ]);
                $allowanceV1[$keyV1] = ($allowanceV1[$keyV1] ?? 0) + $count;

                // Also allow matching v1 entries against AST/regex variants when the class/target is inferable.
                $inferredTarget = $this->extractTarget([
                    'type' => (string) $entry['type'],
                    'file' => (string) $entry['file'],
                    'message' => $message,
                ]);
                if ($inferredTarget !== '') {
                    $fallbackV2 = $this->signatureV2([
                        'type' => (string) $entry['type'],
                        'file' => (string) $entry['file'],
                        'target' => $inferredTarget,
                        'message' => $message,
                    ]);
                    $allowanceV2[$fallbackV2] = ($allowanceV2[$fallbackV2] ?? 0) + $count;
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

        return [
            'violations' => $remaining,
            'suppressed' => $suppressed,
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
