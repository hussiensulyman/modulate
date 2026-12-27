<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\ModulateServiceProvider;
use Modulate\Support\ModuleContext;
use Modulate\Support\ProviderManifest;

class CacheCommand extends Command
{
    protected $signature = 'modulate:cache';

    protected $description = 'Compile discovered module service providers into a cached manifest file.';

    public function handle(): int
    {
        $context = ModuleContext::fromConfig();
        $providers = ModulateServiceProvider::discoverProviders($context, ignoreManifest: true);

        $manifest = ProviderManifest::fromConfig();
        $manifest->write($providers);

        $this->components->info(sprintf(
            'Cached %d module provider(s) to [%s].',
            count($providers),
            $manifest->path()
        ));

        return self::SUCCESS;
    }
}
