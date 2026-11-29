<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modulate\Support\CompatibilityScanner;
use Tests\TestCase;

class CompatibilityScannerTest extends TestCase
{
    public function test_parse_compatibility_list_extracts_yaml_frontmatter_blocks(): void
    {
        $markdown = <<<'MD'
# Compatibility

---
package: laravel/sanctum
status: needs-setup
notes: Sanctum user model integration required.
action: "Add HasApiTokens to User model in Auth module"
---

Some prose in between.

---
package: spatie/laravel-permission
status: compatible
notes: Works as-is.
action: "-"
---
MD;

        $scanner = new CompatibilityScanner();
        $parsed = $scanner->parseCompatibilityList($markdown);

        $this->assertArrayHasKey('laravel/sanctum', $parsed);
        $this->assertSame('needs-setup', $parsed['laravel/sanctum']['status']);
        $this->assertSame(
            'Add HasApiTokens to User model in Auth module',
            $parsed['laravel/sanctum']['action']
        );
        $this->assertSame('Sanctum user model integration required.', $parsed['laravel/sanctum']['notes']);

        $this->assertArrayHasKey('spatie/laravel-permission', $parsed);
        $this->assertSame('compatible', $parsed['spatie/laravel-permission']['status']);
    }

    public function test_parse_compatibility_list_ignores_non_yaml_hr_dividers(): void
    {
        $markdown = "# Compatibility\n\n---\n\n## Section title\n\n---\n";

        $scanner = new CompatibilityScanner();
        $parsed = $scanner->parseCompatibilityList($markdown);

        $this->assertEmpty($parsed);
    }

    public function test_check_installed_packages_maps_known_and_unknown_statuses(): void
    {
        $scanner = new CompatibilityScanner();

        $compatibility = [
            'laravel/sanctum' => [
                'package' => 'laravel/sanctum',
                'status' => 'needs-setup',
                'notes' => 'Requires auth model update.',
                'action' => 'Add HasApiTokens.',
            ],
        ];

        $results = $scanner->checkInstalledPackages(
            ['laravel/sanctum', 'vendor/unknown-package'],
            $compatibility
        );

        $mapped = [];
        foreach ($results as $result) {
            $mapped[$result['package']] = $result;
        }

        $this->assertSame('needs-setup', $mapped['laravel/sanctum']['status']);
        $this->assertSame('unknown', $mapped['vendor/unknown-package']['status']);
    }

    public function test_check_installed_packages_returns_ok_for_compatible_status(): void
    {
        $scanner = new CompatibilityScanner();

        $compatibility = [
            'laravel/horizon' => [
                'package' => 'laravel/horizon',
                'status' => 'compatible',
                'notes' => 'Works out of the box.',
                'action' => '-',
            ],
        ];

        $results = $scanner->checkInstalledPackages(['laravel/horizon'], $compatibility);

        $this->assertCount(1, $results);
        $this->assertSame('compatible', $results[0]['status']);
    }

    public function test_check_installed_packages_returns_sorted_results(): void
    {
        $scanner = new CompatibilityScanner();

        $results = $scanner->checkInstalledPackages(
            ['vendor/z-package', 'vendor/a-package', 'vendor/m-package'],
            []
        );

        $packages = array_column($results, 'package');
        $this->assertSame(['vendor/a-package', 'vendor/m-package', 'vendor/z-package'], $packages);
    }

    public function test_bundled_compatibility_markdown_indexes_all_fifteen_packages(): void
    {
        $scanner = new CompatibilityScanner();
        $markdown = (string) file_get_contents(dirname(__DIR__, 2).'/docs/compatibility.md');
        $parsed = $scanner->parseCompatibilityList($markdown);

        $expected = [
            'laravel/telescope' => 'compatible',
            'barryvdh/laravel-debugbar' => 'compatible',
            'laravel/horizon' => 'compatible',
            'spatie/laravel-activitylog' => 'compatible',
            'spatie/laravel-backup' => 'compatible',
            'laravel/sanctum' => 'needs-setup',
            'spatie/laravel-permission' => 'needs-setup',
            'tymon/jwt-auth' => 'needs-setup',
            'laravel/passport' => 'needs-setup',
            'laravel/breeze' => 'needs-setup',
            'laravel/jetstream' => 'needs-setup',
            'filament/filament' => 'needs-setup',
            'laravel/nova' => 'compatible',
            'livewire/livewire' => 'needs-setup',
            'inertiajs/inertia-laravel' => 'compatible',
        ];

        $this->assertCount(15, $parsed);
        foreach ($expected as $package => $status) {
            $this->assertArrayHasKey($package, $parsed);
            $this->assertSame($status, $parsed[$package]['status']);
        }
    }
}
