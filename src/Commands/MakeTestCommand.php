<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeTestCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-test
        {module : Existing module name}
        {name : Test class name}
        {--unit : Generate a unit test}
        {--feature : Generate a feature test (default)}
        {--e2e : Generate an HTTP E2E test}
        {--dusk : Generate a Dusk browser test}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate a Pest or PHPUnit test inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $rawName = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($rawName, 'Test name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $className = str_ends_with($rawName, 'Test') ? $rawName : $rawName.'Test';
        $isPest = strtolower((string) config('modulate.testing', 'pest')) === 'pest';
        $suffix = $isPest ? '-pest' : '';

        if ((bool) $this->option('dusk')) {
            $subDir = 'E2E';
            $stub = 'make/test-dusk.stub';
        } elseif ((bool) $this->option('e2e')) {
            $subDir = 'E2E';
            $stub = 'make/test-e2e'.$suffix.'.stub';
        } elseif ((bool) $this->option('unit')) {
            $subDir = 'Unit';
            $stub = 'make/test-unit'.$suffix.'.stub';
        } else {
            $subDir = 'Feature';
            $stub = 'make/test-feature'.$suffix.'.stub';
        }

        $target = $modulePath.'/Tests/'.$subDir.'/'.$className.'.php';
        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub($stub, $target, $this->baseReplacements($module, $className));

        $this->components->info(sprintf('Test [%s] generated in module [%s] (%s).', $className, $module, $subDir));

        return self::SUCCESS;
    }
}
