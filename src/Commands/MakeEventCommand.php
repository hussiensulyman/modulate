<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Modulate\Commands\Concerns\InteractsWithModuleStubs;

class MakeEventCommand extends Command
{
    use InteractsWithModuleStubs;

    protected $signature = 'modulate:make-event
        {module : Existing module name}
        {name : Event class name}
        {--f|force : Overwrite existing files}';

    protected $description = 'Generate an event and matching listener in an existing module.';

    public function handle(): int
    {
        $module = $this->moduleName((string) $this->argument('module'));
        $eventClass = $this->moduleName((string) $this->argument('name'));
        if (($error = $this->validateIdentifier($eventClass, 'Event name')) !== null) {
            $this->components->error($error);

            return self::FAILURE;
        }

        $modulePath = $this->moduleBasePath($module);
        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] does not exist.', $module));

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $listenerClass = 'Handle'.$eventClass;
        $eventTarget = $modulePath.'/Events/'.$eventClass.'.php';
        $listenerTarget = $modulePath.'/Listeners/'.$listenerClass.'.php';
        if (! $this->ensureWritableTarget($eventTarget, $force) || ! $this->ensureWritableTarget($listenerTarget, $force)) {
            return self::FAILURE;
        }

        $this->writeFromStub('make/event.stub', $eventTarget, $this->baseReplacements($module, $eventClass));
        $this->writeFromStub('make/listener.stub', $listenerTarget, $this->baseReplacements($module, $listenerClass));

        $this->components->info(sprintf('Event [%s] and listener [%s] generated.', $eventClass, $listenerClass));

        return self::SUCCESS;
    }
}
