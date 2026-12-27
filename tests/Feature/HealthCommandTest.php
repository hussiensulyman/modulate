<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\OutputStyle;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class HealthCommandTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->files->deleteDirectory(app_path('Modules'));

        $this->seedHealthyModule();
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory(app_path('Modules'));

        parent::tearDown();
    }

    public function test_health_outputs_success_table_for_valid_module(): void
    {
        $this->artisan('modulate:health')
            ->expectsOutputToContain('Module')
            ->expectsOutputToContain('Course')
            ->expectsOutputToContain('All modules passed health checks.')
            ->assertExitCode(0);
    }

    public function test_health_reports_failure_when_binding_is_missing(): void
    {
        $this->files->put(
            app_path('Modules/Course/CourseServiceProvider.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course;

use Illuminate\Support\ServiceProvider;

class CourseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/Routes/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/Migrations');
    }
}
PHP
        );

        $this->artisan('modulate:health')
            ->expectsOutputToContain('Course')
            ->expectsOutputToContain('Health check failed for one or more modules.')
            ->assertExitCode(1);
    }

    public function test_health_passes_for_shared_module_without_routes_or_migrations(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Course'));

        $shared = app_path('Modules/Shared');
        $this->files->ensureDirectoryExists($shared.'/DTOs');
        $this->files->put(
            $shared.'/SharedServiceProvider.php',
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Shared;

use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
}
PHP
        );

        $this->artisan('modulate:health')
            ->expectsOutputToContain('Shared')
            ->expectsOutputToContain('All modules passed health checks.')
            ->assertExitCode(0);
    }

    public function test_health_does_not_execute_blade_templates_or_unrelated_php_files(): void
    {
        $courseBase = app_path('Modules/Course');
        $markerFile = $courseBase.'/side_effect_ran.marker';

        $this->files->ensureDirectoryExists($courseBase.'/Resources/views');
        $this->files->put(
            $courseBase.'/Resources/views/dashboard.blade.php',
            "<?php echo 'BLADE_OUTPUT_LEAK'; ?>\n<div>Hello</div>\n"
        );

        $this->files->ensureDirectoryExists($courseBase.'/Support');
        $this->files->put(
            $courseBase.'/Support/SideEffect.php',
            "<?php\nfile_put_contents('{$markerFile}', 'ran');\necho 'SIDE_EFFECT_LEAK';\n"
        );

        $this->app->offsetUnset(OutputStyle::class);
        $buffer = new BufferedOutput;
        $exit = Artisan::call('modulate:health', [], $buffer);
        $output = $buffer->fetch();

        $this->assertSame(0, $exit);
        $this->assertStringNotContainsString('BLADE_OUTPUT_LEAK', $output);
        $this->assertStringNotContainsString('SIDE_EFFECT_LEAK', $output);
        $this->assertFileDoesNotExist($markerFile);
        $this->assertStringContainsString('All modules passed health checks.', $output);
    }

    public function test_health_does_not_re_register_already_registered_provider(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Course'));

        $base = app_path('Modules/AlreadyBooted');
        $this->files->ensureDirectoryExists($base.'/Routes');
        $this->files->ensureDirectoryExists($base.'/Migrations');
        $this->files->ensureDirectoryExists($base.'/Tests/Unit');

        $providerPath = $base.'/AlreadyBootedServiceProvider.php';
        $this->files->put(
            $providerPath,
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\AlreadyBooted;

use Illuminate\Support\ServiceProvider;

class AlreadyBootedServiceProvider extends ServiceProvider
{
    public static int $registerCalls = 0;

    public static int $bootCalls = 0;

    public function register(): void
    {
        self::$registerCalls++;
    }

    public function boot(): void
    {
        self::$bootCalls++;
        $this->loadRoutesFrom(__DIR__.'/Routes/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/Migrations');
    }
}
PHP
        );
        $this->files->put($base.'/Routes/routes.php', "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/health-already-booted', fn () => 'ok');\n");
        $this->files->put($base.'/Migrations/2026_01_01_000000_create_already_booted_table.php', "<?php\n\nreturn new class {};\n");
        $this->files->put($base.'/Tests/Unit/AlreadyBootedTest.php', "<?php\n\nnamespace App\\Modules\\AlreadyBooted\\Tests\\Unit;\n\nclass AlreadyBootedTest {}\n");

        require_once $providerPath;
        $providerClass = 'App\\Modules\\AlreadyBooted\\AlreadyBootedServiceProvider';
        $providerClass::$registerCalls = 0;
        $providerClass::$bootCalls = 0;

        $this->app->register($providerClass);

        $this->assertSame(1, $providerClass::$registerCalls);
        $this->assertSame(1, $providerClass::$bootCalls);

        $this->app->offsetUnset(OutputStyle::class);
        $buffer = new BufferedOutput;
        $exit = Artisan::call('modulate:health', [], $buffer);
        $output = $buffer->fetch();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('| Provider |', $output);
        $this->assertStringNotContainsString('| Boot |', $output);
        $this->assertStringContainsString('AlreadyBooted', $output);
        $this->assertStringContainsString('All modules passed health checks.', $output);
        $this->assertSame(1, $providerClass::$registerCalls);
        $this->assertSame(1, $providerClass::$bootCalls);
    }

    public function test_health_reports_binding_resolution_failure_reason(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Course'));

        $base = app_path('Modules/BrokenBinding');
        $this->files->ensureDirectoryExists($base.'/Contracts');
        $this->files->ensureDirectoryExists($base.'/Routes');
        $this->files->ensureDirectoryExists($base.'/Migrations');
        $this->files->ensureDirectoryExists($base.'/Tests/Unit');
        $this->files->put(
            $base.'/Contracts/BrokenServiceInterface.php',
            "<?php\nnamespace App\\Modules\\BrokenBinding\\Contracts;\ninterface BrokenServiceInterface {}\n"
        );
        $this->files->put(
            $base.'/BrokenBindingServiceProvider.php',
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\BrokenBinding;

use App\Modules\BrokenBinding\Contracts\BrokenServiceInterface;
use Illuminate\Support\ServiceProvider;

class BrokenBindingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BrokenServiceInterface::class, function (): never {
            throw new \RuntimeException('Missing API credentials for BrokenBinding');
        });
    }
}
PHP
        );
        $this->files->put($base.'/Routes/routes.php', "<?php\n");

        $this->app->offsetUnset(OutputStyle::class);
        $buffer = new BufferedOutput;
        $exit = Artisan::call('modulate:health', ['--resolve' => true], $buffer);
        $output = $buffer->fetch();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Cannot resolve BrokenServiceInterface: Missing API credentials for BrokenBinding', $output);

        $this->app->offsetUnset(OutputStyle::class);
        $jsonBuffer = new BufferedOutput;
        $jsonExit = Artisan::call('modulate:health', ['--json' => true, '--resolve' => true], $jsonBuffer);
        $payload = json_decode($jsonBuffer->fetch(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $jsonExit);
        $this->assertFalse($payload['healthy']);
        $this->assertArrayHasKey('provider', $payload['modules'][0]);
        $this->assertArrayNotHasKey('boot', $payload['modules'][0]);
        $this->assertStringContainsString('Missing API credentials for BrokenBinding', $payload['modules'][0]['errors'][0]);
    }

    public function test_health_respects_infrastructure_modules_config_and_optional_directories(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Course'));

        $core = app_path('Modules/Core');
        $this->files->ensureDirectoryExists($core.'/DTOs');
        $this->files->put(
            $core.'/CoreServiceProvider.php',
            "<?php\nnamespace App\\Modules\\Core;\nuse Illuminate\\Support\\ServiceProvider;\nclass CoreServiceProvider extends ServiceProvider {}\n"
        );

        config()->set('modulate.infrastructure_modules', ['Shared', 'Core']);

        try {
            $this->artisan('modulate:health')
                ->expectsOutputToContain('Core')
                ->expectsOutputToContain('All modules passed health checks.')
                ->assertExitCode(0);
        } finally {
            config()->set('modulate.infrastructure_modules', ['Shared']);
        }
    }

    public function test_health_does_not_duplicate_routes_on_live_router(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Course'));

        $base = app_path('Modules/RouteCheck');
        $this->files->ensureDirectoryExists($base.'/Routes');
        $this->files->ensureDirectoryExists($base.'/Migrations');
        $this->files->ensureDirectoryExists($base.'/Tests/Unit');
        $providerPath = $base.'/RouteCheckServiceProvider.php';
        $this->files->put(
            $providerPath,
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\RouteCheck;

use Illuminate\Support\ServiceProvider;

class RouteCheckServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/Routes/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/Migrations');
    }
}
PHP
        );
        $this->files->put($base.'/Routes/routes.php', "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/health-route-check', fn () => 'ok');\n");
        $this->files->put($base.'/Migrations/2026_01_01_000000_create_route_checks_table.php', "<?php\n\nreturn new class {};\n");
        $this->files->put($base.'/Tests/Unit/RouteCheckTest.php', "<?php\n\nnamespace App\\Modules\\RouteCheck\\Tests\\Unit;\n\nclass RouteCheckTest {}\n");

        require_once $providerPath;
        $this->app->register('App\\Modules\\RouteCheck\\RouteCheckServiceProvider');

        $before = $this->app['router']->getRoutes()->count();
        $this->assertGreaterThan(0, $before);

        $this->app->offsetUnset(OutputStyle::class);
        $buffer = new BufferedOutput;
        $exit = Artisan::call('modulate:health', [], $buffer);

        $after = $this->app['router']->getRoutes()->count();

        $this->assertSame(0, $exit);
        $this->assertSame($before, $after);
    }

    private function seedHealthyModule(): void
    {
        $base = app_path('Modules/Course');

        $this->files->ensureDirectoryExists($base.'/Contracts');
        $this->files->ensureDirectoryExists($base.'/Services');
        $this->files->ensureDirectoryExists($base.'/Routes');
        $this->files->ensureDirectoryExists($base.'/Migrations');
        $this->files->ensureDirectoryExists($base.'/Tests/Unit');

        $this->files->put(
            $base.'/Contracts/CourseServiceInterface.php',
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course\Contracts;

interface CourseServiceInterface
{
    public function find(int $id): array;
}
PHP
        );

        $this->files->put(
            $base.'/Services/CourseService.php',
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course\Services;

use App\Modules\Course\Contracts\CourseServiceInterface;

class CourseService implements CourseServiceInterface
{
    public function find(int $id): array
    {
        return ['id' => $id];
    }
}
PHP
        );

        $this->files->put(
            $base.'/CourseServiceProvider.php',
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course;

use Illuminate\Support\ServiceProvider;

class CourseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Modules\Course\Contracts\CourseServiceInterface::class, \App\Modules\Course\Services\CourseService::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/Routes/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/Migrations');
    }
}
PHP
        );

        $this->files->put($base.'/Routes/routes.php', "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/health-course', fn () => 'ok');\n");
        $this->files->put($base.'/Migrations/2026_01_01_000000_create_courses_table.php', "<?php\n\nreturn new class {};\n");
        $this->files->put($base.'/Tests/Unit/CourseTest.php', "<?php\n\nnamespace App\\Modules\\Course\\Tests\\Unit;\n\nclass CourseTest {}\n");
    }
}
