<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Modulate\Support\ModuleContext;
use Tests\TestCase;

class ModuleContextTest extends TestCase
{
    private Filesystem $files;

    private string $externalRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->externalRoot = base_path('app-modules');
        $this->files->deleteDirectory($this->externalRoot);
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory($this->externalRoot);

        parent::tearDown();
    }

    public function test_normalizes_dot_dot_paths_and_windows_separators(): void
    {
        $normalizedPosix = ModuleContext::normalizePath('/var/www/app/../app-modules/');
        $this->assertSame('/var/www/app-modules', $normalizedPosix);

        $normalizedWindows = ModuleContext::normalizePath('C:\\Projects\\app\\..\\app-modules\\Payment\\');
        $this->assertSame('C:/Projects/app-modules/Payment', $normalizedWindows);
    }

    public function test_resolves_module_from_path_outside_app_directory(): void
    {
        $this->files->ensureDirectoryExists($this->externalRoot.'/Payment/Services');

        config()->set('modulate.path', '../app-modules');
        config()->set('modulate.namespace', 'AppModules');

        $context = ModuleContext::fromConfig();

        $this->assertTrue($context->isCustomPath());
        $this->assertTrue($context->exists());
        $this->assertSame(ModuleContext::normalizePath($this->externalRoot), $context->root());
        $this->assertSame('Payment', $context->moduleFromPath($this->externalRoot.'/Payment/Services/ChargeService.php'));
        $this->assertSame('Payment', $context->moduleFromPath(app_path('../app-modules/Payment/Services/ChargeService.php')));
        $this->assertNull($context->moduleFromPath(app_path('Services/LegacyService.php')));
    }

    public function test_resolves_symlinks_when_supported(): void
    {
        $this->files->ensureDirectoryExists($this->externalRoot.'/Billing');
        $symlinkPath = base_path('modules-link-'.uniqid());

        if (! @symlink($this->externalRoot, $symlinkPath)) {
            $this->markTestSkipped('Symlinks are not supported in this environment.');
        }

        try {
            config()->set('modulate.path', $symlinkPath);
            $context = ModuleContext::fromConfig();

            $this->assertSame(ModuleContext::normalizePath($this->externalRoot), $context->root());
            $this->assertSame('Billing', $context->moduleFromPath($symlinkPath.'/Billing/BillingServiceProvider.php'));
        } finally {
            @unlink($symlinkPath);
        }
    }

    public function test_parses_module_references_for_default_and_custom_namespaces(): void
    {
        config()->set('modulate.namespace', 'DomainModules');
        config()->set('modulate.contracts_folder', 'Ports');

        $context = ModuleContext::fromConfig();

        $contractRef = $context->moduleReference('\\DomainModules\\Auth\\Ports\\UserReaderInterface', 'Billing');
        $this->assertNotNull($contractRef);
        $this->assertTrue($contractRef->isContract());
        $this->assertFalse($contractRef->isSameModule);
        $this->assertSame('Auth', $contractRef->module);
        $this->assertSame('UserReaderInterface', $contractRef->shortName());

        $modelRef = $context->moduleReference('DomainModules\\Billing\\Models\\Invoice', 'Billing');
        $this->assertNotNull($modelRef);
        $this->assertTrue($modelRef->isModel());
        $this->assertTrue($modelRef->isSameModule);

        $eventRef = $context->moduleReference('DomainModules\\Payment\\Events\\PaymentCaptured', 'Subscription');
        $this->assertNotNull($eventRef);
        $this->assertTrue($eventRef->isEvent());
        $this->assertFalse($eventRef->isSameModule);

        $this->assertNull($context->moduleReference('App\\Modules\\Course\\Models\\Course', 'Billing'));
    }
}
