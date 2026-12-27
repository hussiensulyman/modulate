<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeServiceCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-service
        {module : Existing module name}
        {name : Service base name}
        {--f|force : Overwrite existing files}';

    protected $description = 'Generate a service class and its contract interface in an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $name = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($name, 'Service name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $serviceClass = str_ends_with($name, 'Service') ? $name : $name.'Service';
        $contractClass = $serviceClass.'Interface';
        $serviceTarget = $modulePath.'/Services/'.$serviceClass.'.php';
        $contractTarget = $modulePath.'/'.$this->contractsFolder().'/'.$contractClass.'.php';

        if (! $this->ensureWritableTarget($serviceTarget, $force) || ! $this->ensureWritableTarget($contractTarget, $force)) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/service.stub', $serviceTarget, $this->baseReplacements($module, $serviceClass));
        $this->writeFromStub('make/contract.stub', $contractTarget, $this->baseReplacements($module, $contractClass));

        $this->components->info(sprintf('Service [%s] generated in module [%s].', $serviceClass, $module));
        $this->components->warn(sprintf('Remember to bind %s::class => %s::class in %sServiceProvider::register().', $contractClass, $serviceClass, $module));

        return self::SUCCESS;
    }
}
