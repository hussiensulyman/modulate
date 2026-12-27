<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeActionCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-action
        {module : Existing module name}
        {name : Action class name}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate a single-responsibility action class inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $className = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($className, 'Action name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $target = $modulePath.'/Actions/'.$className.'.php';
        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/action.stub', $target, $this->baseReplacements($module, $className));

        $this->components->info(sprintf('Action [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
