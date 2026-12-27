<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\OutputStyle;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Modulate\Support\DependencyGraph;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ModuleContext;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class ArchitectureGovernanceTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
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

        $cycles = (new ModuleAnalyzer)->detectCircularDependencies();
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
        $this->assertNotEmpty($decoded['violations']);
        foreach ($decoded['violations'] as $violation) {
            $this->assertStringContainsString('ExtraService.php', $violation['file']);
        }
    }

    public function test_regex_baseline_suppresses_ast_mode_and_v1_baselines_remain_compatible(): void
    {
        $this->seedBaselineViolation();
        $baselineFile = base_path('modulate-baseline.json');

        // Generate baseline in regex mode (v2 format).
        config()->set('modulate.use_ast', false);
        $this->artisan('modulate:check', ['--generate-baseline' => true])->assertExitCode(0);

        $decoded = json_decode((string) file_get_contents($baselineFile), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $decoded['version']);
        $this->assertSame('App\\Modules\\Course\\Models\\Course', $decoded['entries'][0]['target']);

        // Flip to AST mode: the exact same violation must remain suppressed.
        config()->set('modulate.use_ast', true);
        $this->artisan('modulate:check')
            ->expectsOutputToContain('No new violations detected (1 baselined violation(s) suppressed).')
            ->assertExitCode(0);

        // Legacy v1 baseline file must also keep suppressing the violation.
        file_put_contents($baselineFile, (string) json_encode([
            'version' => 1,
            'entries' => [
                [
                    'type' => 'direct_model_import',
                    'file' => 'app/Modules/Billing/Services/LegacyService.php',
                    'message' => 'Direct model import detected from module Course: App\\Modules\\Course\\Models\\Course.',
                    'count' => 1,
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $this->artisan('modulate:check')
            ->expectsOutputToContain('No new violations detected (1 baselined violation(s) suppressed).')
            ->assertExitCode(0);
    }

    public function test_governance_and_missing_binding_report_real_line_and_column(): void
    {
        $this->seedCircularModules();
        $this->files->put(
            app_path('Modules/Alpha/Contracts/UnboundInterface.php'),
            "<?php\nnamespace App\\Modules\\Alpha\\Contracts;\ninterface UnboundInterface {}\n"
        );
        $this->files->put(
            app_path('Modules/Alpha/AlphaServiceProvider.php'),
            "<?php\n\nnamespace App\\Modules\\Alpha;\n\nclass AlphaServiceProvider\n{\n    public function register(): void\n    {\n        \$this->app->bind(AlphaServiceInterface::class, AlphaService::class);\n    }\n}\n"
        );

        [$exit, $decoded] = $this->callJsonCommand('modulate:check');
        $this->assertSame(1, $exit);

        $byType = [];
        foreach ($decoded['violations'] as $violation) {
            $byType[$violation['type']] = $violation;
        }

        $this->assertArrayHasKey('missing_binding', $byType);
        $this->assertSame(7, $byType['missing_binding']['line']);
        $this->assertGreaterThan(1, $byType['missing_binding']['column']);

        $this->assertArrayHasKey('circular_dependency', $byType);
        $this->assertSame(3, $byType['circular_dependency']['line']);
        $this->assertStringEndsWith('AlphaService.php', $byType['circular_dependency']['file']);
    }

    public function test_dependency_graph_ignores_comments_and_handles_promoted_constructor_params_equally(): void
    {
        $alpha = app_path('Modules/Alpha');
        $beta = app_path('Modules/Beta');

        $this->files->ensureDirectoryExists($alpha.'/Contracts');
        $this->files->ensureDirectoryExists($alpha.'/Services');
        $this->files->ensureDirectoryExists($beta.'/Contracts');
        $this->files->ensureDirectoryExists($beta.'/Services');

        $this->files->put($alpha.'/Contracts/AlphaServiceInterface.php', "<?php\nnamespace App\\Modules\\Alpha\\Contracts;\ninterface AlphaServiceInterface {}\n");
        $this->files->put($beta.'/Contracts/BetaServiceInterface.php', "<?php\nnamespace App\\Modules\\Beta\\Contracts;\ninterface BetaServiceInterface {}\n");

        // Alpha references Beta only inside a promoted constructor parameter (inline FQCN).
        $this->files->put(
            $alpha.'/Services/AlphaService.php',
            <<<'PHP'
<?php
namespace App\Modules\Alpha\Services;

class AlphaService
{
    public function __construct(
        private \App\Modules\Beta\Contracts\BetaServiceInterface $beta,
    ) {}
}
PHP
        );

        // Beta mentions Alpha only inside a block comment — must NOT create a cycle edge.
        $this->files->put(
            $beta.'/Services/BetaService.php',
            <<<'PHP'
<?php
namespace App\Modules\Beta\Services;

/*
 * Previously used:
 * use App\Modules\Alpha\Contracts\AlphaServiceInterface;
 * \App\Modules\Alpha\Contracts\AlphaServiceInterface
 */
class BetaService {}
PHP
        );

        config()->set('modulate.allowed_dependencies', ['Alpha' => []]);

        foreach ([false, true] as $useAst) {
            config()->set('modulate.use_ast', $useAst);
            $analyzer = new ModuleAnalyzer(null, DependencyGraph::build(ModuleContext::fromConfig(), $useAst));
            $this->assertSame(['Beta' => ['BetaServiceInterface']], $analyzer->contractDependencies('Alpha'));
            $this->assertSame([], $analyzer->contractDependencies('Beta'));
            $this->assertSame([], $analyzer->detectCircularDependencies());
        }
    }

    public function test_contracts_without_interface_suffix_participate_in_cycles_graph_policy_and_bindings(): void
    {
        $alpha = app_path('Modules/Alpha');
        $beta = app_path('Modules/Beta');

        $this->files->ensureDirectoryExists($alpha.'/Contracts');
        $this->files->ensureDirectoryExists($alpha.'/Services');
        $this->files->ensureDirectoryExists($beta.'/Contracts');
        $this->files->ensureDirectoryExists($beta.'/Services');

        $this->files->put($alpha.'/Contracts/AlphaGateway.php', "<?php\nnamespace App\\Modules\\Alpha\\Contracts;\ninterface AlphaGateway {}\n");
        $this->files->put($alpha.'/AlphaServiceProvider.php', "<?php\nnamespace App\\Modules\\Alpha;\nclass AlphaServiceProvider { public function register(): void { \$this->app->bind(AlphaGateway::class, AlphaService::class); } }\n");
        $this->files->put($alpha.'/Services/AlphaService.php', "<?php\nnamespace App\\Modules\\Alpha\\Services;\nuse App\\Modules\\Beta\\Contracts\\PaymentGateway;\nclass AlphaService {}\n");

        $this->files->put($beta.'/Contracts/PaymentGateway.php', "<?php\nnamespace App\\Modules\\Beta\\Contracts;\ninterface PaymentGateway {}\n");
        // Intentionally omit PaymentGateway binding to verify folder-based missing_binding detection.
        $this->files->put($beta.'/BetaServiceProvider.php', "<?php\nnamespace App\\Modules\\Beta;\nclass BetaServiceProvider { public function register(): void {} }\n");
        $this->files->put($beta.'/Services/BetaService.php', "<?php\nnamespace App\\Modules\\Beta\\Services;\nuse App\\Modules\\Alpha\\Contracts\\AlphaGateway;\nclass BetaService {}\n");
        // Non-interface class under Contracts/ must not be flagged as missing_binding.
        $this->files->put($beta.'/Contracts/PaymentResult.php', "<?php\nnamespace App\\Modules\\Beta\\Contracts;\nfinal readonly class PaymentResult {}\n");

        config()->set('modulate.allowed_dependencies', ['Alpha' => []]);

        foreach ([false, true] as $useAst) {
            config()->set('modulate.use_ast', $useAst);
            [$exit, $decoded] = $this->callJsonCommand('modulate:check');
            $this->assertSame(1, $exit);

            $types = array_column($decoded['violations'], 'type');
            $this->assertContains('circular_dependency', $types, sprintf('Missing circular_dependency for use_ast=%s', $useAst ? 'true' : 'false'));
            $this->assertContains('disallowed_dependency', $types);
            $this->assertContains('missing_binding', $types);

            $bindingTargets = array_column(
                array_filter($decoded['violations'], static fn (array $v): bool => $v['type'] === 'missing_binding'),
                'target'
            );
            $this->assertSame(['PaymentGateway'], $bindingTargets);
        }

        $this->artisan('modulate:graph')
            ->expectsOutputToContain('PaymentGateway')
            ->expectsOutputToContain('AlphaGateway')
            ->expectsOutputToContain('Alpha -> Beta -> Alpha')
            ->assertExitCode(0);
    }

    private function seedCircularModules(): void
    {
        $alpha = app_path('Modules/Alpha');
        $beta = app_path('Modules/Beta');

        $this->files->ensureDirectoryExists($alpha.'/Contracts');
        $this->files->ensureDirectoryExists($alpha.'/Services');
        $this->files->ensureDirectoryExists($beta.'/Contracts');
        $this->files->ensureDirectoryExists($beta.'/Services');

        $this->files->put($alpha.'/AlphaServiceProvider.php', "<?php\nnamespace App\\Modules\\Alpha;\nclass AlphaServiceProvider { public function register(): void { \$this->app->bind(AlphaServiceInterface::class, AlphaService::class); } }\n");
        $this->files->put($alpha.'/Contracts/AlphaServiceInterface.php', "<?php\nnamespace App\\Modules\\Alpha\\Contracts;\ninterface AlphaServiceInterface {}\n");
        $this->files->put($alpha.'/Services/AlphaService.php', "<?php\nnamespace App\\Modules\\Alpha\\Services;\nuse App\\Modules\\Beta\\Contracts\\BetaServiceInterface;\nclass AlphaService {}\n");

        $this->files->put($beta.'/BetaServiceProvider.php', "<?php\nnamespace App\\Modules\\Beta;\nclass BetaServiceProvider { public function register(): void { \$this->app->bind(BetaServiceInterface::class, BetaService::class); } }\n");
        $this->files->put($beta.'/Contracts/BetaServiceInterface.php', "<?php\nnamespace App\\Modules\\Beta\\Contracts;\ninterface BetaServiceInterface {}\n");
        $this->files->put($beta.'/Services/BetaService.php', "<?php\nnamespace App\\Modules\\Beta\\Services;\nuse App\\Modules\\Alpha\\Contracts\\AlphaServiceInterface;\nclass BetaService {}\n");
    }

    private function seedPolicyModules(): void
    {
        $auth = app_path('Modules/Auth');
        $billing = app_path('Modules/Billing');

        $this->files->ensureDirectoryExists($auth.'/Contracts');
        $this->files->ensureDirectoryExists($billing.'/Services');

        $this->files->put($auth.'/AuthServiceProvider.php', "<?php\nnamespace App\\Modules\\Auth;\nclass AuthServiceProvider { public function register(): void { \$this->app->bind(UserServiceInterface::class, UserService::class); } }\n");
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

        $buffer = new BufferedOutput;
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
        config()->set('modulate.use_ast', true);
    }
}
