<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\ModulateServiceProvider;
use Symfony\Component\Console\Input\InputOption;

class PublishStubsCommand extends Command
{
    protected $name = 'modulate:publish-stubs';

    protected $description = 'Publish Modulate stub files for customization';

    public function handle(): int
    {
        $this->components->task('Publishing Modulate stubs', function (): void {
            $this->call('vendor:publish', [
                '--provider' => ModulateServiceProvider::class,
                '--tag' => 'modulate-stubs',
                '--force' => (bool) $this->option('force'),
            ]);
        });

        $this->components->info('Modulate stubs published to stubs/modulate/');

        return self::SUCCESS;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['force', 'f', InputOption::VALUE_NONE, 'Overwrite any existing stub files'],
        ];
    }
}
