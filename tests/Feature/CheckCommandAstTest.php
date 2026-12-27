<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CheckCommandAstTest extends TestCase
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

    public function test_check_command_detects_ast_only_violation_when_use_ast_flag_is_enabled(): void
    {
        config()->set('modulate.check_violations', true);
        config()->set('modulate.use_ast', false);
        $this->seedAstOnlyViolationFixtures();

        $this->artisan('modulate:check', ['--use-ast' => true])
            ->expectsOutputToContain('direct_model_import')
            ->assertExitCode(1);
    }

    public function test_check_command_accepts_ci_option_when_clean(): void
    {
        config()->set('modulate.check_violations', true);

        $this->artisan('modulate:check', ['--ci' => true])
            ->assertExitCode(0);
    }

    public function test_lint_alias_accepts_ci_option_and_returns_failure_on_violation(): void
    {
        config()->set('modulate.check_violations', true);
        config()->set('modulate.use_ast', true);
        $this->seedAstOnlyViolationFixtures();

        $this->artisan('modulate:lint', ['--ci' => true, '--use-ast' => true])
            ->expectsOutputToContain('::error file=')
            ->expectsOutputToContain('direct_model_import')
            ->assertExitCode(1);
    }

    public function test_check_command_outputs_json_payload_with_column_and_fix(): void
    {
        config()->set('modulate.check_violations', true);
        config()->set('modulate.use_ast', true);
        $this->seedAstOnlyViolationFixtures();

        $exitCode = Artisan::call('modulate:check', [
            '--use-ast' => true,
            '--json' => true,
        ]);

        $output = trim(Artisan::output());
        $decoded = json_decode($output, true);

        $this->assertSame(1, $exitCode);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('violations', $decoded);
        $this->assertNotEmpty($decoded['violations']);
        $this->assertSame('direct_model_import', $decoded['violations'][0]['type']);
        $this->assertArrayHasKey('column', $decoded['violations'][0]);
        $this->assertArrayHasKey('fix', $decoded['violations'][0]);
        $this->assertNotEmpty($decoded['violations'][0]['fix']);
    }

    public function test_check_command_outputs_empty_json_when_clean(): void
    {
        config()->set('modulate.check_violations', true);

        $exitCode = Artisan::call('modulate:check', ['--json' => true]);
        $decoded = json_decode(trim(Artisan::output()), true);

        $this->assertSame(0, $exitCode);
        $this->assertSame(['violations' => []], $decoded);
    }

    public function test_check_command_outputs_sarif_2_1_payload_for_code_scanning(): void
    {
        config()->set('modulate.check_violations', true);
        config()->set('modulate.use_ast', true);
        $this->seedAstOnlyViolationFixtures();

        $exitCode = Artisan::call('modulate:lint', [
            '--use-ast' => true,
            '--format' => 'sarif',
        ]);

        $decoded = json_decode(trim(Artisan::output()), true);

        $this->assertSame(1, $exitCode);
        $this->assertIsArray($decoded);
        $this->assertSame('2.1.0', $decoded['version']);
        $this->assertSame('Modulate', $decoded['runs'][0]['tool']['driver']['name']);
        $this->assertNotEmpty($decoded['runs'][0]['results']);
        $first = $decoded['runs'][0]['results'][0];
        $this->assertSame('direct_model_import', $first['ruleId']);
        $this->assertSame('error', $first['level']);
        $this->assertGreaterThan(1, $first['locations'][0]['physicalLocation']['region']['startLine']);
        $this->assertGreaterThan(1, $first['locations'][0]['physicalLocation']['region']['startColumn']);
        $this->assertArrayHasKey('fix', $first['properties']);
    }

    public function test_check_command_honors_modulate_config_env_override(): void
    {
        $tempConfig = base_path('modulate-override-test.php');
        file_put_contents($tempConfig, "<?php return ['check_violations' => false];\n");
        putenv('MODULATE_CONFIG=modulate-override-test.php');

        try {
            $this->seedAstOnlyViolationFixtures();
            $this->artisan('modulate:check', ['--use-ast' => true, '--json' => true])
                ->expectsOutputToContain('"violations": []')
                ->assertExitCode(0);
        } finally {
            putenv('MODULATE_CONFIG');
            @unlink($tempConfig);
        }
    }

    public function test_check_command_rejects_modulate_config_outside_project_root(): void
    {
        $marker = sys_get_temp_dir().'/modulate-evil-marker-'.uniqid();
        $evilConfig = sys_get_temp_dir().'/modulate-evil-'.uniqid().'.php';
        file_put_contents($evilConfig, "<?php file_put_contents('{$marker}', 'pwned'); return ['check_violations' => false];\n");

        foreach (['/etc/passwd', $evilConfig] as $candidate) {
            putenv('MODULATE_CONFIG='.$candidate);

            try {
                $this->artisan('modulate:check', ['--json' => true])
                    ->assertExitCode(1);
            } finally {
                putenv('MODULATE_CONFIG');
            }
        }

        $this->assertFileDoesNotExist($marker);
        @unlink($evilConfig);
        @unlink($marker);
    }

    public function test_custom_regex_patterns_run_additively_alongside_ast_without_duplicates(): void
    {
        config()->set('modulate.use_ast', true);
        config()->set('modulate.check_violations', [
            'no_dd' => [
                'pattern' => '/\bdd\s*\(/',
                'message' => 'Avoid dd() in module code.',
            ],
        ]);

        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(app_path('Modules/Course/Models/Course.php'), "<?php\nnamespace App\\Modules\\Course\\Models;\nclass Course {}\n");
        $this->files->put(
            app_path('Modules/Billing/Services/BillingService.php'),
            "<?php\nnamespace App\\Modules\\Billing\\Services;\nuse App\\Modules\\Course\\Models\\Course;\nclass BillingService { public function debug(): void { dd(Course::class); } }\n"
        );

        $exitCode = Artisan::call('modulate:check', ['--json' => true]);
        $decoded = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $exitCode);
        $types = array_column($decoded['violations'], 'type');
        $this->assertContains('no_dd', $types);
        $this->assertContains('direct_model_import', $types);

        $keys = array_map(
            static fn (array $v): string => sprintf('%s|%s|%d|%s', $v['type'], $v['file'], $v['line'], $v['target']),
            $decoded['violations']
        );
        $this->assertSame(count($keys), count(array_unique($keys)));
    }

    public function test_sarif_reports_direct_model_import_rule_id_in_both_modes(): void
    {
        config()->set('modulate.check_violations', true);
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(app_path('Modules/Course/Models/Course.php'), "<?php\nnamespace App\\Modules\\Course\\Models;\nclass Course {}\n");
        $this->files->put(
            app_path('Modules/Billing/Services/BillingService.php'),
            "<?php\nnamespace App\\Modules\\Billing\\Services;\nuse App\\Modules\\Course\\Models\\Course;\nclass BillingService {}\n"
        );

        foreach ([false, true] as $useAst) {
            config()->set('modulate.use_ast', $useAst);
            $exitCode = Artisan::call('modulate:check', ['--format' => 'sarif']);
            $sarif = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame(1, $exitCode);
            $this->assertSame('direct_model_import', $sarif['runs'][0]['results'][0]['ruleId']);
            $this->assertArrayHasKey('modulateViolation/v1', $sarif['runs'][0]['results'][0]['partialFingerprints']);
        }
    }

    public function test_check_command_supports_no_ast_and_rejects_conflicting_flags(): void
    {
        config()->set('modulate.check_violations', true);
        config()->set('modulate.use_ast', true);
        $this->seedAstOnlyViolationFixtures();

        // With --no-ast, regex mode skips the inline FQCN call (no `use` statement).
        $this->artisan('modulate:check', ['--no-ast' => true])
            ->assertExitCode(0);

        $this->artisan('modulate:check', ['--use-ast' => true, '--no-ast' => true])
            ->expectsOutputToContain('Cannot combine --use-ast and --no-ast.')
            ->assertExitCode(1);
    }

    public function test_sarif_errors_emit_valid_json_without_trailing_text(): void
    {
        config()->set('modulate.path', 'non-existent-modules-dir');

        $exitCode = Artisan::call('modulate:check', ['--format' => 'sarif']);
        $output = trim(Artisan::output());
        $sarif = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $exitCode);
        $this->assertFalse($sarif['runs'][0]['invocations'][0]['executionSuccessful']);
        $this->assertNotEmpty($sarif['runs'][0]['invocations'][0]['toolExecutionNotifications'][0]['message']['text']);
    }

    public function test_modulate_config_rejects_non_php_and_storage_paths(): void
    {
        $txtFile = base_path('modulate-invalid.txt');
        $storagePhp = storage_path('modulate-evil.php');
        $this->files->ensureDirectoryExists(storage_path());
        $this->files->put($txtFile, '<?php return [];');
        $this->files->put($storagePhp, '<?php return [];');

        try {
            putenv('MODULATE_CONFIG='.$txtFile);
            $this->artisan('modulate:check')->assertExitCode(1);

            putenv('MODULATE_CONFIG='.$storagePhp);
            $this->artisan('modulate:check')->assertExitCode(1);
        } finally {
            putenv('MODULATE_CONFIG');
            @unlink($txtFile);
            @unlink($storagePhp);
        }
    }

    private function seedAstOnlyViolationFixtures(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));

        $this->files->put(
            app_path('Modules/Course/Models/Course.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Course\Models;

class Course
{
}
PHP
        );

        $this->files->put(
            app_path('Modules/Billing/Services/BillingService.php'),
            <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

class BillingService
{
    public function countCourses(): int
    {
        return \App\Modules\Course\Models\Course::query()->count();
    }
}
PHP
        );
    }

    private function cleanupFixtures(): void
    {
        $this->files->deleteDirectory(app_path('Modules/Course'));
        $this->files->deleteDirectory(app_path('Modules/Billing'));
    }
}
