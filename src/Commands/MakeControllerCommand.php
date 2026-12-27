<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeControllerCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-controller
        {module : Existing module name}
        {name : Controller class name}
        {--api : Generate an API controller}
        {--web : Generate a Web controller}
        {--f|force : Overwrite existing file}';

    protected $description = 'Generate a controller inside an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $rawName = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($rawName, 'Controller name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $className = str_ends_with($rawName, 'Controller') ? $rawName : $rawName.'Controller';
        $isApi = (bool) $this->option('api');
        $structure = strtolower((string) config('modulate.controllers_structure', 'split'));

        if ($structure === 'flat') {
            $target = $modulePath.'/Controllers/'.$className.'.php';
            $stub = 'make/controller-flat.stub';
            $replacements = array_merge($this->baseReplacements($module, $className), [
                'ControllerNamespace' => 'Controllers',
            ]);
        } elseif ($structure === 'http') {
            $target = $modulePath.'/Http/Controllers/'.$className.'.php';
            $stub = 'make/controller-flat.stub';
            $replacements = array_merge($this->baseReplacements($module, $className), [
                'ControllerNamespace' => 'Http\\Controllers',
            ]);
        } else {
            $subDir = $isApi ? 'Api' : 'Web';
            $target = $modulePath.'/Controllers/'.$subDir.'/'.$className.'.php';
            $stub = $isApi ? 'make/controller-api.stub' : 'make/controller-web.stub';
            $replacements = $this->baseReplacements($module, $className);
        }

        if (! $this->ensureWritableTarget($target, (bool) $this->option('force'))) {
            return self::FAILURE;
        }

        $this->writeFromStub($stub, $target, $replacements);
        $this->components->info(sprintf('Controller [%s] generated in module [%s].', $className, $module));

        return self::SUCCESS;
    }
}
