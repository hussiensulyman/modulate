<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakePolicyCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-policy
        {module : Existing module name}
        {name : Policy class name}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate an authorization policy class inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $rawName = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($rawName, 'Policy name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $className = str_ends_with($rawName, 'Policy') ? $rawName : $rawName.'Policy';
        $target = $modulePath.'/Policies/'.$className.'.php';
        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/policy.stub', $target, $this->baseReplacements($module, $className));

        $this->components->info(sprintf('Policy [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
