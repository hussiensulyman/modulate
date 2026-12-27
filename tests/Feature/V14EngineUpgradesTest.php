<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Modulate\Support\DependencyGraph;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ModuleContext;
use Modulate\Support\TableOwnershipResolver;
use Modulate\Support\ViolationBaseline;
use Modulate\Support\ViolationScanner;
use Tests\TestCase;

class V14EngineUpgradesTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->cleanup();
        config()->set('modulate.use_ast', true);
        config()->set('modulate.check_violations', true);
    }

    protected function tearDown(): void
    {
        $this->cleanup();

        parent::tearDown();
    }

    public function test_ast_detects_auth_helper_config_facade_array_config_and_db_aliases(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(
            app_path('Modules/Course/Models/Lesson.php'),
            "<?php\nnamespace App\\Modules\\Course\\Models;\nuse Illuminate\\Database\\Eloquent\\Model;\nclass Lesson extends Model {}\n"
        );
        $this->files->put(
            app_path('Modules/Billing/Services/BillingService.php'),
            <<<'PHP'
<?php

namespace App\Modules\Billing\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BillingService
{
    public function run(): void
    {
        $id = auth()->id();
        $flag = Config::get('course.enabled');
        config(['course.mode' => 'strict']);
        DB::table('lessons as l')->count();
        Schema::table('lessons', fn () => null);
        DB::connection('reporting')->table('lessons')->get();
        DB::table('own_table')->join('lessons', 'own_table.lesson_id', '=', 'lessons.id');
        DB::select('SELECT * FROM lessons');
    }
}
PHP
        );

        $scanner = new ViolationScanner;
        $violations = $scanner->scan();
        $types = array_column($violations, 'type');

        $this->assertContains('facade_bypass', $types);
        $this->assertContains('cross_module_config', $types);
        $this->assertGreaterThanOrEqual(4, count(array_filter($types, static fn (string $t): bool => $t === 'cross_module_db_query')));
        $this->assertNotEmpty($scanner->lastScanMetadata()['heuristic_warnings']);
    }

    public function test_table_ownership_strips_comments_and_handles_irregular_plurals(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Category/Models'));
        $this->files->put(
            app_path('Modules/Category/Models/Category.php'),
            "<?php\nnamespace App\\Modules\\Category\\Models;\n// protected \$table = 'fake_commented_table';\nclass Category {}\n"
        );

        $resolver = new TableOwnershipResolver(ModuleContext::fromConfig(), ['Category', 'Billing']);
        $this->assertNull($resolver->resolve('fake_commented_table', 'Billing'));

        $categories = $resolver->resolve('categories', 'Billing');
        $this->assertNotNull($categories);
        $this->assertSame('Category', $categories['owner']);
        $this->assertSame('certain', $categories['certainty']);
    }

    public function test_ast_missing_bindings_ignores_commented_and_imported_only_interfaces(): void
    {
        $base = app_path('Modules/Course');
        $this->files->ensureDirectoryExists($base.'/Contracts');
        $this->files->put(
            $base.'/Contracts/CourseReader.php',
            "<?php\nnamespace App\\Modules\\Course\\Contracts;\ninterface CourseReader {}\n"
        );
        $this->files->put(
            $base.'/CourseServiceProvider.php',
            <<<'PHP'
<?php

namespace App\Modules\Course;

use App\Modules\Course\Contracts\CourseReader;
use Illuminate\Support\ServiceProvider;

class CourseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // $this->app->bind(CourseReader::class, CourseReaderImpl::class);
    }
}
PHP
        );

        $violations = (new ViolationScanner)->scan();
        $missing = array_values(array_filter($violations, static fn (array $v): bool => $v['type'] === 'missing_binding'));

        $this->assertCount(1, $missing);
        $this->assertSame('CourseReader', $missing[0]['target']);
    }

    public function test_graph_tracks_modern_event_dispatch_invoke_union_and_contracts_folder_edges(): void
    {
        $billing = app_path('Modules/Billing');
        $course = app_path('Modules/Course');
        $this->files->ensureDirectoryExists($billing.'/Contracts');
        $this->files->ensureDirectoryExists($billing.'/Events');
        $this->files->ensureDirectoryExists($billing.'/Services');
        $this->files->ensureDirectoryExists($course.'/Contracts');
        $this->files->ensureDirectoryExists($course.'/Listeners');
        $this->files->ensureDirectoryExists($course.'/Migrations');

        $this->files->put($billing.'/Events/InvoicePaid.php', "<?php\nnamespace App\\Modules\\Billing\\Events;\nclass InvoicePaid { public static function dispatch(): void {} }\n");
        $this->files->put($course.'/Contracts/CourseReader.php', "<?php\nnamespace App\\Modules\\Course\\Contracts;\ninterface CourseReader { public function find(int \$id): array; }\n");
        $this->files->put(
            $billing.'/Contracts/BillingReader.php',
            "<?php\nnamespace App\\Modules\\Billing\\Contracts;\nuse App\\Modules\\Course\\Contracts\\CourseReader;\ninterface BillingReader { function summarize(CourseReader \$reader); }\n"
        );
        $this->files->put(
            $billing.'/Services/BillingService.php',
            "<?php\nnamespace App\\Modules\\Billing\\Services;\nuse App\\Modules\\Billing\\Events\\InvoicePaid;\nclass BillingService { public function pay(): void { InvoicePaid::dispatch(); } }\n"
        );
        $this->files->put(
            $course.'/Listeners/OnInvoicePaid.php',
            "<?php\nnamespace App\\Modules\\Course\\Listeners;\nuse App\\Modules\\Billing\\Events\\InvoicePaid;\nclass OnInvoicePaid { public function __invoke(InvoicePaid|\\stdClass \$event): void {} }\n"
        );
        $this->files->put(
            $course.'/Migrations/2026_01_01_000000_create_enrollments.php',
            "<?php\n\$table->foreignId('user_id')->constrained();\n\$table->foreignUuid(\"billing_id\")->constrained(\"billings\");\n"
        );

        $graph = DependencyGraph::build(ModuleContext::fromConfig(), true);
        $this->assertArrayHasKey('Course', $graph->contractDependencies('Billing'));
        $this->assertSame('InvoicePaid', $graph->ownedDispatchedEvents('Billing')[0]['event']);
        $this->assertSame('InvoicePaid', $graph->eventDependencies('Course')['listens'][0]['event']);

        $analyzer = new ModuleAnalyzer(ModuleContext::fromConfig(), $graph);
        $this->assertArrayHasKey('Billing', $analyzer->inboundContractConsumers('Course'));
        $this->assertArrayHasKey('Course', $analyzer->inboundEventListeners('Billing'));
        $this->assertContains('user_id -> users.id', $analyzer->foreignKeyCandidates('Course'));
        $this->assertContains('billing_id -> billings.id', $analyzer->foreignKeyCandidates('Course'));
        $this->assertSame(['summarize(\App\Modules\Course\Contracts\CourseReader $reader)'], $analyzer->exposedContractsWithMethods('Billing')['BillingReader']);

        $this->artisan('modulate:extract', ['name' => 'Billing'])
            ->expectsOutputToContain('InvoicePaid (owned)')
            ->expectsOutputToContain('Course listens to InvoicePaid')
            ->assertExitCode(0);
    }

    public function test_baseline_rejects_corrupt_json_and_prunes_stale_entries(): void
    {
        $baselinePath = base_path('modulate-baseline.json');
        $this->files->put($baselinePath, '{ invalid json');

        try {
            $exit = Artisan::call('modulate:check', ['--json' => true]);
            $decoded = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(1, $exit);
            $this->assertStringContainsString('Invalid baseline JSON', $decoded['error']);

            $baseline = new ViolationBaseline;
            $baseline->write([
                ['type' => 'direct_model_import', 'file' => 'app/Modules/A/Foo.php', 'line' => 5, 'column' => 1, 'target' => 'App\\Modules\\B\\Models\\Bar', 'message' => 'msg', 'fix' => 'fix'],
            ], $baselinePath);

            $this->artisan('modulate:check', ['--fail-on-stale-baseline' => true])
                ->assertExitCode(1);

            $this->artisan('modulate:check', ['--prune-baseline' => true])
                ->expectsOutputToContain('Pruned 1 stale baseline')
                ->assertExitCode(0);
        } finally {
            @unlink($baselinePath);
        }
    }

    public function test_health_supports_nested_contracts_and_no_resolve(): void
    {
        $base = app_path('Modules/Nested');
        $this->files->ensureDirectoryExists($base.'/Contracts/Repositories');
        $this->files->ensureDirectoryExists($base.'/Routes');
        $this->files->ensureDirectoryExists($base.'/Migrations');
        $this->files->ensureDirectoryExists($base.'/Tests/Unit');
        $this->files->put(
            $base.'/Contracts/Repositories/NestedRepoInterface.php',
            "<?php\nnamespace App\\Modules\\Nested\\Contracts\\Repositories;\ninterface NestedRepoInterface {}\n"
        );
        $this->files->put(
            $base.'/NestedServiceProvider.php',
            <<<'PHP'
<?php
namespace App\Modules\Nested;
use App\Modules\Nested\Contracts\Repositories\NestedRepoInterface;
use Illuminate\Support\ServiceProvider;
class NestedServiceProvider extends ServiceProvider {
    public function register(): void {
        $this->app->bind(NestedRepoInterface::class, function (): never {
            throw new \RuntimeException('SHOULD_NOT_RUN_WITH_NO_RESOLVE');
        });
    }
}
PHP
        );
        $this->files->put($base.'/Routes/routes.php', "<?php\n");

        $this->artisan('modulate:health', ['--no-resolve' => true])->assertExitCode(0);
        $this->artisan('modulate:health')
            ->expectsOutputToContain('SHOULD_NOT_RUN_WITH_NO_RESOLVE')
            ->assertExitCode(1);
    }

    public function test_make_commands_guard_overwrites_fix_service_suffix_and_reject_reserved_keywords(): void
    {
        $this->artisan('modulate:make', ['name' => 'Class'])
            ->expectsOutputToContain('reserved PHP keyword')
            ->assertExitCode(1);

        $this->artisan('modulate:make', ['name' => 'Payment'])->assertExitCode(0);

        $this->artisan('modulate:make-service', ['module' => 'Payment', 'name' => 'StripeService'])
            ->expectsOutputToContain('StripeService')
            ->assertExitCode(0);

        $this->assertFileExists(app_path('Modules/Payment/Services/StripeService.php'));
        $this->assertFileDoesNotExist(app_path('Modules/Payment/Services/StripeServiceService.php'));

        $this->artisan('modulate:make-model', ['module' => 'Payment', 'name' => 'Payment'])
            ->expectsOutputToContain('already exists')
            ->assertExitCode(1);

        $this->artisan('modulate:make-model', ['module' => 'Payment', 'name' => 'Payment', '--force' => true])
            ->assertExitCode(0);
    }

    public function test_doctor_supports_all_flag(): void
    {
        $this->artisan('modulate:doctor', ['--all' => true, '--json' => true])
            ->assertExitCode(0);
    }

    private function cleanup(): void
    {
        foreach (['Course', 'Billing', 'Category', 'Nested', 'Payment'] as $mod) {
            $this->files->deleteDirectory(app_path('Modules/'.$mod));
        }
        $this->files->deleteDirectory(base_path('tests/E2E'));
    }
}
