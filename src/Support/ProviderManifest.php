<?php

declare(strict_types=1);

namespace Modulate\Support;

use Illuminate\Filesystem\Filesystem;

final class ProviderManifest
{
    public function __construct(
        private readonly string $path,
        private readonly Filesystem $files = new Filesystem,
    ) {}

    public static function fromConfig(): self
    {
        $configured = config('modulate.cache_path');
        $path = is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : base_path('bootstrap/cache/modulate.php');

        return new self($path);
    }

    public function path(): string
    {
        return $this->path;
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * @return array<int, class-string>|null
     */
    public function load(): ?array
    {
        if (! $this->exists()) {
            return null;
        }

        $loaded = require $this->path;
        if (! is_array($loaded)) {
            return null;
        }

        /** @var array<int, class-string> $providers */
        $providers = array_values(array_filter(
            $loaded,
            static fn (mixed $item): bool => is_string($item) && $item !== ''
        ));

        return $providers;
    }

    /**
     * Atomically write the compiled provider manifest to disk.
     *
     * @param  array<int, class-string>  $providers
     */
    public function write(array $providers): void
    {
        $providers = array_values(array_unique($providers));
        $this->files->ensureDirectoryExists(dirname($this->path));

        $content = "<?php\n\n// Compiled by php artisan modulate:cache. Do not edit manually.\nreturn ".var_export($providers, true).";\n";
        $tmpPath = $this->path.'.'.uniqid('tmp', true);

        $this->files->put($tmpPath, $content);
        if (! @rename($tmpPath, $this->path)) {
            $this->files->put($this->path, $content);
            @unlink($tmpPath);
        }
    }

    public function clear(): bool
    {
        if (! $this->exists()) {
            return false;
        }

        return $this->files->delete($this->path);
    }
}
