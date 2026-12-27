<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Router;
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

    protected $signature = 'modulate:health
        {--json : Output machine-readable JSON}
        {--no-resolve : Verify container bindings exist without instantiating services via make()}';

    protected $description = 'Verify each module provider, bindings, routes, migrations, and tests.';

    public function handle(): int
    {
        $context = ModuleContext::fromConfig();
        $analyzer = new ModuleAnalyzer($context);
        $modules = $analyzer->discoverModules();

        if ($modules === []) {
            if ((bool) $this->option('json')) {
                $this->line((string) json_encode(['modules' => [], 'healthy' => true], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::SUCCESS;
            }

            $this->components->warn('No modules found.');

            return self::SUCCESS;
        }

        $rows = [];
        $jsonModules = [];
        $moduleErrors = [];
        $hasFailures = false;

        foreach ($modules as $module) {
            $result = $this->inspectModule($module, $analyzer, $context);

            $rows[] = [
                $module,
                $result['provider'],
                $result['bindings'],
                $result['routes'],
                $result['migrations'],
                $result['tests'],
                $result['status'],
            ];

            $jsonModules[] = [
                'module' => $module,
                'provider' => $result['provider'],
                'bindings' => $result['bindings'],
                'routes' => $result['routes'],
                'migrations' => $result['migrations'],
                'tests' => $result['tests'],
                'status' => $result['status'] === '✓' ? 'pass' : 'fail',
                'errors' => $result['errors'],
            ];

            if ($result['errors'] !== []) {
                $moduleErrors[$module] = $result['errors'];
            }

            if ($result['status'] === '✗') {
                $hasFailures = true;
            }
        }

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode([
                'modules' => $jsonModules,
                'healthy' => ! $hasFailures,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $hasFailures ? self::FAILURE : self::SUCCESS;
        }

        $this->table(['Module', 'Provider', 'Bindings', 'Routes', 'Migrations', 'Tests', 'Status'], $rows);

        foreach ($moduleErrors as $module => $errors) {
            foreach ($errors as $error) {
                $this->line(sprintf('  [%s] %s', $module, $error));
            }
        }

        if ($hasFailures) {
            $this->components->error('Health check failed for one or more modules.');

            return self::FAILURE;
        }

        $this->components->info('All modules passed health checks.');

        return self::SUCCESS;
    }

    /**
     * @return array{provider: string, bindings: string, routes: string, migrations: string, tests: string, status: string, errors: array<int, string>}
     */
    private function inspectModule(string $module, ModuleAnalyzer $analyzer, ModuleContext $context): array
    {
        $providerClass = $analyzer->moduleProviderClass($module);
        $providerPath = $analyzer->moduleProviderPath($module);

        $autoloader = $this->createScopedAutoloader($module, $context);
        spl_autoload_register($autoloader);

        $providerOk = true;
        $bindingOk = true;
        $routesOk = true;
        $migrationsOk = true;
        $testsOk = true;
        $providerContent = '';
        $errors = [];

        try {
            if (! is_file($providerPath)) {
                $providerOk = false;
                $bindingOk = false;
                $errors[] = sprintf('Provider file not found: %s', basename($providerPath));
            } else {
                $providerContent = (string) file_get_contents($providerPath);

                if (! class_exists($providerClass)) {
                    $providerOk = false;
                    $bindingOk = false;
                    $errors[] = sprintf('Provider class not found: %s', $providerClass);
                } else {
                    $alreadyRegistered = $this->laravel instanceof Application
                        && $this->laravel->getProvider($providerClass) !== null;

                    // Register bindings only when the provider has not already been registered;
                    // never invoke boot() here because Laravel runs boot() during app startup.
                    if (! $alreadyRegistered) {
                        try {
                            $provider = new $providerClass($this->laravel);
                            if (method_exists($provider, 'register')) {
                                $provider->register();
                            }
                        } catch (\Throwable $error) {
                            $bindingOk = false;
                            $errors[] = sprintf('Binding registration failed: %s', $error->getMessage());
                        }
                    }
                }
            }

            if ($bindingOk) {
                $contractsFolder = $analyzer->contractsFolder();
                $shouldResolve = ! (bool) $this->option('no-resolve');
                foreach ($analyzer->moduleContractClasses($module) as $contractInfo) {
                    $contract = $contractInfo['short'];
                    $fqcn = $contractInfo['fqcn'];

                    if (
                        ! str_contains($providerContent, $contract.'::class')
                        && ! str_contains($providerContent, '\\'.$contractsFolder.'\\'.$contract)
                        && ! str_contains($providerContent, $fqcn)
                    ) {
                        $bindingOk = false;
                        $errors[] = sprintf('Missing binding reference for %s in %sServiceProvider.', $contract, $module);
                        break;
                    }

                    if (! $shouldResolve) {
                        if (! $this->laravel->bound($fqcn)) {
                            $bindingOk = false;
                            $errors[] = sprintf('Contract %s is not bound in the container.', $contract);
                            break;
                        }

                        continue;
                    }

                    try {
                        $this->laravel->make($fqcn);
                    } catch (\Throwable $error) {
                        $bindingOk = false;
                        $errors[] = sprintf('Cannot resolve %s: %s', $contract, $error->getMessage());
                        break;
                    }
                }
            }
        } finally {
            spl_autoload_unregister($autoloader);
        }

        $isInfrastructure = $context->isInfrastructureModule($module);
        $routesRequired = ! $isInfrastructure && (bool) config('modulate.module_routes', true);
        $routesPath = $analyzer->modulePath($module).'/Routes';
        $routeFiles = [];
        foreach (['web.php', 'api.php', 'routes.php'] as $routeFile) {
            $path = $routesPath.'/'.$routeFile;
            if (is_file($path)) {
                $routeFiles[] = $path;
            }
        }

        if ($routeFiles === []) {
            if (! $routesRequired) {
                $routesOk = true;
                $routesLabel = '—';
            } else {
                $routesOk = false;
                $routesLabel = '✗';
                $errors[] = 'Routes directory/file missing.';
            }
        } else {
            $routeError = $this->routesLoadError($routeFiles);
            if ($routeError !== null) {
                $routesOk = false;
                $routesLabel = '✗';
                $errors[] = sprintf('Route loading failed: %s', $routeError);
            } else {
                $routesOk = true;
                $routesLabel = '✓';
            }
        }

        $hasMigrationsDir = is_dir($analyzer->modulePath($module).'/Migrations');
        $migrationsRequired = ! $isInfrastructure && (bool) config('modulate.module_migrations', true);
        if ($hasMigrationsDir) {
            $migrationsOk = true;
            $migrationsLabel = '✓';
        } elseif (! $migrationsRequired) {
            $migrationsOk = true;
            $migrationsLabel = '—';
        } else {
            $migrationsOk = false;
            $migrationsLabel = '✗';
            $errors[] = 'Migrations directory missing.';
        }

        $hasTestsDir = is_dir($analyzer->modulePath($module).'/Tests');
        $testsRequired = ! $isInfrastructure && (bool) config('modulate.module_tests', true);
        if ($hasTestsDir) {
            $testsOk = true;
            $testsLabel = '✓';
        } elseif (! $testsRequired) {
            $testsOk = true;
            $testsLabel = '—';
        } else {
            $testsOk = false;
            $testsLabel = '✗';
            $errors[] = 'Tests directory missing.';
        }

        $status = ($providerOk && $bindingOk && $routesOk && $migrationsOk && $testsOk) ? '✓' : '✗';

        return [
            'provider' => $providerOk ? '✓' : '✗',
            'bindings' => $bindingOk ? '✓' : '✗',
            'routes' => $routesLabel,
            'migrations' => $migrationsLabel,
            'tests' => $testsLabel,
            'status' => $status,
            'errors' => $errors,
        ];
    }

    /**
     * Load route files into an isolated throwaway Router so running modulate:health
     * never duplicates routes on the live application router.
     *
     * @param  array<int, string>  $routeFiles
     */
    private function routesLoadError(array $routeFiles): ?string
    {
        $originalRouter = Route::getFacadeRoot();
        $container = $this->laravel instanceof Container ? $this->laravel : null;
        $hadContainerRouter = $container !== null && $container->bound('router');
        $originalContainerRouter = $hadContainerRouter ? $container->make('router') : null;
        $isolatedRouter = new Router(new Dispatcher($container), $container);
        Route::swap($isolatedRouter);
        if ($container !== null) {
            $container->instance('router', $isolatedRouter);
        }

        try {
            foreach ($routeFiles as $routeFile) {
                $isolatedRouter->middleware([])->group($routeFile);
            }

            return null;
        } catch (\Throwable $error) {
            return $error->getMessage();
        } finally {
            Route::swap($originalRouter);
            if ($container !== null && $hadContainerRouter) {
                $container->instance('router', $originalContainerRouter);
            }
        }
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
