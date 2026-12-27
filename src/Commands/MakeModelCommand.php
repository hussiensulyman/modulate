<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeModelCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-model
        {module : Existing module name}
        {name : Model class name}
        {--m|migration : Also generate a module-scoped migration}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate an Eloquent model inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $className = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($className, 'Model name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $target = $modulePath.'/Models/'.$className.'.php';
        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/model.stub', $target, $this->baseReplacements($module, $className));

        $this->components->info(sprintf('Model [%s] generated in module [%s].', $className, $module));

        if ((bool) $this->option('migration')) {
            $table = Str::snake(Str::pluralStudly($className));
            $this->call('modulate:make-migration', [
                'module' => $module,
                'name' => 'create_'.$table.'_table',
            ]);
        }

        return self::SUCCESS;
    }
}
