<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Support\ProviderManifest;

class ClearCommand extends Command
{
    protected $signature = 'modulate:clear';

    protected $description = 'Remove the cached module service provider manifest file.';

    public function handle(): int
    {
        $manifest = ProviderManifest::fromConfig();

        if ($manifest->clear()) {
            $this->components->info(sprintf('Cleared module provider cache [%s].', $manifest->path()));
        } else {
            $this->components->info('Module provider cache was already empty.');
        }

        return self::SUCCESS;
    }
}
