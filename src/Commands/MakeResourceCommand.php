<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeResourceCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-resource
        {module : Existing module name}
        {name : Resource class name}';

    protected $description = 'Generate a JsonResource class inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $rawName = $this->moduleName((string) $this->argument('name'));

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $className = str_ends_with($rawName, 'Resource') ? $rawName : $rawName.'Resource';

        $this->writeFromStub(
            'make/resource.stub',
            $modulePath.'/Resources/'.$className.'.php',
            $this->baseReplacements($module, $className)
        );

        $this->components->info(sprintf('Resource [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
