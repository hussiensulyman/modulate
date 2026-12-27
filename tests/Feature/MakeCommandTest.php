<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

class MakeCommandTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->cleanupModules();
        $this->files->deleteDirectory(base_path('tests/E2E'));
    }

    protected function tearDown(): void
    {
        $this->cleanupModules();
        $this->files->deleteDirectory(base_path('tests/E2E'));

        parent::tearDown();
    }

    public function test_make_creates_default_module_structure_and_root_e2e_once(): void
    {
        $this->artisan('modulate:make', ['name' => 'Course'])
            ->assertExitCode(0);

        $base = app_path('Modules/Course');

        $this->assertFileExists($base.'/CourseServiceProvider.php');
        $this->assertFileExists($base.'/Contracts/CourseServiceInterface.php');
        $this->assertFileExists($base.'/Services/CourseService.php');
        $this->assertFileExists($base.'/Models/Course.php');
        $this->assertFileExists($base.'/Controllers/Web/CourseWebController.php');
        $this->assertFileExists($base.'/Controllers/Api/CourseApiController.php');
        $this->assertFileExists($base.'/Routes/web.php');
        $this->assertFileExists($base.'/Routes/api.php');
        $this->assertFileExists($base.'/Events/CourseCreated.php');
        $this->assertFileExists($base.'/Listeners/HandleCourseCreated.php');
        $this->assertFileExists($base.'/Migrations');
        $this->assertFileExists($base.'/Tests/E2E/CourseE2ETest.php');

        $this->assertDirectoryExists(base_path('tests/E2E'));
        $this->assertFileExists(base_path('tests/E2E/README.md'));

        $provider = (string) file_get_contents($base.'/CourseServiceProvider.php');
        $this->assertStringContainsString('namespace App\\Modules\\Course;', $provider);
        $this->assertStringNotContainsString('{{ ModuleName }}', $provider);

        // Ensure root tests/E2E survives subsequent runs and is not recreated destructively.
        $this->artisan('modulate:make', ['name' => 'Billing'])
            ->assertExitCode(0);

        $this->assertDirectoryExists(base_path('tests/E2E'));
        $this->assertFileExists(base_path('tests/E2E/README.md'));
    }

    public function test_make_with_minimal_generates_single_route_and_skips_optional_defaults(): void
    {
        $this->artisan('modulate:make', ['name' => 'Billing', '--minimal' => true])
            ->assertExitCode(0);

        $base = app_path('Modules/Billing');

        $this->assertFileExists($base.'/Routes/routes.php');
        $this->assertFileDoesNotExist($base.'/Routes/web.php');
        $this->assertFileDoesNotExist($base.'/Routes/api.php');
        $this->assertDirectoryDoesNotExist($base.'/Events');
        $this->assertDirectoryDoesNotExist($base.'/Listeners');
        $this->assertDirectoryDoesNotExist($base.'/Resources');
    }

    public function test_make_with_api_only_skips_web_controller_and_web_routes(): void
    {
        $this->artisan('modulate:make', ['name' => 'Catalog', '--api-only' => true])
            ->assertExitCode(0);

        $base = app_path('Modules/Catalog');

        $this->assertFileExists($base.'/Controllers/Api/CatalogApiController.php');
        $this->assertDirectoryDoesNotExist($base.'/Controllers/Web');
        $this->assertFileExists($base.'/Routes/api.php');
        $this->assertFileDoesNotExist($base.'/Routes/web.php');
    }

    public function test_make_with_add_and_skip_combinations(): void
    {
        $this->artisan('modulate:make', [
            'name' => 'Academy',
            '--add' => 'repositories,actions,dtos,enums,policies,dusk',
            '--skip' => 'events,listeners,e2e',
        ])->assertExitCode(0);

        $base = app_path('Modules/Academy');

        $this->assertFileExists($base.'/Contracts/AcademyRepositoryInterface.php');
        $this->assertDirectoryExists($base.'/Repositories');
        $this->assertFileExists($base.'/Actions/AcademyAction.php');
        $this->assertFileExists($base.'/DTOs/AcademyData.php');
        $this->assertFileExists($base.'/Enums/AcademyStatus.php');
        $this->assertFileExists($base.'/Policies/AcademyPolicy.php');

        $this->assertDirectoryDoesNotExist($base.'/Events');
        $this->assertDirectoryDoesNotExist($base.'/Listeners');
        $this->assertDirectoryDoesNotExist($base.'/Tests/E2E');
        $this->assertFileDoesNotExist($base.'/Tests/E2E/AcademyDuskTest.php');
    }

    public function test_make_with_add_dusk_generates_dusk_test_when_e2e_enabled(): void
    {
        $this->artisan('modulate:make', [
            'name' => 'Portal',
            '--add' => 'dusk',
        ])->assertExitCode(0);

        $base = app_path('Modules/Portal');

        $this->assertFileExists($base.'/Tests/E2E/PortalE2ETest.php');
        $this->assertFileExists($base.'/Tests/E2E/PortalDuskTest.php');
        $dusk = (string) file_get_contents($base.'/Tests/E2E/PortalDuskTest.php');
        $this->assertStringContainsString('extends DuskTestCase', $dusk);
        $this->assertStringContainsString('Laravel\\Dusk\\Browser', $dusk);
    }

    public function test_make_generated_module_binds_service_and_passes_health_and_check(): void
    {
        $this->artisan('modulate:make', ['name' => 'Classroom'])
            ->assertExitCode(0);

        $base = app_path('Modules/Classroom');
        $provider = (string) file_get_contents($base.'/ClassroomServiceProvider.php');
        $service = (string) file_get_contents($base.'/Services/ClassroomService.php');

        $this->assertStringContainsString('ClassroomServiceInterface::class', $provider);
        $this->assertStringContainsString('ClassroomService::class', $provider);
        $this->assertStringContainsString('implements ClassroomServiceInterface', $service);

        $this->artisan('modulate:health')
            ->assertExitCode(0);

        $this->artisan('modulate:check')
            ->assertExitCode(0);
    }

    public function test_make_respects_contracts_folder_controllers_structure_testing_and_e2e_config(): void
    {
        config()->set('modulate.contracts_folder', 'Ports');
        config()->set('modulate.controllers_structure', 'flat');
        config()->set('modulate.testing', 'pest');
        config()->set('modulate.e2e', false);

        $this->artisan('modulate:make', ['name' => 'Billing'])
            ->assertExitCode(0);

        $base = app_path('Modules/Billing');

        $this->assertFileExists($base.'/Ports/BillingServiceInterface.php');
        $this->assertDirectoryDoesNotExist($base.'/Contracts');
        $this->assertFileExists($base.'/Controllers/BillingController.php');
        $this->assertDirectoryDoesNotExist($base.'/Controllers/Web');
        $this->assertDirectoryDoesNotExist($base.'/Controllers/Api');

        $unitTest = (string) file_get_contents($base.'/Tests/Unit/BillingServiceTest.php');
        $this->assertStringContainsString("it('", $unitTest);
        $this->assertStringContainsString('expect(true)->toBeTrue()', $unitTest);
        $this->assertStringNotContainsString('extends TestCase', $unitTest);

        $this->assertDirectoryDoesNotExist($base.'/Tests/E2E');
        $this->assertDirectoryDoesNotExist(base_path('tests/E2E'));

        config()->set('modulate.controllers_structure', 'http');
        config()->set('modulate.testing', 'phpunit');
        $this->artisan('modulate:make', ['name' => 'Catalog'])
            ->assertExitCode(0);

        $catalogBase = app_path('Modules/Catalog');
        $this->assertFileExists($catalogBase.'/Http/Controllers/CatalogController.php');
        $catalogController = (string) file_get_contents($catalogBase.'/Http/Controllers/CatalogController.php');
        $this->assertStringContainsString('namespace App\\Modules\\Catalog\\Http\\Controllers;', $catalogController);

        $catalogUnitTest = (string) file_get_contents($catalogBase.'/Tests/Unit/CatalogServiceTest.php');
        $this->assertStringContainsString('extends TestCase', $catalogUnitTest);

        // Route files must point to the exact flat/http controller class names.
        $billingWeb = (string) file_get_contents($base.'/Routes/web.php');
        $this->assertStringContainsString('App\\Modules\\Billing\\Controllers\\BillingController', $billingWeb);
        $this->assertStringContainsString("Route::get('/billing'", $billingWeb);

        $catalogWeb = (string) file_get_contents($catalogBase.'/Routes/web.php');
        $this->assertStringContainsString('App\\Modules\\Catalog\\Http\\Controllers\\CatalogController', $catalogWeb);
    }

    public function test_make_with_add_repositories_generates_bound_repository_and_passes_health_and_check(): void
    {
        $this->artisan('modulate:make', [
            'name' => 'Enrollment',
            '--add' => 'repositories',
        ])->assertExitCode(0);

        $base = app_path('Modules/Enrollment');
        $this->assertFileExists($base.'/Contracts/EnrollmentRepositoryInterface.php');
        $this->assertFileExists($base.'/Repositories/EnrollmentRepository.php');

        $provider = (string) file_get_contents($base.'/EnrollmentServiceProvider.php');
        $this->assertStringContainsString('EnrollmentRepositoryInterface::class, EnrollmentRepository::class', $provider);
        $this->assertStringContainsString("Route::middleware('web')->group", $provider);
        $this->assertStringContainsString("Route::middleware('api')->prefix('api')->group", $provider);

        $this->artisan('modulate:health')->assertExitCode(0);
        $this->artisan('modulate:check')->assertExitCode(0);
    }

    public function test_make_two_modules_do_not_collide_on_web_root_route(): void
    {
        $this->artisan('modulate:make', ['name' => 'Course'])->assertExitCode(0);
        $this->artisan('modulate:make', ['name' => 'Billing'])->assertExitCode(0);

        $courseWeb = (string) file_get_contents(app_path('Modules/Course/Routes/web.php'));
        $billingWeb = (string) file_get_contents(app_path('Modules/Billing/Routes/web.php'));

        $this->assertStringContainsString("Route::get('/course'", $courseWeb);
        $this->assertStringContainsString("Route::get('/billing'", $billingWeb);
    }

    private function cleanupModules(): void
    {
        $this->files->deleteDirectory(app_path('Modules'));
    }
}
