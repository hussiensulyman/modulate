<?php

declare(strict_types=1);

namespace Modulate\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modulate\Support\ModuleAnalyzer;
use Modulate\Support\ModuleContext;
use Symfony\Component\Finder\Finder;

class ExtractCommand extends Command
{
    protected $signature = 'modulate:extract
        {name : Module name to analyze for extraction}';

    protected $description = 'Generate a tailored microservices extraction checklist for a module.';

    public function handle(): int
    {
        $rawName = $this->argument('name');
        $module = Str::studly(is_string($rawName) ? $rawName : '');
        $context = ModuleContext::fromConfig();
        $analyzer = new ModuleAnalyzer($context);
        $modulePath = $analyzer->modulePath($module);

        if (! is_dir($modulePath)) {
            $this->components->error(sprintf('Module [%s] was not found.', $module));

            return self::FAILURE;
        }

        $contracts = $analyzer->exposedContractsWithMethods($module);
        $contractDeps = $analyzer->contractDependencies($module);
        $inboundConsumers = $analyzer->inboundContractConsumers($module);
        $eventDeps = $analyzer->eventDependencies($module);
        $ownedEvents = $analyzer->ownedDispatchedEvents($module);
        $inboundSubscribers = $analyzer->inboundEventListeners($module);
        $migrations = $analyzer->migrationFiles($module);
        $fkCandidates = $analyzer->foreignKeyCandidates($module);

        $this->line(sprintf('Microservices Extraction Checklist - %s Module', $module));
        $this->line(str_repeat('=', 60));
        $this->newLine();

        $this->line('Contracts this module exposes (need HTTP/gRPC endpoints):');
        if ($contracts === []) {
            $this->line('  [ ] None detected');
        } else {
            foreach ($contracts as $interface => $methods) {
                if ($methods === []) {
                    $this->line(sprintf('  [ ] %s (add explicit method signatures)', $interface));

                    continue;
                }

                foreach ($methods as $signature) {
                    $this->line(sprintf('  [ ] %s::%s', $interface, $signature));
                    $this->line(sprintf('      -> %s', $analyzer->contractEndpointSuggestion($module, $signature)));
                }
            }
        }

        $this->newLine();
        $this->line('Inbound contract consumers (other modules needing HTTP clients):');
        if ($inboundConsumers === []) {
            $this->line('  [ ] None detected');
        } else {
            foreach ($inboundConsumers as $consumer => $interfaces) {
                foreach ($interfaces as $interface) {
                    $this->line(sprintf('  [ ] %s consumes %s', $consumer, $interface));
                    $this->line(sprintf('      -> Rebind %s in %s to HTTP client', $interface, $consumer));
                }
            }
        }

        $this->newLine();
        $this->line('Contracts this module depends on (need HTTP clients):');
        if ($contractDeps === []) {
            $this->line('  [ ] None detected');
        } else {
            foreach ($contractDeps as $target => $interfaces) {
                foreach ($interfaces as $interface) {
                    $this->line(sprintf('  [ ] %s (from %s)', $interface, $target));
                    $this->line(sprintf('      -> Replace binding with %sHttpClient', str_replace('Interface', '', $interface)));
                }
            }
        }

        $this->newLine();
        $this->line('Events this module fires (need message broker publishing):');
        if ($ownedEvents === [] && $eventDeps['fires'] === []) {
            $this->line('  [ ] None detected');
        } else {
            foreach ($ownedEvents as $owned) {
                $this->line(sprintf('  [ ] %s (owned) -> topic: %s.%s', $owned['event'], strtolower($module), strtolower($owned['event'])));
            }
            foreach ($eventDeps['fires'] as $edge) {
                $this->line(sprintf('  [ ] %s -> topic: %s.%s', $edge['event'], strtolower($edge['target']), strtolower($edge['event'])));
            }
        }

        $this->newLine();
        $this->line('Events this module listens to (need broker consumers):');
        if ($eventDeps['listens'] === []) {
            $this->line('  [ ] None detected');
        } else {
            foreach ($eventDeps['listens'] as $edge) {
                $this->line(sprintf('  [ ] %s (from %s)', $edge['event'], $edge['target']));
            }
        }

        $this->newLine();
        $this->line('Inbound event subscribers (other modules needing broker consumers):');
        if ($inboundSubscribers === []) {
            $this->line('  [ ] None detected');
        } else {
            foreach ($inboundSubscribers as $subscriber => $events) {
                foreach ($events as $event) {
                    $this->line(sprintf('  [ ] %s listens to %s', $subscriber, $event));
                }
            }
        }

        $this->newLine();
        $this->line('Migrations to move:');
        if ($migrations === []) {
            $this->line('  [ ] No module migrations detected');
        } else {
            $basePrefix = rtrim(ModuleContext::normalizePath(base_path()), '/').'/';
            $relMigrations = ModuleContext::normalizePath($modulePath.'/Migrations');
            if (str_starts_with($relMigrations, $basePrefix)) {
                $relMigrations = substr($relMigrations, strlen($basePrefix));
            }
            $this->line(sprintf('  [ ] %s/ -> <service>/database/migrations/', $relMigrations));
            foreach ($migrations as $migration) {
                $normMig = ModuleContext::normalizePath($migration);
                $display = str_starts_with($normMig, $basePrefix) ? substr($normMig, strlen($basePrefix)) : $normMig;
                $this->line(sprintf('      - %s', $display));
            }
        }

        $this->newLine();
        $this->line('Foreign keys to remove:');
        if ($fkCandidates === []) {
            $this->line('  [ ] No foreign keys detected in module migrations');
        } else {
            foreach ($fkCandidates as $candidate) {
                $this->line(sprintf('  [ ] %s (enforce at app level instead)', $candidate));
            }
        }

        $this->newLine();
        $this->line('Rollback steps:');
        $this->line('  [ ] Restore module folder in monolith');
        $this->line('  [ ] Rebind contracts back to local service implementations');
        $this->line('  [ ] Re-run module migrations on monolith database');
        $this->line('  [ ] Restore in-process event listeners');
        $this->line('  [ ] Shut down standalone service deployment');

        $this->newLine();
        $this->line('Tests to verify:');
        $testsRoot = $modulePath.'/Tests';
        foreach (['Unit', 'Feature', 'E2E'] as $suite) {
            $suitePath = $testsRoot.'/'.$suite;
            if (! is_dir($suitePath)) {
                continue;
            }

            $count = iterator_count((new Finder)->files()->name('*.php')->in($suitePath));
            $this->line(sprintf('  [ ] Tests/%s/ (%d tests)', $suite, $count));
        }

        $this->line(str_repeat('=', 60));

        return self::SUCCESS;
    }
}
