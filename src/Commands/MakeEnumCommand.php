<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeEnumCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-enum
        {module : Existing module name}
        {name : Enum name}';

    protected $description = 'Generate a PHP backed enum inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $className = $this->moduleName((string) $this->argument('name'));

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $this->writeFromStub(
            'make/enum.stub',
            $modulePath.'/Enums/'.$className.'.php',
            $this->baseReplacements($module, $className)
        );

        $this->components->info(sprintf('Enum [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
