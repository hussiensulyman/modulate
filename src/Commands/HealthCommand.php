<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ModuleContext;

class HealthCommand extends Command
{
    /**
     * Non-class directories that must never be autoloaded during health checks.
     *
     * @var array<int, string>
     */
    private const EXCLUDED_DIRECTORIES = [
        'resources',
        'views',
        'lang',
        'config',
        'routes',
        'migrations',
        'tests',
    ];

    protected $signature = 'modulate:health';

    protected $description = 'Boot each module in isolation and verify bindings, routes, migrations, and tests.';

    public function handle(): int
    {
        $context = ModuleContext::fromConfig();
        $analyzer = new ModuleAnalyzer($context);
        $modules = $analyzer->discoverModules();

        if ($modules === []) {
            $this->components->warn('No modules found.');

            return self::SUCCESS;
        }

        $rows = [];
        $hasFailures = false;

        foreach ($modules as $module) {
            $result = $this->inspectModule($module, $analyzer, $context);

            $rows[] = [
                $module,
                $result['boot'],
                $result['bindings'],
                $result['routes'],
                $result['migrations'],
                $result['tests'],
                $result['status'],
            ];

            if ($result['status'] === '✗') {
                $hasFailures = true;
            }
        }

        $this->table(['Module', 'Boot', 'Bindings', 'Routes', 'Migrations', 'Tests', 'Status'], $rows);

        if ($hasFailures) {
            $this->components->error('Health check failed for one or more modules.');

            return self::FAILURE;
        }

        $this->components->info('All modules passed health checks.');

        return self::SUCCESS;
    }

    /**
     * @return array{boot: string, bindings: string, routes: string, migrations: string, tests: string, status: string}
     */
    private function inspectModule(string $module, ModuleAnalyzer $analyzer, ModuleContext $context): array
    {
        $providerClass = $analyzer->moduleProviderClass($module);
        $providerPath = $analyzer->moduleProviderPath($module);

        $autoloader = $this->createScopedAutoloader($module, $context);
        spl_autoload_register($autoloader);

        $bootOk = true;
        $bindingOk = true;
        $routesOk = true;
        $migrationsOk = true;
        $testsOk = true;
        $providerContent = '';

        try {
            if (! is_file($providerPath)) {
                $bootOk = false;
                $bindingOk = false;
            } else {
                $providerContent = (string) file_get_contents($providerPath);

                if (! class_exists($providerClass)) {
                    $bootOk = false;
                    $bindingOk = false;
                } else {
                    $alreadyRegistered = $this->laravel instanceof Application
                        && $this->laravel->getProvider($providerClass) !== null;

                    if (! $alreadyRegistered) {
                        try {
                            $provider = new $providerClass($this->laravel);
                            if (method_exists($provider, 'register')) {
                                $provider->register();
                            }
                            if (method_exists($provider, 'boot')) {
                                $provider->boot();
                            }
                        } catch (\Throwable) {
                            $bootOk = false;
                            $bindingOk = false;
                        }
                    }
                }
            }

            if ($bindingOk) {
                $contractsFolder = $analyzer->contractsFolder();
                foreach ($analyzer->moduleContracts($module) as $contract) {
                    $fqcn = $analyzer->moduleNamespace($module).'\\'.$contractsFolder.'\\'.$contract;

                    if (
                        ! str_contains($providerContent, $contract.'::class')
                        && ! str_contains($providerContent, '\\'.$contractsFolder.'\\'.$contract)
                    ) {
                        $bindingOk = false;
                        break;
                    }

                    try {
                        $this->laravel->make($fqcn);
                    } catch (\Throwable) {
                        $bindingOk = false;
                        break;
                    }
                }
            }
        } finally {
            spl_autoload_unregister($autoloader);
        }

        $isSharedModule = strtolower($module) === 'shared';
        $routesPath = $analyzer->modulePath($module).'/Routes';
        $routeFiles = [];
        foreach (['web.php', 'api.php', 'routes.php'] as $routeFile) {
            $path = $routesPath.'/'.$routeFile;
            if (is_file($path)) {
                $routeFiles[] = $path;
            }
        }

        $routesLabel = '✓';
        if ($routeFiles === []) {
            if ($isSharedModule) {
                $routesOk = true;
                $routesLabel = '—';
            } else {
                $routesOk = false;
                $routesLabel = '✗';
            }
        } else {
            $routesOk = $this->routesLoadSafely($routeFiles);
            $routesLabel = $routesOk ? '✓' : '✗';
        }

        $hasMigrationsDir = is_dir($analyzer->modulePath($module).'/Migrations');
        $migrationsRequired = ! $isSharedModule && (bool) config('modulate.module_migrations', true);
        if ($hasMigrationsDir) {
            $migrationsOk = true;
            $migrationsLabel = '✓';
        } elseif (! $migrationsRequired) {
            $migrationsOk = true;
            $migrationsLabel = '—';
        } else {
            $migrationsOk = false;
            $migrationsLabel = '✗';
        }

        $hasTestsDir = is_dir($analyzer->modulePath($module).'/Tests');
        if ($hasTestsDir) {
            $testsOk = true;
            $testsLabel = '✓';
        } elseif ($isSharedModule) {
            $testsOk = true;
            $testsLabel = '—';
        } else {
            $testsOk = false;
            $testsLabel = '✗';
        }

        $status = ($bootOk && $bindingOk && $routesOk && $migrationsOk && $testsOk) ? '✓' : '✗';

        return [
            'boot' => $bootOk ? '✓' : '✗',
            'bindings' => $bindingOk ? '✓' : '✗',
            'routes' => $routesLabel,
            'migrations' => $migrationsLabel,
            'tests' => $testsLabel,
            'status' => $status,
        ];
    }

    /**
     * @param  array<int, string>  $routeFiles
     */
    private function routesLoadSafely(array $routeFiles): bool
    {
        $router = $this->laravel['router'];

        foreach ($routeFiles as $routeFile) {
            try {
                Route::middleware([])->group($routeFile);
            } catch (\Throwable) {
                return false;
            }
        }

        return $router !== null;
    }

    /**
     * Register a lazy PSR-4 fallback loader scoped strictly to the module's class files.
     * Never eagerly scans or executes Blade templates or non-class PHP files.
     *
     * @return \Closure(string): void
     */
    private function createScopedAutoloader(string $module, ModuleContext $context): \Closure
    {
        $modulePath = $context->modulePath($module);
        $prefix = $context->moduleNamespace($module).'\\';
        $excluded = self::EXCLUDED_DIRECTORIES;

        return static function (string $class) use ($prefix, $modulePath, $excluded): void {
            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            if ($relative === '' || str_ends_with(strtolower($relative), '.blade')) {
                return;
            }

            $firstSegment = strtolower(explode('/', $relative, 2)[0]);
            if (in_array($firstSegment, $excluded, true)) {
                return;
            }

            $candidate = ModuleContext::normalizePath($modulePath.'/'.$relative.'.php');
            if (str_ends_with(strtolower($candidate), '.blade.php')) {
                return;
            }

            $rootPrefix = rtrim($modulePath, '/').'/';
            if (! str_starts_with($candidate, $rootPrefix)) {
                return;
            }

            if (is_file($candidate)) {
                require_once $candidate;
            }
        };
    }
}
