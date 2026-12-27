<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Modulate\ModulateServiceProvider;
use Modulate\Support\CompatibilityScanner;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ModuleContext;
use Modulate\Support\ViolationScanner;
use Tests\TestCase;

class V20BreakingUpgradesTest extends TestCase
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

    public function test_invalid_discovery_mode_throws_exception_and_hybrid_is_removed(): void
    {
        config()->set('modulate.discovery', 'hybrid');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid modulate.discovery mode [hybrid]');

        ModulateServiceProvider::discoverProviders(ignoreManifest: true);
    }

    public function test_strict_infrastructure_allowed_namespaces_blocks_shared_actions(): void
    {
        $shared = app_path('Modules/Shared');
        $billing = app_path('Modules/Billing');
        $this->files->ensureDirectoryExists($shared.'/DTOs');
        $this->files->ensureDirectoryExists($shared.'/Actions');
        $this->files->ensureDirectoryExists($billing.'/Services');

        $this->files->put($shared.'/DTOs/MoneyDTO.php', "<?php\nnamespace App\\Modules\\Shared\\DTOs;\nclass MoneyDTO {}\n");
        $this->files->put($shared.'/Actions/ChargeAction.php', "<?php\nnamespace App\\Modules\\Shared\\Actions;\nclass ChargeAction {}\n");
        $this->files->put(
            $billing.'/Services/BillingService.php',
            <<<'PHP'
<?php
namespace App\Modules\Billing\Services;

use App\Modules\Shared\Actions\ChargeAction;
use App\Modules\Shared\DTOs\MoneyDTO;

class BillingService
{
    public function handle(MoneyDTO $money, ChargeAction $action): void {}
}
PHP
        );

        $violations = (new ViolationScanner)->scan();
        $targets = array_column($violations, 'target');

        $this->assertContains('App\\Modules\\Shared\\Actions\\ChargeAction', $targets);
        $this->assertNotContains('App\\Modules\\Shared\\DTOs\\MoneyDTO', $targets);
    }

    public function test_tarjan_scc_detects_cycles_and_respects_cap(): void
    {
        foreach (['A', 'B', 'C'] as $mod) {
            $this->files->ensureDirectoryExists(app_path("Modules/{$mod}/Contracts"));
            $this->files->ensureDirectoryExists(app_path("Modules/{$mod}/Services"));
            $this->files->put(
                app_path("Modules/{$mod}/Contracts/{$mod}Reader.php"),
                "<?php\nnamespace App\\Modules\\{$mod}\\Contracts;\ninterface {$mod}Reader {}\n"
            );
        }

        // Complete directed 3-cycle: A->B, B->C, C->A, plus B->A, C->B, A->C.
        $this->files->put(app_path('Modules/A/Services/AService.php'), "<?php\nnamespace App\\Modules\\A\\Services;\nuse App\\Modules\\B\\Contracts\\BReader;\nuse App\\Modules\\C\\Contracts\\CReader;\nclass AService {}\n");
        $this->files->put(app_path('Modules/B/Services/BService.php'), "<?php\nnamespace App\\Modules\\B\\Services;\nuse App\\Modules\\A\\Contracts\\AReader;\nuse App\\Modules\\C\\Contracts\\CReader;\nclass BService {}\n");
        $this->files->put(app_path('Modules/C/Services/CService.php'), "<?php\nnamespace App\\Modules\\C\\Services;\nuse App\\Modules\\A\\Contracts\\AReader;\nuse App\\Modules\\B\\Contracts\\BReader;\nclass CService {}\n");

        $analyzer = new ModuleAnalyzer(ModuleContext::fromConfig());
        $allCycles = $analyzer->detectCircularDependencies();
        $capped = $analyzer->detectCircularDependencies(maxCycles: 2);

        $this->assertNotEmpty($allCycles);
        $this->assertCount(2, $capped);
    }

    public function test_graph_include_violations_and_extracted_zoom_pan_html_template(): void
    {
        $this->files->ensureDirectoryExists(app_path('Modules/Course/Models'));
        $this->files->ensureDirectoryExists(app_path('Modules/Billing/Services'));
        $this->files->put(app_path('Modules/Course/Models/Course.php'), "<?php\nnamespace App\\Modules\\Course\\Models;\nclass Course {}\n");
        $this->files->put(app_path('Modules/Billing/Services/BillingService.php'), "<?php\nnamespace App\\Modules\\Billing\\Services;\nuse App\\Modules\\Course\\Models\\Course;\nclass BillingService {}\n");

        $exit = Artisan::call('modulate:graph', ['--format' => 'mermaid', '--include-violations' => true]);
        $mermaid = Artisan::output();
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('violation: Course', $mermaid);

        $htmlExit = Artisan::call('modulate:graph', ['--format' => 'html', '--include-violations' => true]);
        $html = Artisan::output();
        $this->assertSame(0, $htmlExit);
        $this->assertStringContainsString('id="search"', $html);
        $this->assertStringContainsString('id="reset-view"', $html);
        $this->assertStringContainsString('wheel', $html);
        $this->assertStringContainsString('dragging', $html);
    }

    public function test_bundled_json_compatibility_registry_loads_all_packages(): void
    {
        $jsonPath = dirname(__DIR__, 2).'/resources/compatibility.json';
        $this->assertFileExists($jsonPath);

        $parsed = (new CompatibilityScanner)->parseCompatibilityJson((string) file_get_contents($jsonPath));
        $this->assertGreaterThanOrEqual(15, count($parsed));
        $this->assertSame('needs-setup', $parsed['laravel/sanctum']['status']);
        $this->assertSame('compatible', $parsed['laravel/horizon']['status']);

        $exit = Artisan::call('modulate:doctor', ['--installed' => 'laravel/sanctum', '--json' => true]);
        $decoded = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $exit);
        $this->assertSame('laravel/sanctum', $decoded[0]['package']);
    }

    private function cleanup(): void
    {
        foreach (['Shared', 'Billing', 'Course', 'A', 'B', 'C'] as $mod) {
            $this->files->deleteDirectory(app_path('Modules/'.$mod));
        }
        config()->set('modulate.discovery', 'auto');
    }
}
