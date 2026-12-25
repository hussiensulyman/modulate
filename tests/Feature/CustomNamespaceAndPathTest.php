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
            $this->artisan('modulate:init', ['--strict' => true])->assertExitCode(0);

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
        config()->set('modulate.path', 'Modules');
        config()->set('modulate.namespace', 'App\\Modules');
        config()->set('modulate.contracts_folder', 'Contracts');
        config()->set('modulate.use_ast', false);
        config()->set('modulate.table_ownership', []);
    }
}
