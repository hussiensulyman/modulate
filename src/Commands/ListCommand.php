<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Foundation\Application;
use Modulate\Support\ModuleContext;
use Symfony\Component\Finder\Finder;

class ListCommand extends Command
{
    protected $signature = 'modulate:list';

    protected $description = 'List modules with contracts and status.';

    public function handle(): int
    {
        $context = ModuleContext::fromConfig();

        if (! $context->exists()) {
            $this->components->warn('No modules directory found.');

            return self::SUCCESS;
        }

        $configuredProviders = (array) config('modulate.providers', []);
        $rows = [];

        foreach ($context->discoverModules() as $moduleName) {
            $providerPath = $context->moduleProviderPath($moduleName);
            $providerClass = $context->moduleProviderClass($moduleName);

            $contracts = $this->moduleContracts($context->modulePath($moduleName).'/'.$context->contractsFolder());

            $status = 'Present';
            if (! is_file($providerPath)) {
                $status = 'Provider missing';
            } elseif (in_array($providerClass, $configuredProviders, true)) {
                $status = 'Configured';
            } elseif (
                $this->laravel instanceof Application
                && class_exists($providerClass)
                && $this->laravel->providerIsLoaded($providerClass)
            ) {
                $status = 'Loaded';
            }

            $rows[] = [
                $moduleName,
                $contracts === [] ? ' - ' : implode(PHP_EOL, $contracts),
                $status,
            ];
        }

        $this->table(['Module', 'Contracts', 'Status'], $rows);

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function moduleContracts(string $contractsPath): array
    {
        if (! is_dir($contractsPath)) {
            return [];
        }

        $finder = (new Finder)
            ->files()
            ->name('*Interface.php')
            ->in($contractsPath)
            ->sortByName();

        $contracts = [];

        foreach ($finder as $contractFile) {
            $contracts[] = $contractFile->getBasename('.php');
        }

        return $contracts;
    }
}
