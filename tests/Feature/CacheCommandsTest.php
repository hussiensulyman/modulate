<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Modulate\ModulateServiceProvider;
use Modulate\Support\ProviderManifest;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class CacheCommandsTest extends TestCase
{
    private Filesystem $files;

    private string $cachePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->cachePath = storage_path('framework/testing/modulate-cache-test.php');
        config()->set('modulate.cache_path', $this->cachePath);
        @unlink($this->cachePath);
        $this->files->deleteDirectory(app_path('Modules'));
    }

    protected function tearDown(): void
    {
        @unlink($this->cachePath);
        $this->files->deleteDirectory(app_path('Modules'));

        parent::tearDown();
    }

    public function test_cache_and_clear_commands_manage_provider_manifest(): void
    {
        $base = app_path('Modules/Billing');
        $this->files->ensureDirectoryExists($base);
        $this->files->put(
            $base.'/BillingServiceProvider.php',
            "<?php\nnamespace App\\Modules\\Billing;\nclass BillingServiceProvider {}\n"
        );

        $this->artisan('modulate:cache')
            ->expectsOutputToContain('Cached 1 module provider(s)')
            ->assertExitCode(0);

        $manifest = ProviderManifest::fromConfig();
        $this->assertTrue($manifest->exists());
        $this->assertSame(['App\\Modules\\Billing\\BillingServiceProvider'], $manifest->load());

        // Cached manifest takes precedence over filesystem scan.
        $this->files->deleteDirectory($base);
        $this->assertSame(
            ['App\\Modules\\Billing\\BillingServiceProvider'],
            ModulateServiceProvider::discoverProviders()
        );

        $this->artisan('modulate:clear')
            ->expectsOutputToContain('Cleared module provider cache')
            ->assertExitCode(0);

        $this->assertFalse($manifest->exists());
    }

    public function test_all_concrete_command_classes_are_listed_in_static_registry(): void
    {
        $commandsDir = dirname(__DIR__, 2).'/src/Commands';
        $finder = (new Finder)->files()->depth('== 0')->name('*Command.php')->in($commandsDir);

        $found = [];
        foreach ($finder as $file) {
            $class = 'Modulate\\Commands\\'.$file->getBasename('.php');
            if (class_exists($class) && ! (new \ReflectionClass($class))->isAbstract()) {
                $found[] = $class;
            }
        }

        sort($found);
        $registered = ModulateServiceProvider::COMMANDS;
        sort($registered);

        $this->assertSame($found, $registered);
        $this->assertCount(29, $registered);
    }
}
