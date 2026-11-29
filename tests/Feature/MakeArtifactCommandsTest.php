<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

class MakeArtifactCommandsTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem();
        $this->files->deleteDirectory(app_path('Modules'));
        $this->files->deleteDirectory(base_path('tests/E2E'));
        $this->artisan('modulate:make', ['name' => 'Course'])->assertExitCode(0);
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory(app_path('Modules'));
        $this->files->deleteDirectory(base_path('tests/E2E'));

        parent::tearDown();
    }

    public function test_make_controller_supports_split_flat_and_http_structures(): void
    {
        $this->artisan('modulate:make-controller', [
            'module' => 'Course',
            'name' => 'Lesson',
            '--api' => true,
        ])->assertExitCode(0);

        $this->assertFileExists(app_path('Modules/Course/Controllers/Api/LessonController.php'));

        $this->artisan('modulate:make-controller', [
            'module' => 'Course',
            'name' => 'OverviewController',
            '--web' => true,
        ])->assertExitCode(0);

        $this->assertFileExists(app_path('Modules/Course/Controllers/Web/OverviewController.php'));

        config()->set('modulate.controllers_structure', 'flat');
        $this->artisan('modulate:make-controller', [
            'module' => 'Course',
            'name' => 'Catalog',
        ])->assertExitCode(0);
        $this->assertFileExists(app_path('Modules/Course/Controllers/CatalogController.php'));

        config()->set('modulate.controllers_structure', 'http');
        $this->artisan('modulate:make-controller', [
            'module' => 'Course',
            'name' => 'Syllabus',
        ])->assertExitCode(0);
        $httpPath = app_path('Modules/Course/Http/Controllers/SyllabusController.php');
        $this->assertFileExists($httpPath);
        $this->assertStringContainsString('namespace App\\Modules\\Course\\Http\\Controllers;', (string) file_get_contents($httpPath));
    }

    public function test_make_model_generates_model_and_optional_migration(): void
    {
        $this->artisan('modulate:make-model', [
            'module' => 'Course',
            'name' => 'Lesson',
            '--migration' => true,
        ])->assertExitCode(0);

        $this->assertFileExists(app_path('Modules/Course/Models/Lesson.php'));

        $migrations = glob(app_path('Modules/Course/Migrations/*_create_lessons_table.php')) ?: [];
        $this->assertCount(1, $migrations);
    }

    public function test_make_dto_action_request_resource_policy_and_enum_commands(): void
    {
        $this->artisan('modulate:make-dto', ['module' => 'Course', 'name' => 'CourseData'])->assertExitCode(0);
        $this->artisan('modulate:make-action', ['module' => 'Course', 'name' => 'PublishCourse'])->assertExitCode(0);
        $this->artisan('modulate:make-request', ['module' => 'Course', 'name' => 'StoreCourse'])->assertExitCode(0);
        $this->artisan('modulate:make-resource', ['module' => 'Course', 'name' => 'Lesson'])->assertExitCode(0);
        $this->artisan('modulate:make-policy', ['module' => 'Course', 'name' => 'Lesson'])->assertExitCode(0);
        $this->artisan('modulate:make-enum', ['module' => 'Course', 'name' => 'Difficulty'])->assertExitCode(0);

        $base = app_path('Modules/Course');
        $this->assertFileExists($base.'/DTOs/CourseData.php');
        $this->assertFileExists($base.'/Actions/PublishCourse.php');
        $this->assertFileExists($base.'/Requests/StoreCourseRequest.php');
        $this->assertFileExists($base.'/Resources/LessonResource.php');
        $this->assertFileExists($base.'/Policies/LessonPolicy.php');
        $this->assertFileExists($base.'/Enums/Difficulty.php');
    }

    public function test_make_test_supports_unit_feature_e2e_dusk_and_framework_config(): void
    {
        config()->set('modulate.testing', 'pest');

        $this->artisan('modulate:make-test', ['module' => 'Course', 'name' => 'Enrollment', '--unit' => true])->assertExitCode(0);
        $this->artisan('modulate:make-test', ['module' => 'Course', 'name' => 'Publishing', '--feature' => true])->assertExitCode(0);
        $this->artisan('modulate:make-test', ['module' => 'Course', 'name' => 'CheckoutFlow', '--e2e' => true])->assertExitCode(0);
        $this->artisan('modulate:make-test', ['module' => 'Course', 'name' => 'PlayerBrowser', '--dusk' => true])->assertExitCode(0);

        $base = app_path('Modules/Course/Tests');
        $this->assertStringContainsString("it('", (string) file_get_contents($base.'/Unit/EnrollmentTest.php'));
        $this->assertStringContainsString("it('", (string) file_get_contents($base.'/Feature/PublishingTest.php'));
        $this->assertStringContainsString("it('", (string) file_get_contents($base.'/E2E/CheckoutFlowTest.php'));
        $this->assertStringContainsString('extends DuskTestCase', (string) file_get_contents($base.'/E2E/PlayerBrowserTest.php'));

        config()->set('modulate.testing', 'phpunit');
        $this->artisan('modulate:make-test', ['module' => 'Course', 'name' => 'Grading', '--unit' => true])->assertExitCode(0);
        $this->assertStringContainsString('extends TestCase', (string) file_get_contents($base.'/Unit/GradingTest.php'));
    }

    public function test_artifact_generators_fail_when_target_module_does_not_exist(): void
    {
        $this->artisan('modulate:make-dto', ['module' => 'Missing', 'name' => 'GhostData'])
            ->assertExitCode(1);
        $this->artisan('modulate:make-controller', ['module' => 'Missing', 'name' => 'Ghost'])
            ->assertExitCode(1);
    }
}
