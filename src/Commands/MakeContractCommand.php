<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeContractCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-contract
        {module : Existing module name}
        {name : Contract base name}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate a contract interface in an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $name = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($name, 'Contract name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $contractClass = str_ends_with($name, 'Interface') ? $name : $name.'Interface';
        $target = $modulePath.'/'.$this->contractsFolder().'/'.$contractClass.'.php';
        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/contract.stub', $target, $this->baseReplacements($module, $contractClass));

        $this->components->info(sprintf('Contract [%s] generated in module [%s].', $contractClass, $module));

        return self::SUCCESS;
    }
}
