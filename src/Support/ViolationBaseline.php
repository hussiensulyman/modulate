<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Filesystem\Filesystem;

class ViolationBaseline
{
    public const DEFAULT_FILENAME = 'modulate-baseline.json';

    /**
     * @param array<int, array{type: string, file: string, line: int, column: int, message: string, fix: ?string}> $violations
     */
    public function write(array $violations, string $path): int
    {
        $grouped = [];

        foreach ($violations as $violation) {
            $key = $this->signature($violation);
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'type' => $violation['type'],
                    'file' => $violation['file'],
                    'message' => $violation['message'],
                    'count' => 0,
                ];
            }

            $grouped[$key]['count']++;
        }

        ksort($grouped);

        $payload = [
            'version' => 1,
            'entries' => array_values($grouped),
        ];

        $files = new Filesystem();
        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        return count($violations);
    }

    /**
     * @param array<int, array{type: string, file: string, line: int, column: int, message: string, fix: ?string}> $violations
     *
     * @return array{violations: array<int, array{type: string, file: string, line: int, column: int, message: string, fix: ?string}>, suppressed: int}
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

        $allowance = [];
        foreach ($decoded['entries'] as $entry) {
            if (! is_array($entry) || ! isset($entry['type'], $entry['file'], $entry['message'])) {
                continue;
            }

            $key = $this->signature([
                'type' => (string) $entry['type'],
                'file' => (string) $entry['file'],
                'message' => (string) $entry['message'],
            ]);
            $count = isset($entry['count']) && is_numeric($entry['count']) ? max(1, (int) $entry['count']) : 1;
            $allowance[$key] = ($allowance[$key] ?? 0) + $count;
        }

        $remaining = [];
        $suppressed = 0;

        foreach ($violations as $violation) {
            $key = $this->signature($violation);
            if (($allowance[$key] ?? 0) > 0) {
                $allowance[$key]--;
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
     * @param array{type: string, file: string, message: string} $violation
     */
    private function signature(array $violation): string
    {
        $file = str_replace('\\', '/', $violation['file']);

        return $violation['type'].'|'.$file.'|'.$violation['message'];
    }
}
