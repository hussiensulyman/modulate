<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\OutputStyle;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Modulate\Support\ModuleAnalyzer;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class ArchitectureGovernanceTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem();
        $this->cleanup();
    }

    protected function tearDown(): void
    {
        $this->cleanup();

        parent::tearDown();
    }

    public function test_circular_dependency_detected_in_analyzer_check_and_graph(): void
    {
        $this->seedCircularModules();

        $cycles = (new ModuleAnalyzer())->detectCircularDependencies();
        $this->assertSame([['Alpha', 'Beta', 'Alpha']], $cycles);

        $this->artisan('modulate:check')
            ->expectsOutputToContain('circular_dependency')
            ->assertExitCode(1);

        [$exit, $decoded] = $this->callJsonCommand('modulate:check');
        $this->assertSame(1, $exit);
        $this->assertSame('circular_dependency', $decoded['violations'][0]['type']);
        $this->assertStringContainsString('Alpha -> Beta -> Alpha', $decoded['violations'][0]['message']);

        $this->artisan('modulate:graph')
            ->expectsOutputToContain('Circular dependencies detected:')
            ->expectsOutputToContain('Alpha -> Beta -> Alpha')
            ->assertExitCode(0);

        $this->artisan('modulate:graph', ['--format' => 'mermaid'])
            ->expectsOutputToContain('%% circular dependency: Alpha -> Beta -> Alpha')
            ->assertExitCode(0);
    }

    public function test_allowed_dependencies_policy_blocks_disallowed_module_edges(): void
    {
        $this->seedPolicyModules();

        config()->set('modulate.allowed_dependencies', [
            'Auth' => [],
            'Billing' => ['Auth'],
        ]);

        // Billing -> Auth is allowed, so check passes.
        $this->artisan('modulate:check')->assertExitCode(0);

        // Now restrict Billing to depend on nothing.
        config()->set('modulate.allowed_dependencies', [
            'Auth' => [],
            'Billing' => [],
        ]);

        $this->artisan('modulate:check')
            ->expectsOutputToContain('disallowed_dependency')
            ->assertExitCode(1);

        [$exit, $decoded] = $this->callJsonCommand('modulate:check');
        $this->assertSame(1, $exit);
        $this->assertSame('disallowed_dependency', $decoded['violations'][0]['type']);
        $this->assertStringContainsString('Module [Billing] is not allowed to depend on [Auth]', $decoded['violations'][0]['message']);
    }

    public function test_baseline_freezes_existing_violations_and_blocks_new_ones(): void
    {
        $this->seedBaselineViolation();
        $baselineFile = base_path('modulate-baseline.json');

        // Without baseline, check fails.
        $this->artisan('modulate:check')->assertExitCode(1);

        // Generate baseline.
        $this->artisan('modulate:check', ['--generate-baseline' => true])
            ->expectsOutputToContain('Saved 1 violation(s) to baseline')
            ->assertExitCode(0);

        $this->assertFileExists($baselineFile);

        // Subsequent check auto-loads baseline and passes.
        $this->artisan('modulate:check')
            ->expectsOutputToContain('No new violations detected (1 baselined violation(s) suppressed).')
            ->assertExitCode(0);

        // --no-baseline ignores baseline and fails.
        $this->artisan('modulate:check', ['--no-baseline' => true])
            ->assertExitCode(1);

        // Introducing a brand-new violation fails even with baseline active.
        $this->files->put(
            app_path('Modules/Billing/Services/ExtraService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Course\Models\Course;

class ExtraService
{
    public function run(): string
    {
        return Course::class;
    }
}
PHP
        );

        [$exit, $decoded] = $this->callJsonCommand('modulate:lint');

        $this->assertSame(1, $exit);
        $this->assertCount(1, $decoded['violations']);
        $this->assertStringContainsString('ExtraService.php', $decoded['violations'][0]['file']);
    }

    private function seedCircularModules(): void
    {
        $alpha = app_path('Modules/Alpha');
        $beta = app_path('Modules/Beta');

        $this->files->ensureDirectoryExists($alpha.'/Contracts');
        $this->files->ensureDirectoryExists($alpha.'/Services');
        $this->files->ensureDirectoryExists($beta.'/Contracts');
        $this->files->ensureDirectoryExists($beta.'/Services');

        $this->files->put($alpha.'/AlphaServiceProvider.php', "<?php\nnamespace App\\Modules\\Alpha;\nclass AlphaServiceProvider { public function register(): void { AlphaServiceInterface::class; } }\n");
        $this->files->put($alpha.'/Contracts/AlphaServiceInterface.php', "<?php\nnamespace App\\Modules\\Alpha\\Contracts;\ninterface AlphaServiceInterface {}\n");
        $this->files->put($alpha.'/Services/AlphaService.php', "<?php\nnamespace App\\Modules\\Alpha\\Services;\nuse App\\Modules\\Beta\\Contracts\\BetaServiceInterface;\nclass AlphaService {}\n");

        $this->files->put($beta.'/BetaServiceProvider.php', "<?php\nnamespace App\\Modules\\Beta;\nclass BetaServiceProvider { public function register(): void { BetaServiceInterface::class; } }\n");
        $this->files->put($beta.'/Contracts/BetaServiceInterface.php', "<?php\nnamespace App\\Modules\\Beta\\Contracts;\ninterface BetaServiceInterface {}\n");
        $this->files->put($beta.'/Services/BetaService.php', "<?php\nnamespace App\\Modules\\Beta\\Services;\nuse App\\Modules\\Alpha\\Contracts\\AlphaServiceInterface;\nclass BetaService {}\n");
    }

    private function seedPolicyModules(): void
    {
        $auth = app_path('Modules/Auth');
        $billing = app_path('Modules/Billing');

        $this->files->ensureDirectoryExists($auth.'/Contracts');
        $this->files->ensureDirectoryExists($billing.'/Services');

        $this->files->put($auth.'/AuthServiceProvider.php', "<?php\nnamespace App\\Modules\\Auth;\nclass AuthServiceProvider { public function register(): void { UserServiceInterface::class; } }\n");
        $this->files->put($auth.'/Contracts/UserServiceInterface.php', "<?php\nnamespace App\\Modules\\Auth\\Contracts;\ninterface UserServiceInterface {}\n");

        $this->files->put($billing.'/BillingServiceProvider.php', "<?php\nnamespace App\\Modules\\Billing;\nclass BillingServiceProvider {}\n");
        $this->files->put($billing.'/Services/BillingService.php', "<?php\nnamespace App\\Modules\\Billing\\Services;\nuse App\\Modules\\Auth\\Contracts\\UserServiceInterface;\nclass BillingService {}\n");
    }

    private function seedBaselineViolation(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(app_path('Modules/Course/Models/Course.php'), "<?php\nnamespace App\\Modules\\Course\\Models;\nclass Course {}\n");
        $this->files->put(app_path('Modules/Billing/Services/LegacyService.php'), "<?php\nnamespace App\\Modules\\Billing\\Services;\nuse App\\Modules\\Course\\Models\\Course;\nclass LegacyService {}\n");
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function callJsonCommand(string $command): array
    {
        // Laravel 10's PendingCommand leaves OutputStyle bound to its mock after $this->artisan().
        $this->app->offsetUnset(OutputStyle::class);

        $buffer = new BufferedOutput();
        $exit = Artisan::call($command, ['--json' => true], $buffer);
        $decoded = json_decode(trim($buffer->fetch()), true);

        $this->assertIsArray($decoded);

        return [$exit, $decoded];
    }

    private function cleanup(): void
    {
        $this->files->deleteDirectory(app_path('Modules'));
        @unlink(base_path('modulate-baseline.json'));
        config()->set('modulate.allowed_dependencies', []);
    }
}
