<?php

declare(strict_types=1);

namespace Modulate;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Modulate\Commands\CacheCommand;
use Modulate\Commands\CheckCommand;
use Modulate\Commands\ClearCommand;
use Modulate\Commands\DeleteCommand;
use Modulate\Commands\DoctorCommand;
use Modulate\Commands\ExtractCommand;
use Modulate\Commands\GraphCommand;
use Modulate\Commands\HealthCommand;
use Modulate\Commands\InitCommand;
use Modulate\Commands\InstallCommand;
use Modulate\Commands\LintCommand;
use Modulate\Commands\ListCommand;
use Modulate\Commands\MakeActionCommand;
use Modulate\Commands\MakeCommand;
use Modulate\Commands\MakeContractCommand;
use Modulate\Commands\MakeControllerCommand;
use Modulate\Commands\MakeDtoCommand;
use Modulate\Commands\MakeEnumCommand;
use Modulate\Commands\MakeEventCommand;
use Modulate\Commands\MakeMigrationCommand;
use Modulate\Commands\MakeModelCommand;
use Modulate\Commands\MakePolicyCommand;
use Modulate\Commands\MakeRequestCommand;
use Modulate\Commands\MakeResourceCommand;
use Modulate\Commands\MakeServiceCommand;
use Modulate\Commands\MakeTestCommand;
use Modulate\Commands\MoveCommand;
use Modulate\Commands\PublishStubsCommand;
use Modulate\Commands\RenameCommand;
use Modulate\Support\ModuleContext;
use Modulate\Support\ProviderManifest;
use Symfony\Component\Finder\Finder;

class ModulateServiceProvider extends ServiceProvider
{
    /**
     * Explicit command registry avoids scanning src/Commands on every console boot.
     *
     * @var array<int, class-string>
     */
    public const COMMANDS = [
        CacheCommand::class,
        CheckCommand::class,
        ClearCommand::class,
        DeleteCommand::class,
        DoctorCommand::class,
        ExtractCommand::class,
        GraphCommand::class,
        HealthCommand::class,
        InitCommand::class,
        InstallCommand::class,
        LintCommand::class,
        ListCommand::class,
        MakeActionCommand::class,
        MakeCommand::class,
        MakeContractCommand::class,
        MakeControllerCommand::class,
        MakeDtoCommand::class,
        MakeEnumCommand::class,
        MakeEventCommand::class,
        MakeMigrationCommand::class,
        MakeModelCommand::class,
        MakePolicyCommand::class,
        MakeRequestCommand::class,
        MakeResourceCommand::class,
        MakeServiceCommand::class,
        MakeTestCommand::class,
        MoveCommand::class,
        PublishStubsCommand::class,
        RenameCommand::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/modulate.php', 'modulate');

        $this->app->singleton(ModuleContext::class, static fn (): ModuleContext => ModuleContext::fromConfig());

        foreach (self::discoverProviders() as $providerClass) {
            if (class_exists($providerClass)) {
                $this->app->register($providerClass);
            }
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands(self::COMMANDS);

            $this->publishes([
                dirname(__DIR__).'/config/modulate.php' => config_path('modulate.php'),
            ], 'modulate-config');

            $this->publishes([
                dirname(__DIR__).'/stubs/modulate' => base_path('stubs/modulate'),
            ], 'modulate-stubs');

            $this->publishes([
                dirname(__DIR__).'/config/modulate.php' => config_path('modulate.php'),
                dirname(__DIR__).'/stubs/modulate' => base_path('stubs/modulate'),
            ], 'modulate-install');
        }

        $checkOnOptimize = (bool) config('modulate.check_on_optimize', false);

        if (method_exists($this, 'optimizes')) {
            $this->optimizes(
                optimize: 'modulate:cache',
                clear: 'modulate:clear',
            );

            if ($checkOnOptimize) {
                $this->optimizes(optimize: 'modulate:check');
            }
        } elseif ($checkOnOptimize && $this->app->runningInConsole()) {
            Log::warning('modulate.check_on_optimize requires Laravel 11+ ServiceProvider::optimizes() and is ignored on Laravel 10.');
        }
    }

    /**
     * Resolve module service providers from the compiled manifest when present,
     * otherwise perform filesystem discovery according to config('modulate.discovery').
     *
     * @return array<int, class-string>
     */
    public static function discoverProviders(?ModuleContext $context = null, bool $ignoreManifest = false): array
    {
        if (! $ignoreManifest) {
            $manifest = ProviderManifest::fromConfig();
            $cached = $manifest->load();
            if ($cached !== null) {
                return $cached;
            }
        }

        /** @var array<int, class-string> $providers */
        $providers = (array) config('modulate.providers', []);
        $discoveryMode = (string) config('modulate.discovery', 'auto');

        if (! in_array($discoveryMode, ['auto', 'manual', 'hybrid'], true)) {
            Log::warning(sprintf(
                'Unknown modulate.discovery mode [%s]. Expected "auto" or "manual"; falling back to manual providers only.',
                $discoveryMode
            ));

            return array_values(array_unique($providers));
        }

        if ($discoveryMode === 'manual') {
            return array_values(array_unique($providers));
        }

        $resolvedContext = $context ?? ModuleContext::fromConfig();
        if (! $resolvedContext->exists()) {
            return array_values(array_unique($providers));
        }

        $finder = (new Finder)
            ->files()
            ->depth('== 1')
            ->name('*ServiceProvider.php')
            ->in($resolvedContext->root())
            ->sortByName();

        foreach ($finder as $file) {
            $moduleName = basename($file->getPath());
            $className = $file->getBasename('.php');
            /** @var class-string $providerClass */
            $providerClass = $resolvedContext->moduleNamespace($moduleName).'\\'.$className;
            $providers[] = $providerClass;
        }

        return array_values(array_unique($providers));
    }
}
