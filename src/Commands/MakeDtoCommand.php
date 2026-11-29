<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeDtoCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-dto
        {module : Existing module name}
        {name : DTO class name}';

    protected $description = 'Generate a readonly DTO class inside an existing module.';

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
            'make/dto.stub',
            $modulePath.'/DTOs/'.$className.'.php',
            $this->baseReplacements($module, $className)
        );

        $this->components->info(sprintf('DTO [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
