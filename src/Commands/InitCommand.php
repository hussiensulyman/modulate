<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Modulate\Support\ModuleContext;

class InitCommand extends Command
{
    protected $signature = 'modulate:init
        {--strict : Move User with no backward-compat alias}
        {--skip= : Comma-separated modules to skip, e.g. shared}
        {--force : Overwrite existing files (creating a backup first)}
        {--dry-run : Preview changes without writing files}';

    protected $description = 'Bootstrap modular structure in 8 ordered steps.';

    private Filesystem $files;

    private bool $dryRun = false;

    private bool $strict = false;

    private bool $force = false;

    private bool $authUserMigrated = false;

    private ?string $backupDir = null;

    /**
     * @var array<int, string>
     */
    private array $createdFiles = [];

    /**
     * @var array<int, string>
     */
    private array $updatedFiles = [];

    /**
     * @var array<int, string>
     */
    private array $skippedFiles = [];

    /**
     * @var array<int, string>
     */
    private array $backedUpFiles = [];

    /**
     * @var array<int, string>
     */
    private array $skip = [];

    public function __construct()
    {
        parent::__construct();
        $this->files = new Filesystem;
    }

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $this->strict = (bool) $this->option('strict');
        $this->force = (bool) $this->option('force');
        $this->authUserMigrated = false;
        $this->backupDir = null;
        $this->createdFiles = [];
        $this->updatedFiles = [];
        $this->skippedFiles = [];
        $this->backedUpFiles = [];
        $rawSkip = $this->option('skip');
        $this->skip = $this->parseSkip(is_string($rawSkip) ? $rawSkip : '');

        if ($this->dryRun) {
            $this->line('Running in dry-run mode. No files will be modified.');
        }

        $this->step(1, 'Shared module');
        $this->stepSharedModule();

        $this->step(2, 'Auth module + User model');
        $this->stepAuthModule();

        $this->step(3, 'User alias/move');
        $this->stepUserAliasOrMove();

        $this->step(4, 'Route stubs');
        $this->stepReplaceRoutes();

        $this->step(5, 'Cleanup controllers folder');
        $this->stepCleanupControllers();

        $this->step(6, 'Middleware README');
        $this->stepMiddlewareReadme();

        $this->step(7, 'Empty-folder markers');
        $this->stepEmptyFolderMarkers();

        $this->step(8, 'Completed');
        $this->renderSummary();
        $this->line('modulate:init complete.');

        if ($this->dryRun) {
            $this->line('Dry-run complete. No changes were applied.');
        }

        return self::SUCCESS;
    }

    private function step(int $n, string $title): void
    {
        $this->line(sprintf('Step %d/8: %s', $n, $title));
    }

    private function stepSharedModule(): void
    {
        if (in_array('shared', $this->skip, true)) {
            $this->line('- skipped Shared module (--skip=shared)');

            return;
        }

        $base = $this->modulesRootPath().'/Shared';
        $this->ensureSharedModule($base);
        $this->write($base.'/README.md', $this->readStub('shared-module-readme.stub'));
    }

    private function stepAuthModule(): void
    {
        $base = $this->modulesRootPath().'/Auth';
        $this->ensureModuleSkeleton($base, 'Auth');
        $this->write($base.'/README.md', $this->readStub('auth-module-readme.stub'));

        $authUserPath = $base.'/Models/User.php';
        $legacyUserPath = app_path('Models/User.php');

        if (is_file($authUserPath) && ! $this->force) {
            $this->skippedFiles[] = $this->relativeDisplayPath($authUserPath);
            $this->line('- skipped existing '.$this->relativeDisplayPath($authUserPath).' (use --force to overwrite)');

            return;
        }

        $content = $this->migrateUserModel($legacyUserPath, $authUserPath);
        if ($this->writeSafely($authUserPath, $content)) {
            $this->authUserMigrated = true;
        }
    }

    private function stepUserAliasOrMove(): void
    {
        $legacyUser = app_path('Models/User.php');
        $authUserFqcn = $this->modulesBaseNamespace().'\\Auth\\Models\\User';

        if (! $this->authUserMigrated && ! $this->force) {
            if (is_file($legacyUser)) {
                $this->skippedFiles[] = $this->relativeDisplayPath($legacyUser);
            }

            return;
        }

        if ($this->strict) {
            if (is_file($legacyUser)) {
                $this->backupIfExists($legacyUser);
                $this->delete($legacyUser);
            }

            $authConfig = config_path('auth.php');
            if (is_file($authConfig)) {
                $this->backupIfExists($authConfig);
                $this->updateAuthConfigModel($authConfig, $authUserFqcn);
            }

            return;
        }

        $alias = <<<PHP
<?php

declare(strict_types=1);

namespace App\\Models;

class_alias(\\{$authUserFqcn}::class, User::class);
PHP;

        // Avoid re-backing up if legacy User is already the exact same alias shim.
        if (is_file($legacyUser) && str_contains((string) $this->files->get($legacyUser), $authUserFqcn)) {
            if (! $this->force) {
                $this->skippedFiles[] = $this->relativeDisplayPath($legacyUser);

                return;
            }
        }

        $this->writeSafely($legacyUser, $alias, allowOverwrite: true);
    }

    private function stepReplaceRoutes(): void
    {
        $this->writeSafely(base_path('routes/web.php'), $this->readStub('routes-web.stub'));
        $this->writeSafely(base_path('routes/api.php'), $this->readStub('routes-api.stub'));
    }

    private function stepCleanupControllers(): void
    {
        $controllers = app_path('Http/Controllers');

        if (! is_dir($controllers)) {
            return;
        }

        $items = array_values(array_diff(scandir($controllers) ?: [], ['.', '..']));
        if ($items === []) {
            if ($this->dryRun) {
                $this->line('- would delete '.str_replace(base_path().'/', '', $controllers));

                return;
            }

            @rmdir($controllers);
        }
    }

    private function stepMiddlewareReadme(): void
    {
        $this->write(
            app_path('Http/Middleware/README.md'),
            $this->readStub('middleware-readme.stub')
        );
    }

    private function stepEmptyFolderMarkers(): void
    {
        $candidates = [
            app_path('Models'),
        ];

        foreach ($candidates as $path) {
            if (! is_dir($path)) {
                $this->mkdir($path);
            }

            $items = array_values(array_diff(scandir($path) ?: [], ['.', '..']));
            if ($items === []) {
                $this->write($path.'/.gitkeep', '');
                $this->write($path.'/README.md', "This folder is intentionally kept for framework compatibility.\n");
            }
        }
    }

    private function ensureSharedModule(string $base): void
    {
        $namespace = $this->modulesBaseNamespace().'\\Shared';

        $dirs = [
            $base,
            $base.'/DTOs',
            $base.'/Exceptions',
            $base.'/Traits',
            $base.'/Enums',
            $base.'/Http',
            $base.'/Support',
        ];

        foreach ($dirs as $dir) {
            $this->mkdir($dir);
        }

        $provider = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use Illuminate\\Support\\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        //
    }
}
PHP;

        $baseDto = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\DTOs;

abstract class BaseDTO
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars(\$this);
    }
}
PHP;

        $appException = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\Exceptions;

use RuntimeException;

class AppException extends RuntimeException
{
}
PHP;

        $validationException = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\Exceptions;

class ValidationException extends AppException
{
}
PHP;

        $notFoundException = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\Exceptions;

class NotFoundException extends AppException
{
}
PHP;

        $statusEnum = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\Enums;

enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
PHP;

        $baseController = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\Http;

use Illuminate\\Routing\\Controller;

abstract class BaseController extends Controller
{
}
PHP;

        $baseRequest = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\Http;

use Illuminate\\Foundation\\Http\\FormRequest;

abstract class BaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }
}
PHP;

        $baseResource = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace}\\Http;

use Illuminate\\Http\\Resources\\Json\\JsonResource;

abstract class BaseResource extends JsonResource
{
}
PHP;

        $this->write($base.'/SharedServiceProvider.php', $provider);
        $this->write($base.'/DTOs/BaseDTO.php', $baseDto);
        $this->write($base.'/Exceptions/AppException.php', $appException);
        $this->write($base.'/Exceptions/ValidationException.php', $validationException);
        $this->write($base.'/Exceptions/NotFoundException.php', $notFoundException);
        $this->write($base.'/Traits/.gitkeep', '');
        $this->write($base.'/Enums/Status.php', $statusEnum);
        $this->write($base.'/Http/BaseController.php', $baseController);
        $this->write($base.'/Http/BaseRequest.php', $baseRequest);
        $this->write($base.'/Http/BaseResource.php', $baseResource);
        $this->write($base.'/Support/.gitkeep', '');
    }

    private function ensureModuleSkeleton(string $base, string $module): void
    {
        $contractsFolder = $this->contractsFolder();
        $namespace = $this->modulesBaseNamespace().'\\'.$module;

        $dirs = [
            $base,
            $base.'/'.$contractsFolder,
            $base.'/Services',
            $base.'/Routes',
            $base.'/Migrations',
            $base.'/Tests/Unit',
            $base.'/Tests/Feature',
            $base.'/Models',
        ];

        foreach ($dirs as $dir) {
            $this->mkdir($dir);
        }

        $provider = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use Illuminate\\Support\\ServiceProvider;

class {$module}ServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        \$this->loadRoutesFrom(__DIR__.'/Routes/routes.php');
        \$this->loadMigrationsFrom(__DIR__.'/Migrations');
    }
}
PHP;

        $routes = <<<'PHP'
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Module routes
PHP;

        $this->write($base.'/'.$module.'ServiceProvider.php', $provider);
        $this->write($base.'/Routes/routes.php', $routes);
    }

    private function mkdir(string $path): void
    {
        if (is_dir($path)) {
            return;
        }

        if ($this->dryRun) {
            $this->line('- would create '.str_replace(base_path().'/', '', $path));

            return;
        }

        $this->files->ensureDirectoryExists($path);
    }

    private function write(string $path, string $content): void
    {
        $this->writeSafely($path, $content);
    }

    private function writeSafely(string $path, string $content, bool $allowOverwrite = false): bool
    {
        $exists = is_file($path);
        $display = $this->relativeDisplayPath($path);

        if ($exists && ! $this->force && ! $allowOverwrite) {
            $this->skippedFiles[] = $display;
            if ($this->dryRun) {
                $this->line('- would skip existing '.$display.' (use --force to overwrite)');
            } else {
                $this->line('- skipped existing '.$display.' (use --force to overwrite)');
            }

            return false;
        }

        if ($this->dryRun) {
            $this->line('- would '.($exists ? 'overwrite (with backup) ' : 'create ').$display);

            return true;
        }

        if ($exists) {
            $this->backupIfExists($path);
        }

        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $content);

        if ($exists) {
            $this->updatedFiles[] = $display;
        } else {
            $this->createdFiles[] = $display;
        }

        return true;
    }

    private function backupIfExists(string $path): void
    {
        if ($this->dryRun || ! is_file($path)) {
            return;
        }

        $display = $this->relativeDisplayPath($path);
        if (in_array($display, $this->backedUpFiles, true)) {
            return;
        }

        if ($this->backupDir === null) {
            $this->backupDir = storage_path('modulate-init-backup-'.date('Ymd-His'));
        }

        $target = $this->backupDir.'/'.ltrim(str_replace('..', '_up', $display), '/');
        $this->files->ensureDirectoryExists(dirname($target));
        $this->files->copy($path, $target);
        $this->backedUpFiles[] = $display;
    }

    private function renderSummary(): void
    {
        if ($this->dryRun) {
            return;
        }

        $this->line(sprintf(
            'Summary: %d created, %d updated, %d backed up, %d skipped.',
            count($this->createdFiles),
            count($this->updatedFiles),
            count($this->backedUpFiles),
            count($this->skippedFiles)
        ));

        if ($this->backupDir !== null && $this->backedUpFiles !== []) {
            $this->line('Backup saved to: '.$this->relativeDisplayPath($this->backupDir));
        }
    }

    private function relativeDisplayPath(string $path): string
    {
        $normalized = ModuleContext::normalizePath($path);
        $base = rtrim(ModuleContext::normalizePath(base_path()), '/').'/';

        return str_starts_with($normalized, $base)
            ? substr($normalized, strlen($base))
            : $normalized;
    }

    /**
     * Preserve an existing app/Models/User.php body (traits, relations, casts) when
     * migrating into the Auth module. Falls back to the existing module User model
     * (never clobbering it with a bare stub) or the default stub on a fresh project.
     */
    private function migrateUserModel(string $legacyUserPath, string $authUserPath): string
    {
        $targetNamespace = $this->modulesBaseNamespace().'\\Auth\\Models';

        if (is_file($legacyUserPath)) {
            $existing = (string) $this->files->get($legacyUserPath);
            if (! str_contains($existing, 'class_alias(')) {
                $updated = preg_replace(
                    '/^\s*namespace\s+[^;]+;/m',
                    'namespace '.$targetNamespace.';',
                    $existing,
                    1,
                    $count
                );

                if (is_string($updated) && $count > 0) {
                    return $updated;
                }

                return preg_replace(
                    '/^<\?php\s*/',
                    "<?php\n\nnamespace {$targetNamespace};\n\n",
                    $existing,
                    1
                ) ?? $existing;
            }
        }

        if (is_file($authUserPath)) {
            return (string) $this->files->get($authUserPath);
        }

        return $this->defaultAuthUserModel();
    }

    private function delete(string $path): void
    {
        if (! file_exists($path)) {
            return;
        }

        if ($this->dryRun) {
            $this->line('- would delete '.str_replace(base_path().'/', '', $path));

            return;
        }

        $this->files->delete($path);
    }

    private function updateAuthConfigModel(string $path, string $authUserFqcn): void
    {
        if (! file_exists($path)) {
            return;
        }

        if ($this->dryRun) {
            $this->line('- would update '.str_replace(base_path().'/', '', $path));

            return;
        }

        $content = (string) $this->files->get($path);

        // Laravel 11/12/13 default: 'model' => env('AUTH_MODEL', App\Models\User::class),
        // Older defaults: 'model' => App\Models\User::class, or env('AUTH_MODEL', Illuminate\Foundation\Auth\User::class)
        $updated = preg_replace(
            '/([\'"]model[\'"]\s*=>\s*env\(\s*[\'"]AUTH_MODEL[\'"]\s*,\s*)\\\\?(?:App\\\\Models\\\\User|Illuminate\\\\Foundation\\\\Auth\\\\User)::class(\s*\))/i',
            '$1'.$authUserFqcn.'::class$2',
            $content
        ) ?? $content;

        $updated = preg_replace(
            '/([\'"]model[\'"]\s*=>\s*)\\\\?(?:App\\\\Models\\\\User|Illuminate\\\\Foundation\\\\Auth\\\\User)::class/i',
            '$1'.$authUserFqcn.'::class',
            $updated
        ) ?? $updated;

        $this->files->put($path, $updated);
    }

    private function readStub(string $name): string
    {
        $published = base_path('stubs/modulate/'.$name);
        if (is_file($published)) {
            return (string) file_get_contents($published);
        }

        return (string) file_get_contents(dirname(__DIR__, 2).'/stubs/modulate/'.$name);
    }

    private function defaultAuthUserModel(): string
    {
        $namespace = $this->modulesBaseNamespace().'\\Auth\\Models';

        return <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use Illuminate\\Database\\Eloquent\\Factories\\HasFactory;
use Illuminate\\Foundation\\Auth\\User as Authenticatable;
use Illuminate\\Notifications\\Notifiable;

class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;
}
PHP;
    }

    private function modulesRootPath(): string
    {
        return ModuleContext::fromConfig()->root();
    }

    private function modulesBaseNamespace(): string
    {
        return ModuleContext::fromConfig()->namespace();
    }

    private function contractsFolder(): string
    {
        return ModuleContext::fromConfig()->contractsFolder();
    }

    /**
     * @return array<int, string>
     */
    private function parseSkip(string $value): array
    {
        if ($value === '') {
            return [];
        }

        return array_values(array_filter(array_map(static fn (string $s): string => strtolower(trim($s)), explode(',', $value))));
    }
}
