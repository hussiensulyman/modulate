<?php

declare(strict_types=1);

namespace Modulate\Support;

final readonly class ModuleReference
{
    /**
     * @param  'contract'|'event'|'model'|'service'|'other'  $kind
     */
    public function __construct(
        public string $module,
        public string $kind,
        public string $className,
        public string $relativeClass,
        public bool $isSameModule = false,
    ) {}

    public function isContract(): bool
    {
        return $this->kind === 'contract';
    }

    public function isEvent(): bool
    {
        return $this->kind === 'event';
    }

    public function isModel(): bool
    {
        return $this->kind === 'model';
    }

    public function isService(): bool
    {
        return $this->kind === 'service';
    }

    /**
     * Single predicate implementing Modulate's v2 cross-module coupling rule:
     * same-module references, Contracts, Events, and allowlisted sub-namespaces
     * inside infrastructure modules (default: Shared) are legal.
     *
     * @param  array<int, string>  $infrastructureModules
     * @param  array<int, string>  $allowedInfrastructureNamespaces
     */
    public function isLegalCrossModuleReference(
        array $infrastructureModules = ['Shared'],
        array $allowedInfrastructureNamespaces = ['DTOs', 'Enums', 'Exceptions', 'Traits', 'Http', 'Support', 'ValueObjects'],
    ): bool {
        if ($this->isSameModule || $this->isContract() || $this->isEvent()) {
            return true;
        }

        if ($this->isModel() || $this->isService()) {
            return false;
        }

        $isInfra = false;
        foreach ($infrastructureModules as $infra) {
            if (strcasecmp($infra, $this->module) === 0) {
                $isInfra = true;
                break;
            }
        }

        if (! $isInfra) {
            return false;
        }

        $firstSegment = explode('\\', $this->relativeClass, 2)[0];
        foreach ($allowedInfrastructureNamespaces as $allowed) {
            if (strcasecmp($allowed, $firstSegment) === 0) {
                return true;
            }
        }

        return false;
    }

    public function shortName(): string
    {
        $segments = explode('\\', $this->relativeClass);

        return end($segments) ?: $this->relativeClass;
    }
}
