<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Modulate\Support\ViolationScanner;
use Tests\TestCase;

class ViolationScannerTest extends TestCase
{
    private Filesystem $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->cleanupFixtures();
    }

    protected function tearDown(): void
    {
        $this->cleanupFixtures();

        parent::tearDown();
    }

    public function test_it_detects_cross_module_imports_facade_bypasses_and_missing_bindings(): void
    {
        config()->set('modulate.check_violations', true);
        $this->seedViolationFixtures();

        $violations = (new ViolationScanner)->scan();
        $types = array_column($violations, 'type');

        $this->assertContains('direct_service_import', $types);
        $this->assertContains('facade_bypass', $types);
        $this->assertContains('missing_binding', $types);

        config()->set('modulate.use_ast', false);
        $regexTypes = array_column((new ViolationScanner)->scan(), 'type');
        $this->assertContains('direct_service_import', $regexTypes);
        $this->assertContains('facade_bypass', $regexTypes);
        $this->assertContains('missing_binding', $regexTypes);
    }

    public function test_it_supports_custom_regex_patterns_from_config(): void
    {
        config()->set('modulate.check_violations', [
            'forbidden_call' => [
                'pattern' => '/ForbiddenCall\s*\(/',
                'message' => 'Forbidden call detected.',
            ],
        ]);

        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));
        $this->files->put(
            app_path('Modules/Billing/Services/UnsafeService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

class UnsafeService
{
    public function run(): void
    {
        ForbiddenCall();
    }
}
PHP
        );

        $violations = (new ViolationScanner)->scan();

        $this->assertNotEmpty($violations);
        $this->assertSame('forbidden_call', $violations[0]['type']);
    }

    public function test_it_returns_empty_when_checks_are_disabled(): void
    {
        config()->set('modulate.check_violations', false);

        $this->assertSame([], (new ViolationScanner)->scan());
    }

    public function test_it_exempts_auth_facade_inside_auth_and_ignores_laravel_builtin_config_keys(): void
    {
        config()->set('modulate.check_violations', true);
        $this->files->ensureDirectoryExists(app_path('Modules/Auth/Services'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));

        $this->files->put(
            app_path('Modules/Auth/Services/SessionService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use Illuminate\Support\Facades\Auth;

class SessionService
{
    public function current(): mixed
    {
        $appName = config('app.name');
        $own = config('auth.defaults.guard');

        return Auth::user() ?? [$appName, $own];
    }
}
PHP
        );

        $this->files->put(
            app_path('Modules/Billing/Services/ReportService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use Illuminate\Support\Facades\DB;

class ReportService
{
    public function summary(): array
    {
        $currency = config('billing.currency');
        $courseFee = config('course.default_fee');
        $rows = DB::table('courses')->get();

        return [$currency, $courseFee, $rows];
    }
}
PHP
        );

        // Regex mode
        config()->set('modulate.use_ast', false);
        $regexViolations = (new ViolationScanner)->scan();
        $regexTypes = array_column($regexViolations, 'type');

        $this->assertNotContains('facade_bypass', $regexTypes);
        $this->assertContains('cross_module_config', $regexTypes);
        $this->assertContains('cross_module_db_query', $regexTypes);
        $this->assertCount(2, $regexViolations);

        // AST mode
        config()->set('modulate.use_ast', true);
        $astViolations = (new ViolationScanner)->scan();
        $astTypes = array_column($astViolations, 'type');

        $this->assertNotContains('facade_bypass', $astTypes);
        $this->assertContains('cross_module_config', $astTypes);
        $this->assertContains('cross_module_db_query', $astTypes);
        $this->assertCount(2, $astViolations);
    }

    public function test_it_respects_custom_namespace_and_contracts_folder(): void
    {
        config()->set('modulate.path', 'Domains');
        config()->set('modulate.namespace', 'App\\Domains');
        config()->set('modulate.contracts_folder', 'Ports');
        config()->set('modulate.check_violations', true);

        $this->files->ensureDirectoryExists(app_path('Domains/Course/Ports'));
        $this->files->ensureDirectoryExists(app_path('Domains/Billing/Services'));

        $this->files->put(
            app_path('Domains/Billing/Services/CheckoutService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Domains\Billing\Services;

use App\Domains\Course\Ports\CourseServiceInterface;
use App\Domains\Course\Models\Course;

class CheckoutService
{
}
PHP
        );

        try {
            config()->set('modulate.use_ast', false);
            $regexViolations = (new ViolationScanner)->scan();
            $this->assertCount(1, $regexViolations);
            $this->assertSame('direct_model_import', $regexViolations[0]['type']);

            config()->set('modulate.use_ast', true);
            $astViolations = (new ViolationScanner)->scan();
            $this->assertCount(1, $astViolations);
            $this->assertSame('direct_model_import', $astViolations[0]['type']);
        } finally {
            $this->files->deleteDirectory(app_path('Domains'));
        }
    }

    public function test_scanners_allow_events_and_shared_primitives_but_block_models_and_services(): void
    {
        config()->set('modulate.check_violations', true);

        $this->files->ensureDirectoryExists(app_path('Modules/Shared/DTOs'));
        $this->files->ensureDirectoryExists(app_path('Modules/Shared/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Shared/Services'));
        $this->files->ensureDirectoryExists(app_path('Modules/Auth/Contracts'));
        $this->files->ensureDirectoryExists(app_path('Modules/Auth/Events'));
        $this->files->ensureDirectoryExists(app_path('Modules/Auth/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Services'));

        $this->files->put(
            app_path('Modules/Course/Services/CourseService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course\Services;

use App\Modules\Shared\DTOs\BaseDTO;
use App\Modules\Auth\Events\UserRegistered;
use App\Modules\Auth\Contracts\UserReaderInterface;
use App\Modules\Shared\Models\AuditLog;
use App\Modules\Shared\Services\HelperService;
use App\Modules\Auth\Models\User;

class CourseService
{
    public function handle(
        BaseDTO $dto,
        UserRegistered $event,
        UserReaderInterface $reader,
        AuditLog $log,
        HelperService $helper,
        User $user,
    ): void {}
}
PHP
        );

        foreach ([false, true] as $useAst) {
            config()->set('modulate.use_ast', $useAst);
            $violations = (new ViolationScanner)->scan();
            $targets = array_values(array_unique(array_column($violations, 'target')));
            sort($targets);

            $this->assertSame([
                'App\\Modules\\Auth\\Models\\User',
                'App\\Modules\\Shared\\Models\\AuditLog',
                'App\\Modules\\Shared\\Services\\HelperService',
            ], $targets, sprintf('Unexpected targets with use_ast=%s', $useAst ? 'true' : 'false'));
        }
    }

    public function test_regex_and_ast_emit_identical_rule_ids_for_import_violations(): void
    {
        config()->set('modulate.check_violations', true);

        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Support'));
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Services'));

        $this->files->put(
            app_path('Modules/Course/Services/EnrollmentService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Support\PriceHelper;

class EnrollmentService {}
PHP
        );

        config()->set('modulate.use_ast', false);
        $regexTypes = array_column((new ViolationScanner)->scan(), 'type');
        sort($regexTypes);

        config()->set('modulate.use_ast', true);
        $astTypes = array_column((new ViolationScanner)->scan(), 'type');
        sort($astTypes);

        $expected = [
            'cross_module_import',
            'direct_model_import',
            'direct_service_import',
        ];
        $this->assertSame($expected, $regexTypes);
        $this->assertSame($expected, $astTypes);
    }

    public function test_model_import_suppresses_duplicate_cross_module_db_query_on_same_line(): void
    {
        config()->set('modulate.check_violations', true);

        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(
            app_path('Modules/Course/Models/Course.php'),
            "<?php\nnamespace App\\Modules\\Course\\Models;\nclass Course {}\n"
        );
        $this->files->put(
            app_path('Modules/Billing/Services/CourseReportService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Course\Models\Course;
use Illuminate\Support\Facades\DB;

class CourseReportService
{
    public function summary(): array
    {
        $viaModel = Course::query()->count();
        $viaInline = \App\Modules\Course\Models\Course::query()->count();
        $viaDb = DB::table('courses')->count();

        return [$viaModel, $viaInline, $viaDb];
    }
}
PHP
        );

        foreach ([false, true] as $useAst) {
            config()->set('modulate.use_ast', $useAst);
            $violations = (new ViolationScanner)->scan();

            // Model query lines (14 and 15) must never carry both direct_model_import and cross_module_db_query.
            foreach ([14, 15] as $queryLine) {
                $onLine = array_values(array_filter(
                    $violations,
                    static fn (array $v): bool => $v['line'] === $queryLine
                ));

                if ($useAst) {
                    $this->assertCount(1, $onLine, sprintf('Expected 1 violation on line %d with use_ast=true', $queryLine));
                    $this->assertSame('direct_model_import', $onLine[0]['type']);
                } else {
                    $this->assertSame([], $onLine);
                }
            }

            // Raw DB::table('courses') on line 16 must still be reported in both modes.
            $rawDbLine = array_values(array_filter(
                $violations,
                static fn (array $v): bool => $v['line'] === 16
            ));
            $this->assertCount(1, $rawDbLine, sprintf('Expected 1 violation on line 16 with use_ast=%s', $useAst ? 'true' : 'false'));
            $this->assertSame('cross_module_db_query', $rawDbLine[0]['type']);
        }
    }

    private function seedViolationFixtures(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Contracts'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(
            app_path('Modules/Course/Contracts/CourseServiceInterface.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course\Contracts;

interface CourseServiceInterface
{
}
PHP
        );

        // Intentionally missing interface binding reference.
        $this->files->put(
            app_path('Modules/Course/CourseServiceProvider.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course;

use Illuminate\Support\ServiceProvider;

class CourseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }
}
PHP
        );

        $this->files->put(
            app_path('Modules/Billing/Services/BillingService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Course\Services\CourseService;
use Illuminate\Support\Facades\Auth;

class BillingService
{
    public function actor(): mixed
    {
        return Auth::user();
    }
}
PHP
        );
    }

    private function cleanupFixtures(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Auth'));
        $this->files->deleteDirectory(app_path('Modules/Course'));
        $this->files->deleteDirectory(app_path('Modules/Billing'));
    }
}
