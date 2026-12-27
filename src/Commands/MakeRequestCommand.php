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
        {name : Request class name}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate a FormRequest class inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $rawName = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($rawName, 'Request name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $className = str_ends_with($rawName, 'Request') ? $rawName : $rawName.'Request';
        $target = $modulePath.'/Requests/'.$className.'.php';
        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/request.stub', $target, $this->baseReplacements($module, $className));

        $this->components->info(sprintf('Request [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
