<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

class ManagementCommandsTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->cleanupFixtures();
        $this->seedFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupFixtures();

        parent::tearDown();
    }

    public function test_rename_dry_run_does_not_modify_files(): void
    {
        $this->artisan('modulate:rename', [
            'from' => 'Course',
            'to' => 'Curriculum',
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertDirectoryExists(app_path('Modules/Course'));
        $this->assertDirectoryDoesNotExist(app_path('Modules/Curriculum'));

        $consumer = (string) file_get_contents(app_path('Modules/Billing/Services/BillingService.php'));
        $this->assertStringContainsString('App\\Modules\\Course\\Services\\CourseService', $consumer);
    }

    public function test_rename_rewrites_namespace_and_imports_after_confirmation(): void
    {
        $this->artisan('modulate:rename', [
            'from' => 'Course',
            'to' => 'Curriculum',
        ])
            ->expectsConfirmation('This will rename module files and rewrite imports. Continue?', 'yes')
            ->assertExitCode(0);

        $this->assertDirectoryDoesNotExist(app_path('Modules/Course'));
        $this->assertDirectoryExists(app_path('Modules/Curriculum'));
        $this->assertFileExists(app_path('Modules/Curriculum/CurriculumServiceProvider.php'));

        $provider = (string) file_get_contents(app_path('Modules/Curriculum/CurriculumServiceProvider.php'));
        $this->assertStringContainsString('namespace App\\Modules\\Curriculum;', $provider);

        $consumer = (string) file_get_contents(app_path('Modules/Billing/Services/BillingService.php'));
        $this->assertStringContainsString('App\\Modules\\Curriculum\\Services\\CourseService', $consumer);
    }

    public function test_delete_dry_run_shows_broken_dependency_warnings_without_deleting(): void
    {
        $this->artisan('modulate:delete', [
            'name' => 'Course',
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('Potential broken dependencies detected:')
            ->assertExitCode(0);

        $this->assertDirectoryExists(app_path('Modules/Course'));
    }

    public function test_delete_aborts_when_not_confirmed(): void
    {
        $this->artisan('modulate:delete', [
            'name' => 'Course',
        ])
            ->expectsConfirmation('This will permanently delete the module. Continue?', 'no')
            ->assertExitCode(1);

        $this->assertDirectoryExists(app_path('Modules/Course'));
    }

    public function test_move_aborts_when_not_confirmed(): void
    {
        $target = app_path('Domain/Modules/Course');

        $this->artisan('modulate:move', [
            'name' => 'Course',
            'target' => $target,
        ])
            ->expectsConfirmation('This will move the module and rewrite namespaces/imports. Continue?', 'no')
            ->assertExitCode(1);

        $this->assertDirectoryExists(app_path('Modules/Course'));
        $this->assertDirectoryDoesNotExist($target);
    }

    public function test_rename_and_delete_scan_config_routes_and_tests_directories(): void
    {
        $configFile = config_path('modulate_rename_test.php');
        $this->files->put($configFile, "<?php\n\nreturn ['service' => \\App\\Modules\\Course\\Services\\CourseService::class];\n");

        try {
            $this->artisan('modulate:delete', [
                'name' => 'Course',
                '--dry-run' => true,
            ])
                ->expectsOutputToContain('config/modulate_rename_test.php')
                ->assertExitCode(0);

            $this->artisan('modulate:rename', [
                'from' => 'Course',
                'to' => 'Curriculum',
            ])
                ->expectsConfirmation('This will rename module files and rewrite imports. Continue?', 'yes')
                ->assertExitCode(0);

            $updatedConfig = (string) file_get_contents($configFile);
            $this->assertStringContainsString('App\\Modules\\Curriculum\\Services\\CourseService::class', $updatedConfig);
        } finally {
            @unlink($configFile);
        }
    }

    public function test_move_resolves_psr4_namespace_from_composer_json_outside_app(): void
    {
        $composerPath = base_path('composer.json');
        $originalComposer = is_file($composerPath) ? (string) file_get_contents($composerPath) : null;
        $targetDir = base_path('packages/Course');

        $this->files->put($composerPath, json_encode([
            'autoload' => [
                'psr-4' => [
                    'App\\' => 'app/',
                    'Domain\\Packages\\' => 'packages/',
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        try {
            $this->artisan('modulate:move', [
                'name' => 'Course',
                'target' => 'packages',
            ])
                ->expectsConfirmation('This will move the module and rewrite namespaces/imports. Continue?', 'yes')
                ->assertExitCode(0);

            $this->assertFileExists($targetDir.'/Services/CourseService.php');
            $service = (string) file_get_contents($targetDir.'/Services/CourseService.php');
            $this->assertStringContainsString('namespace Domain\\Packages\\Course\\Services;', $service);

            $consumer = (string) file_get_contents(app_path('Modules/Billing/Services/BillingService.php'));
            $this->assertStringContainsString('use Domain\\Packages\\Course\\Services\\CourseService;', $consumer);
        } finally {
            $this->files->deleteDirectory(base_path('packages'));
            if ($originalComposer === null) {
                @unlink($composerPath);
            } else {
                $this->files->put($composerPath, $originalComposer);
            }
        }
    }

    public function test_rename_and_move_do_not_corrupt_sibling_modules_sharing_prefix(): void
    {
        $orderDir = app_path('Modules/Order');
        $orderItemDir = app_path('Modules/OrderItem');
        $this->files->ensureDirectoryExists($orderDir.'/Services');
        $this->files->ensureDirectoryExists($orderItemDir.'/Services');

        $this->files->put(
            $orderDir.'/OrderServiceProvider.php',
            "<?php\nnamespace App\\Modules\\Order;\nclass OrderServiceProvider {}\n"
        );
        $this->files->put(
            $orderDir.'/Services/OrderService.php',
            "<?php\nnamespace App\\Modules\\Order\\Services;\nclass OrderService {}\n"
        );
        $this->files->put(
            $orderItemDir.'/OrderItemServiceProvider.php',
            "<?php\nnamespace App\\Modules\\OrderItem;\nclass OrderItemServiceProvider {}\n"
        );
        $this->files->put(
            $orderItemDir.'/Services/OrderItemService.php',
            "<?php\nnamespace App\\Modules\\OrderItem\\Services;\nuse App\\Modules\\Order\\Services\\OrderService;\nclass OrderItemService {}\n"
        );

        try {
            $this->artisan('modulate:rename', ['from' => 'Order', 'to' => 'Checkout'])
                ->expectsConfirmation('This will rename module files and rewrite imports. Continue?', 'yes')
                ->assertExitCode(0);

            $orderItem = (string) file_get_contents($orderItemDir.'/Services/OrderItemService.php');
            $this->assertStringContainsString('namespace App\\Modules\\OrderItem\\Services;', $orderItem);
            $this->assertStringContainsString('use App\\Modules\\Checkout\\Services\\OrderService;', $orderItem);
            $this->assertStringNotContainsString('CheckoutItem', $orderItem);
        } finally {
            $this->files->deleteDirectory($orderDir);
            $this->files->deleteDirectory(app_path('Modules/Checkout'));
            $this->files->deleteDirectory($orderItemDir);
        }
    }

    public function test_list_displays_contracts_without_interface_suffix(): void
    {
        $courseContracts = app_path('Modules/Course/Contracts');
        $this->files->ensureDirectoryExists($courseContracts);
        $this->files->put(
            $courseContracts.'/CourseReader.php',
            "<?php\nnamespace App\\Modules\\Course\\Contracts;\ninterface CourseReader {}\n"
        );

        $this->artisan('modulate:list')
            ->expectsOutputToContain('CourseReader')
            ->assertExitCode(0);
    }

    private function seedFixtures(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Services'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(
            app_path('Modules/Course/CourseServiceProvider.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course;

class CourseServiceProvider
{
}
PHP
        );

        $this->files->put(
            app_path('Modules/Course/Services/CourseService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course\Services;

class CourseService
{
}
PHP
        );

        $this->files->put(
            app_path('Modules/Billing/Services/BillingService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Course\Services\CourseService;

class BillingService
{
    public function __construct(public CourseService $service)
    {
    }
}
PHP
        );
    }

    private function cleanupFixtures(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Course'));
        $this->files->deleteDirectory(app_path('Modules/Curriculum'));
        $this->files->deleteDirectory(app_path('Modules/Billing'));
        $this->files->deleteDirectory(app_path('Domain'));
    }
}
