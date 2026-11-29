<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

class PublishStubsCommandTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem();
        $this->files->deleteDirectory(base_path('stubs/modulate'));
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory(base_path('stubs/modulate'));

        parent::tearDown();
    }

    public function test_publish_stubs_command_publishes_modulate_stubs(): void
    {
        $this->artisan('modulate:publish-stubs')
            ->assertExitCode(0);

        $this->assertFileExists(base_path('stubs/modulate/make/module-provider.stub'));
        $this->assertFileExists(base_path('stubs/modulate/make/service.stub'));
        $this->assertFileExists(base_path('stubs/modulate/shared-module-readme.stub'));
    }

    public function test_publish_stubs_command_supports_force_overwrite(): void
    {
        $this->artisan('modulate:publish-stubs')->assertExitCode(0);

        $target = base_path('stubs/modulate/make/service.stub');
        file_put_contents($target, '// custom stub');

        $this->artisan('modulate:publish-stubs', ['--force' => true])
            ->assertExitCode(0);

        $this->assertStringContainsString('class {{ ClassName }}', (string) file_get_contents($target));
    }
}
