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
        {name : Enum name}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate a PHP backed enum inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $className = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($className, 'Enum name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $target = $modulePath.'/Enums/'.$className.'.php';
        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/enum.stub', $target, $this->baseReplacements($module, $className));

        $this->components->info(sprintf('Enum [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
