<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

/**
 * What is left of the model's answer after checking it against the table.
 */
final readonly class CompiledFilters
{
    /**
     * @param  array<string, array<string, mixed>>  $states  the new state of each filter, by filter name
     * @param  array{column: string, direction: string}|null  $sort
     * @param  array<int, string>  $ignored  what was asked for and could not be applied
     */
    public function __construct(
        public array $states = [],
        public ?array $sort = null,
        public int $count = 0,
        public array $ignored = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->states === [] && $this->sort === null;
    }
}
