<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeRequestCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-request
        {module : Existing module name}
        {name : Request class name}';

    protected $description = 'Generate a FormRequest class inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $rawName = $this->moduleName((string) $this->argument('name'));

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $className = str_ends_with($rawName, 'Request') ? $rawName : $rawName.'Request';

        $this->writeFromStub(
            'make/request.stub',
            $modulePath.'/Requests/'.$className.'.php',
            $this->baseReplacements($module, $className)
        );

        $this->components->info(sprintf('Request [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
