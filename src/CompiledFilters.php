<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

/**
 * What is left of the model's answer after checking it against the table.
 */
final readonly class CompiledFilters
{
    /**
     * Create a new set of compiled filters.
     *
     * @param  array<string, array<string, mixed>>  $states  the new values of each filter, by filter name and path
     * @param  string|null  $search  what to look for in the search of the table
     * @param  array{column: string, direction: string}|null  $sort
     * @param  array<int, string>  $ignored  what was asked for and could not be applied
     */
    public function __construct(
        public array $states = [],
        public ?array $sort = null,
        public ?string $search = null,
        public array $ignored = [],
    ) {}

    /**
     * Determine if there is nothing to apply.
     */
    public function isEmpty(): bool
    {
        return $this->states === [] && $this->sort === null && $this->search === null;
    }
}
