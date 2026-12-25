<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\OutputStyle;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Modulate\Support\AstViolationScanner;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ViolationScanner;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class CustomNamespaceAndPathTest extends TestCase
{
    private Filesystem $files;

    private string $externalRoot;

    private string $domainRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->externalRoot = base_path('app-modules');
        $this->domainRoot = base_path('domain-modules');
        $this->cleanup();
    }

    protected function tearDown(): void
    {
        $this->cleanup();

        parent::tearDown();
    }

    public function test_regex_and_ast_scanners_agree_on_custom_namespace_and_external_path(): void
    {
        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');
        config()->set('modulate.contracts_folder', 'Ports');
        config()->set('modulate.check_violations', true);

        $this->seedCustomNamespaceModules();

        config()->set('modulate.use_ast', false);
        $regexViolations = (new ViolationScanner)->scan();
        $regexImportViolations = array_values(array_filter(
            $regexViolations,
            static fn (array $v): bool => in_array($v['type'], ['cross_module_import', 'direct_model_import', 'direct_service_import'], true)
        ));

        config()->set('modulate.use_ast', true);
        $astViolations = (new AstViolationScanner)->scan(app_path('../app-modules'));
        $astTypes = array_column($astViolations, 'type');

        $this->assertNotEmpty($regexImportViolations);
        $this->assertContains('direct_model_import', $astTypes);
        $this->assertContains('direct_service_import', $astTypes);

        // Own-module imports and valid Ports contract imports must never be flagged.
        foreach (array_merge($regexViolations, $astViolations) as $violation) {
            $this->assertStringNotContainsString('Ports\\CourseReaderInterface', $violation['message']);
            $this->assertStringNotContainsString('Payment\\Models\\Payment', $violation['message']);
        }

        // Static call and inline FQCN without `use` must be detected by AST mode.
        $fqcnMessages = implode("\n", array_column($astViolations, 'message'));
        $this->assertStringContainsString('AppModules\\Subscription\\Models\\Subscription', $fqcnMessages);
        $this->assertStringContainsString('AppModules\\Course\\Services\\CourseService', $fqcnMessages);
    }

    public function test_own_table_ignored_explicit_ownership_blocks_and_ambiguous_prefix_warns(): void
    {
        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');
        config()->set('modulate.check_violations', true);
        config()->set('modulate.table_ownership', [
            'ledger_entries' => 'Accounting',
        ]);

        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Models');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Services');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Accounting/Models');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Course/Models');

        $this->files->put(
            $this->externalRoot.'/Payment/Models/Payment.php',
            "<?php\nnamespace AppModules\\Payment\\Models;\nclass Payment { protected \$table = 'payments'; }\n"
        );
        $this->files->put(
            $this->externalRoot.'/Accounting/Models/Entry.php',
            "<?php\nnamespace AppModules\\Accounting\\Models;\nclass Entry { protected \$table = 'accounting_records'; }\n"
        );
        $this->files->put(
            $this->externalRoot.'/Course/Models/Course.php',
            "<?php\nnamespace AppModules\\Course\\Models;\nclass Course {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Payment/Services/AuditService.php',
            <<<'PHP'
<?php

declare(strict_types=1);

namespace AppModules\Payment\Services;

use Illuminate\Support\Facades\DB;

class AuditService
{
    public function run(): void
    {
        DB::table('payments')->count();              // Own table: legal
        DB::table('ledger_entries')->count();        // Explicit table_ownership: blocking violation
        DB::table('accounting_records')->count();    // Model $table declaration: blocking violation
        DB::table('course_cache_items')->count();    // Prefix heuristic: non-blocking warning
    }
}
PHP
        );

        foreach ([false, true] as $useAst) {
            config()->set('modulate.use_ast', $useAst);
            $scanner = new ViolationScanner;
            $violations = $scanner->scan();
            $metadata = $scanner->lastScanMetadata();

            $dbMessages = array_column(
                array_filter($violations, static fn (array $v): bool => $v['type'] === 'cross_module_db_query'),
                'message'
            );

            $this->assertCount(2, $dbMessages);
            $joined = implode("\n", $dbMessages);
            $this->assertStringNotContainsString('"payments"', $joined);
            $this->assertStringContainsString('ledger_entries', $joined);
            $this->assertStringContainsString('explicit table_ownership config', $joined);
            $this->assertStringContainsString('accounting_records', $joined);
            $this->assertStringContainsString('model $table declaration', $joined);

            $this->assertCount(1, $metadata['heuristic_warnings']);
            $this->assertSame('course_cache_items', $metadata['heuristic_warnings'][0]['table']);
        }
    }

    public function test_unmatched_namespace_and_missing_custom_path_fail_with_diagnostics(): void
    {
        // Missing explicitly configured custom path must fail clearly.
        config()->set('modulate.path', '../missing-custom-modules');
        config()->set('modulate.namespace', 'AppModules');

        $this->artisan('modulate:check')
            ->expectsOutputToContain('does not exist')
            ->assertExitCode(1);

        // Existing modules whose namespaces do not match config must fail instead of returning false success.
        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Services');
        $this->files->put(
            $this->externalRoot.'/Payment/Services/ChargeService.php',
            "<?php\nnamespace WrongNamespace\\Payment\\Services;\nclass ChargeService {}\n"
        );

        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');

        $this->artisan('modulate:check')
            ->expectsOutputToContain('none matched configured namespace [AppModules]')
            ->assertExitCode(1);

        // Verbose output reports normalized root, namespace, and file counts.
        $this->app->offsetUnset(OutputStyle::class);
        $buffer = new BufferedOutput;
        $exit = Artisan::call('modulate:check', ['-v' => true], $buffer);
        $output = $buffer->fetch();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Scan root:', $output);
        $this->assertStringContainsString('Namespace: AppModules', $output);
        $this->assertStringContainsString('PHP files scanned: 1', $output);
    }

    public function test_graph_analyzes_custom_namespace_contracts_groups_aliases_and_events(): void
    {
        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');
        config()->set('modulate.contracts_folder', 'Ports');

        $this->files->ensureDirectoryExists($this->externalRoot.'/Auth/Ports');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Auth/Events');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Course/Ports');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Course/Services');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Course/Listeners');

        $this->files->put($this->externalRoot.'/Auth/Ports/UserReaderInterface.php', "<?php\nnamespace AppModules\\Auth\\Ports;\ninterface UserReaderInterface {}\n");
        $this->files->put($this->externalRoot.'/Auth/Events/UserRegistered.php', "<?php\nnamespace AppModules\\Auth\\Events;\nclass UserRegistered {}\n");
        $this->files->put($this->externalRoot.'/Course/Ports/CourseInterface.php', "<?php\nnamespace AppModules\\Course\\Ports;\ninterface CourseInterface {}\n");
        $this->files->put(
            $this->externalRoot.'/Course/Services/CourseService.php',
            <<<'PHP'
<?php
namespace AppModules\Course\Services;

use AppModules\Auth\Ports\{UserReaderInterface as AuthUsers};
use AppModules\Course\Ports\CourseInterface;
use AppModules\Auth\Events as AuthEvents;

class CourseService implements CourseInterface
{
    public function run(AuthUsers $users): void
    {
        event(new AuthEvents\UserRegistered());
    }
}
PHP
        );
        $this->files->put(
            $this->externalRoot.'/Course/Listeners/OnUserRegistered.php',
            <<<'PHP'
<?php
namespace AppModules\Course\Listeners;

use AppModules\Auth\Events\UserRegistered;

class OnUserRegistered
{
    public function handle(UserRegistered $event): void {}
}
PHP
        );

        $analyzer = new ModuleAnalyzer;
        $deps = $analyzer->contractDependencies('Course');
        $this->assertSame(['Auth' => ['UserReaderInterface']], $deps);

        $events = $analyzer->eventDependencies('Course');
        $this->assertSame('Auth', $events['fires'][0]['target']);
        $this->assertSame('UserRegistered', $events['fires'][0]['event']);
        $this->assertSame('Auth', $events['listens'][0]['target']);

        foreach (['ascii', 'dot', 'html', 'mermaid'] as $format) {
            $this->app->offsetUnset(OutputStyle::class);
            $buffer = new BufferedOutput;
            $exit = Artisan::call('modulate:graph', ['--format' => $format], $buffer);
            $rendered = $buffer->fetch();

            $this->assertSame(0, $exit);
            $this->assertStringContainsString('UserReaderInterface', $rendered);
        }
    }

    public function test_init_honors_custom_path_and_namespace_including_dry_run(): void
    {
        config()->set('modulate.path', '../domain-modules');
        config()->set('modulate.namespace', 'DomainModules');

        $this->artisan('modulate:init', ['--dry-run' => true])
            ->expectsOutputToContain('domain-modules')
            ->assertExitCode(0);

        $this->assertDirectoryDoesNotExist($this->domainRoot);

        $this->artisan('modulate:init')->assertExitCode(0);

        $userPath = $this->domainRoot.'/Auth/Models/User.php';
        $this->assertFileExists($userPath);
        $this->assertStringContainsString('namespace DomainModules\\Auth\\Models;', (string) $this->files->get($userPath));

        $legacyUser = app_path('Models/User.php');
        $this->assertFileExists($legacyUser);
        $this->assertStringContainsString('class_alias(\\DomainModules\\Auth\\Models\\User::class, User::class);', (string) $this->files->get($legacyUser));

        $authConfig = config_path('auth.php');
        $originalAuthConfig = is_file($authConfig) ? (string) $this->files->get($authConfig) : null;
        try {
            $this->artisan('modulate:init', ['--strict' => true, '--force' => true])->assertExitCode(0);

            if (is_file($authConfig)) {
                $this->assertStringContainsString('DomainModules\\Auth\\Models\\User::class', (string) $this->files->get($authConfig));
            }
        } finally {
            if ($originalAuthConfig !== null) {
                $this->files->put($authConfig, $originalAuthConfig);
            }
            @unlink($legacyUser);
        }
    }

    public function test_excluded_directories_and_blade_templates_are_skipped_by_scanners(): void
    {
        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');
        config()->set('modulate.check_violations', true);
        config()->set('modulate.table_ownership', [
            'payments' => 'Payment',
        ]);

        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Models');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Coupon/Services');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Coupon/Tests/Feature');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Coupon/Migrations');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Coupon/Resources/views');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Coupon/Views');

        $this->files->put(
            $this->externalRoot.'/Payment/Models/Payment.php',
            "<?php\nnamespace AppModules\\Payment\\Models;\nclass Payment { protected \$table = 'payments'; }\n"
        );
        $this->files->put(
            $this->externalRoot.'/Coupon/Services/CouponService.php',
            "<?php\nnamespace AppModules\\Coupon\\Services;\nclass CouponService {}\n"
        );

        $violatingContent = <<<'PHP'
<?php
namespace AppModules\Coupon\Tests\Feature;

use AppModules\Payment\Models\Payment;
use Illuminate\Support\Facades\DB;

class CouponCheckoutTest
{
    public function run(): void
    {
        $p = Payment::class;
        DB::table('payments')->count();
    }
}
PHP;
        $this->files->put($this->externalRoot.'/Coupon/Tests/Feature/CouponCheckoutTest.php', $violatingContent);
        $this->files->put($this->externalRoot.'/Coupon/Migrations/2026_01_01_000000_seed_coupons.php', $violatingContent);
        $this->files->put($this->externalRoot.'/Coupon/Resources/views/banner.php', $violatingContent);
        $this->files->put($this->externalRoot.'/Coupon/Views/widget.blade.php', $violatingContent);

        foreach ([false, true] as $useAst) {
            config()->set('modulate.use_ast', $useAst);
            $violations = (new ViolationScanner)->scan();
            $this->assertSame([], $violations, sprintf('Expected 0 violations with use_ast=%s', $useAst ? 'true' : 'false'));
        }

        // Overriding exclude_paths to empty allows scanning Tests/Migrations/Resources,
        // while *.blade.php remains excluded.
        config()->set('modulate.exclude_paths', []);
        config()->set('modulate.use_ast', false);
        $unexcludedFiles = array_column((new ViolationScanner)->scan(), 'file');
        $joined = implode("\n", $unexcludedFiles);
        $this->assertStringContainsString('CouponCheckoutTest.php', $joined);
        $this->assertStringContainsString('2026_01_01_000000_seed_coupons.php', $joined);
        $this->assertStringContainsString('Resources/views/banner.php', $joined);
        $this->assertStringNotContainsString('widget.blade.php', $joined);
    }

    public function test_module_analyzer_ignores_contract_imports_inside_tests(): void
    {
        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');

        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Contracts');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Coupon/Services');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Coupon/Tests/Feature');

        $this->files->put(
            $this->externalRoot.'/Payment/Contracts/PaymentGatewayInterface.php',
            "<?php\nnamespace AppModules\\Payment\\Contracts;\ninterface PaymentGatewayInterface {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Coupon/Services/CouponService.php',
            "<?php\nnamespace AppModules\\Coupon\\Services;\nclass CouponService {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Coupon/Tests/Feature/CouponCheckoutTest.php',
            <<<'PHP'
<?php
namespace AppModules\Coupon\Tests\Feature;

use AppModules\Payment\Contracts\PaymentGatewayInterface;

class CouponCheckoutTest
{
    public function test_checkout(PaymentGatewayInterface $gateway): void {}
}
PHP
        );

        $analyzer = new ModuleAnalyzer;
        $this->assertSame([], $analyzer->contractDependencies('Coupon'));
    }

    public function test_check_on_optimize_defaults_to_false_and_exclude_paths_are_configured(): void
    {
        $rawConfig = require dirname(__DIR__, 2).'/config/modulate.php';

        $this->assertFalse($rawConfig['check_on_optimize']);
        $this->assertFalse((bool) config('modulate.check_on_optimize'));
        $this->assertSame(['Tests', 'Migrations', 'Resources'], $rawConfig['exclude_paths']);
    }

    public function test_check_command_normalizes_baseline_and_heuristic_warning_paths(): void
    {
        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');
        config()->set('modulate.check_violations', true);

        $this->files->ensureDirectoryExists($this->externalRoot.'/Course/Models');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Services');

        $this->files->put(
            $this->externalRoot.'/Course/Models/Course.php',
            "<?php\nnamespace AppModules\\Course\\Models;\nclass Course {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Payment/Services/ReportService.php',
            <<<'PHP'
<?php
namespace AppModules\Payment\Services;

use Illuminate\Support\Facades\DB;

class ReportService
{
    public function count(): int
    {
        return DB::table('course_metrics')->count();
    }
}
PHP
        );

        $this->app->offsetUnset(OutputStyle::class);
        $jsonBuffer = new BufferedOutput;
        $jsonExit = Artisan::call('modulate:check', ['--json' => true], $jsonBuffer);
        $payload = json_decode($jsonBuffer->fetch(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $jsonExit);
        $this->assertArrayHasKey('warnings', $payload);
        $this->assertCount(1, $payload['warnings']);
        $this->assertSame('app-modules/Payment/Services/ReportService.php', $payload['warnings'][0]['file']);

        $this->app->offsetUnset(OutputStyle::class);
        $tableBuffer = new BufferedOutput;
        $tableExit = Artisan::call('modulate:check', [], $tableBuffer);
        $tableOutput = $tableBuffer->fetch();

        $this->assertSame(0, $tableExit);
        $warningLines = array_values(array_filter(
            explode("\n", $tableOutput),
            static fn (string $line): bool => str_contains($line, 'course_metrics')
        ));
        $this->assertCount(1, $warningLines);
        $this->assertStringContainsString('(app-modules/Payment/Services/ReportService.php:10)', $warningLines[0]);
        $this->assertStringNotContainsString(base_path(), $warningLines[0]);

        $this->app->offsetUnset(OutputStyle::class);
        $baselineBuffer = new BufferedOutput;
        $baselineExit = Artisan::call('modulate:check', [
            '--generate-baseline' => true,
            '--baseline' => 'app-modules/../modulate-baseline.json',
        ], $baselineBuffer);
        $baselineOutput = $baselineBuffer->fetch();

        $this->assertSame(0, $baselineExit);
        $baselineLines = array_values(array_filter(
            explode("\n", $baselineOutput),
            static fn (string $line): bool => str_contains($line, 'Saved ')
        ));
        $this->assertCount(1, $baselineLines);
        $this->assertStringContainsString('[modulate-baseline.json]', $baselineLines[0]);
        $this->assertStringNotContainsString(base_path(), $baselineLines[0]);
        $this->assertStringNotContainsString('..', $baselineLines[0]);
    }

    public function test_check_command_emits_relative_paths_for_modules_outside_base_path(): void
    {
        $outsideRoot = dirname(base_path()).'/modulate-outside-test-'.uniqid();
        $this->files->ensureDirectoryExists($outsideRoot.'/Course/Models');
        $this->files->ensureDirectoryExists($outsideRoot.'/Payment/Services');

        $this->files->put($outsideRoot.'/Course/Models/Course.php', "<?php\nnamespace AppModules\\Course\\Models;\nclass Course {}\n");
        $this->files->put(
            $outsideRoot.'/Payment/Services/ChargeService.php',
            "<?php\nnamespace AppModules\\Payment\\Services;\nuse AppModules\\Course\\Models\\Course;\nclass ChargeService { public function x(): string { return Course::class; } }\n"
        );

        config()->set('modulate.path', $outsideRoot);
        config()->set('modulate.namespace', 'AppModules');
        config()->set('modulate.check_violations', true);

        try {
            $this->app->offsetUnset(OutputStyle::class);
            $ciBuffer = new BufferedOutput;
            $ciExit = Artisan::call('modulate:check', ['--ci' => true], $ciBuffer);
            $ciOutput = $ciBuffer->fetch();

            $this->assertSame(1, $ciExit);
            $this->assertStringContainsString('::error file=../'.basename($outsideRoot).'/Payment/Services/ChargeService.php', $ciOutput);

            $this->app->offsetUnset(OutputStyle::class);
            $sarifBuffer = new BufferedOutput;
            $sarifExit = Artisan::call('modulate:check', ['--format' => 'sarif'], $sarifBuffer);
            $sarif = json_decode($sarifBuffer->fetch(), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame(1, $sarifExit);
            $uri = $sarif['runs'][0]['results'][0]['locations'][0]['physicalLocation']['artifactLocation']['uri'];
            $this->assertStringStartsWith('../'.basename($outsideRoot).'/', $uri);
            $this->assertFalse(str_starts_with($uri, '/'));
        } finally {
            $this->files->deleteDirectory($outsideRoot);
        }
    }

    private function seedCustomNamespaceModules(): void
    {
        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Models');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Services');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Subscription/Models');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Course/Ports');
        $this->files->ensureDirectoryExists($this->externalRoot.'/Course/Services');

        $this->files->put(
            $this->externalRoot.'/Payment/Models/Payment.php',
            "<?php\nnamespace AppModules\\Payment\\Models;\nclass Payment {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Subscription/Models/Subscription.php',
            "<?php\nnamespace AppModules\\Subscription\\Models;\nclass Subscription {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Course/Ports/CourseReaderInterface.php',
            "<?php\nnamespace AppModules\\Course\\Ports;\ninterface CourseReaderInterface {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Course/Services/CourseService.php',
            "<?php\nnamespace AppModules\\Course\\Services;\nclass CourseService {}\n"
        );
        $this->files->put(
            $this->externalRoot.'/Payment/Services/ChargeService.php',
            <<<'PHP'
<?php

declare(strict_types=1);

namespace AppModules\Payment\Services;

use AppModules\Course\Ports\CourseReaderInterface;
use AppModules\Payment\Models\Payment;
use AppModules\Subscription\Models\{Subscription};

class ChargeService
{
    public function handle(CourseReaderInterface $reader): array
    {
        $own = Payment::class;
        $sub = \AppModules\Subscription\Models\Subscription::query()->count();
        $svc = new \AppModules\Course\Services\CourseService();

        return [$own, $sub, $svc, $reader];
    }
}
PHP
        );
    }

    private function cleanup(): void
    {
        $this->files->deleteDirectory($this->externalRoot);
        $this->files->deleteDirectory($this->domainRoot);
        @unlink(base_path('modulate-baseline.json'));
        config()->set('modulate.path', 'Modules');
        config()->set('modulate.namespace', 'App\\Modules');
        config()->set('modulate.contracts_folder', 'Contracts');
        config()->set('modulate.use_ast', true);
        config()->set('modulate.table_ownership', []);
        config()->set('modulate.exclude_paths', ['Tests', 'Migrations', 'Resources']);
    }
}
