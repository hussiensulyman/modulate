<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

class InitCommandTest extends TestCase
{
    private Filesystem $files;

    /**
     * @var array<string, string|null>
     */
    private array $backups = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;

        $this->backupFile(base_path('routes/web.php'));
        $this->backupFile(base_path('routes/api.php'));
        $this->backupFile(app_path('Models/User.php'));
        $this->backupFile(config_path('auth.php'));

        $this->files->ensureDirectoryExists(app_path('Models'));
        $this->files->ensureDirectoryExists(app_path('Http/Controllers'));
        $this->files->ensureDirectoryExists(app_path('Http/Middleware'));
        $this->files->ensureDirectoryExists(base_path('routes'));

        $this->files->put(base_path('routes/web.php'), "<?php\n\nRoute::get('/', fn () => 'ok');\n");
        $this->files->put(base_path('routes/api.php'), "<?php\n\nRoute::get('/ping', fn () => ['ok' => true]);\n");
        $this->files->put(app_path('Models/User.php'), "<?php\n\nnamespace App\\Models;\n\nclass User {}\n");

        if (file_exists(config_path('auth.php'))) {
            $auth = (string) $this->files->get(config_path('auth.php'));
            $auth = str_replace(
                "'model' => App\\\\Modules\\\\Auth\\\\Models\\\\User::class,",
                "'model' => App\\\\Models\\\\User::class,",
                $auth
            );
            $this->files->put(config_path('auth.php'), $auth);
        }

        $this->cleanupGenerated();
    }

    protected function tearDown(): void
    {
        $this->cleanupGenerated();

        foreach ($this->backups as $path => $content) {
            if ($content === null) {
                @unlink($path);

                continue;
            }

            $this->files->ensureDirectoryExists(dirname($path));
            $this->files->put($path, $content);
        }

        parent::tearDown();
    }

    public function test_init_dry_run_output_and_no_write(): void
    {
        $exit = $this->runInit(['--dry-run' => true]);
        $output = $this->consoleOutput();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Running in dry-run mode', $output);
        $this->assertStringContainsString('Step 1/8', $output);
        $this->assertStringContainsString('Dry-run complete. No changes were applied.', $output);
        $this->assertFalse(is_dir(app_path('Modules/Shared')));
        $this->assertFalse(is_dir(app_path('Modules/Auth')));
    }

    public function test_init_creates_modules_and_alias_in_default_mode(): void
    {
        $exit = $this->runInit();

        $this->assertSame(0, $exit);
        $this->assertDirectoryExists(app_path('Modules/Shared'));
        $this->assertDirectoryExists(app_path('Modules/Auth'));
        $this->assertFileExists(app_path('Modules/Auth/Models/User.php'));
        $this->assertFileExists(app_path('Models/User.php'));

        $aliasContent = (string) file_get_contents(app_path('Models/User.php'));
        $this->assertStringContainsString('class_alias', $aliasContent);
        $this->assertStringContainsString('App\\Modules\\Auth\\Models\\User', $aliasContent);
    }

    public function test_init_strict_removes_alias_and_updates_auth_config(): void
    {
        $exit = $this->runInit(['--strict' => true]);

        $this->assertSame(0, $exit);
        $this->assertFileExists(app_path('Modules/Auth/Models/User.php'));
        $this->assertFileDoesNotExist(app_path('Models/User.php'));

        if (file_exists(config_path('auth.php'))) {
            $auth = (string) file_get_contents(config_path('auth.php'));
            $this->assertStringContainsString('App\\Modules\\Auth\\Models\\User::class', $auth);
            $this->assertStringNotContainsString('App\\Models\\User::class', $auth);
            $this->assertStringNotContainsString('Illuminate\\Foundation\\Auth\\User::class', $auth);
        }
    }

    public function test_init_deletes_empty_controllers_dir_without_recreating_it(): void
    {
        $controllersDir = app_path('Http/Controllers');
        $backup = [];
        foreach (array_diff(scandir($controllersDir) ?: [], ['.', '..']) as $entry) {
            $file = $controllersDir.'/'.$entry;
            if (is_file($file)) {
                $backup[$file] = (string) file_get_contents($file);
                @unlink($file);
            }
        }

        try {
            $exit = $this->runInit();
            $this->assertSame(0, $exit);
            $this->assertDirectoryDoesNotExist($controllersDir);
        } finally {
            $this->files->ensureDirectoryExists($controllersDir);
            foreach ($backup as $file => $content) {
                $this->files->put($file, $content);
            }
        }
    }

    public function test_init_strict_updates_laravel_11_12_13_env_auth_model_default(): void
    {
        $authPath = config_path('auth.php');
        $this->files->ensureDirectoryExists(dirname($authPath));
        $this->files->put(
            $authPath,
            "<?php\n\nreturn ['providers' => ['users' => ['driver' => 'eloquent', 'model' => env('AUTH_MODEL', App\\Models\\User::class)]]];\n"
        );

        $exit = $this->runInit(['--strict' => true]);

        $this->assertSame(0, $exit);
        $updated = (string) file_get_contents($authPath);
        $this->assertStringContainsString("env('AUTH_MODEL', App\\Modules\\Auth\\Models\\User::class)", $updated);
    }

    public function test_init_skip_shared_flag(): void
    {
        $exit = $this->runInit(['--skip' => 'shared']);

        $this->assertSame(0, $exit);
        $this->assertDirectoryDoesNotExist(app_path('Modules/Shared'));
        $this->assertDirectoryExists(app_path('Modules/Auth'));
    }

    public function test_init_replaces_route_stubs_only_with_force_and_creates_middleware_readme(): void
    {
        $exit = $this->runInit();

        $this->assertSame(0, $exit);

        $web = (string) file_get_contents(base_path('routes/web.php'));
        $api = (string) file_get_contents(base_path('routes/api.php'));
        $readme = (string) file_get_contents(app_path('Http/Middleware/README.md'));

        // Without --force, existing routes are preserved.
        $this->assertStringContainsString("Route::get('/', fn () => 'ok');", $web);
        $this->assertStringContainsString("Route::get('/ping', fn () => ['ok' => true]);", $api);
        $this->assertStringContainsString('Global Middleware', $readme);

        // With --force, existing routes are backed up and replaced with stubs.
        $forcedExit = $this->runInit(['--force' => true]);
        $this->assertSame(0, $forcedExit);

        $webForced = (string) file_get_contents(base_path('routes/web.php'));
        $apiForced = (string) file_get_contents(base_path('routes/api.php'));
        $this->assertStringContainsString('Module routes are automatically loaded', $webForced);
        $this->assertStringContainsString('Module routes are automatically loaded', $apiForced);

        $backupDirs = glob(storage_path('modulate-init-backup-*')) ?: [];
        sort($backupDirs);
        $this->assertNotEmpty($backupDirs);
        $webBackup = null;
        foreach (array_reverse($backupDirs) as $dir) {
            if (is_file($dir.'/routes/web.php')) {
                $webBackup = $dir.'/routes/web.php';
                break;
            }
        }
        $this->assertNotNull($webBackup, 'Expected a routes/web.php backup inside '.implode(', ', $backupDirs));
        $this->assertStringContainsString("Route::get('/', fn () => 'ok');", (string) file_get_contents($webBackup));
    }

    public function test_init_preserves_existing_user_model_and_skips_second_run_without_force(): void
    {
        $this->files->put(
            app_path('Models/User.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    public function posts(): array
    {
        return [];
    }
}
PHP
        );

        $firstExit = $this->runInit();
        $this->assertSame(0, $firstExit);

        $authUserPath = app_path('Modules/Auth/Models/User.php');
        $this->assertFileExists($authUserPath);
        $migrated = (string) file_get_contents($authUserPath);
        $this->assertStringContainsString('namespace App\\Modules\\Auth\\Models;', $migrated);
        $this->assertStringContainsString('use HasApiTokens;', $migrated);
        $this->assertStringContainsString('public function posts(): array', $migrated);

        // Backup of original User model must exist.
        $backupDirs = glob(storage_path('modulate-init-backup-*')) ?: [];
        $this->assertNotEmpty($backupDirs);
        $this->assertFileExists($backupDirs[0].'/app/Models/User.php');
        $this->assertStringContainsString('namespace App\\Models;', (string) file_get_contents($backupDirs[0].'/app/Models/User.php'));

        // Second run without --force skips existing files and leaves migrated User untouched.
        $secondExit = $this->runInit();
        $secondOutput = $this->consoleOutput();
        $this->assertSame(0, $secondExit);
        $this->assertStringContainsString('skipped existing', $secondOutput);
        $this->assertStringContainsString('use HasApiTokens;', (string) file_get_contents($authUserPath));
        $this->assertStringContainsString('public function posts(): array', (string) file_get_contents($authUserPath));

        // --force must not clobber the already-migrated User model with a bare stub.
        $forcedExit = $this->runInit(['--force' => true]);
        $this->assertSame(0, $forcedExit);
        $this->assertStringContainsString('use HasApiTokens;', (string) file_get_contents($authUserPath));
        $this->assertStringContainsString('public function posts(): array', (string) file_get_contents($authUserPath));
    }

    public function test_init_scaffolds_shared_infrastructure_without_routes_or_models(): void
    {
        $exit = $this->runInit();

        $this->assertSame(0, $exit);

        $shared = app_path('Modules/Shared');
        $this->assertFileExists($shared.'/SharedServiceProvider.php');
        $this->assertFileExists($shared.'/DTOs/BaseDTO.php');
        $this->assertFileExists($shared.'/Exceptions/AppException.php');
        $this->assertFileExists($shared.'/Exceptions/ValidationException.php');
        $this->assertFileExists($shared.'/Exceptions/NotFoundException.php');
        $this->assertFileExists($shared.'/Enums/Status.php');
        $this->assertFileExists($shared.'/Http/BaseController.php');
        $this->assertFileExists($shared.'/Http/BaseRequest.php');
        $this->assertFileExists($shared.'/Http/BaseResource.php');
        $this->assertDirectoryExists($shared.'/Traits');
        $this->assertDirectoryExists($shared.'/Support');
        $this->assertDirectoryDoesNotExist($shared.'/Routes');
        $this->assertDirectoryDoesNotExist($shared.'/Models');
    }

    public function test_init_respects_custom_path_and_namespace_config(): void
    {
        config()->set('modulate.path', 'Domains');
        config()->set('modulate.namespace', 'App\\Domains');

        try {
            $exit = $this->runInit();

            $this->assertSame(0, $exit);
            $this->assertFileExists(app_path('Domains/Shared/DTOs/BaseDTO.php'));
            $this->assertFileExists(app_path('Domains/Auth/Models/User.php'));

            $user = (string) file_get_contents(app_path('Domains/Auth/Models/User.php'));
            $this->assertStringContainsString('namespace App\\Domains\\Auth\\Models;', $user);

            $alias = (string) file_get_contents(app_path('Models/User.php'));
            $this->assertStringContainsString('App\\Domains\\Auth\\Models\\User::class', $alias);
        } finally {
            $this->files->deleteDirectory(app_path('Domains'));
        }
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function runInit(array $options = []): int
    {
        return $this->app->make(Kernel::class)->call('modulate:init', $options);
    }

    private function consoleOutput(): string
    {
        return $this->app->make(Kernel::class)->output();
    }

    private function backupFile(string $path): void
    {
        $this->backups[$path] = file_exists($path) ? (string) file_get_contents($path) : null;
    }

    private function cleanupGenerated(): void
    {
        $this->files->deleteDirectory(app_path('Modules'));
        @unlink(app_path('Http/Middleware/README.md'));

        foreach ([app_path('Models/README.md'), app_path('Models/.gitkeep')] as $marker) {
            @unlink($marker);
        }

        foreach (glob(storage_path('modulate-init-backup-*')) ?: [] as $backupDir) {
            $this->files->deleteDirectory($backupDir);
        }
    }
}
