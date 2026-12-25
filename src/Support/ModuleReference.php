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

    public function shortName(): string
    {
        $segments = explode('\\', $this->relativeClass);

        return end($segments) ?: $this->relativeClass;
    }
}
