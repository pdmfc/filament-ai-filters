<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Pdmfc\FilamentAiFilters\Agents\FilterAgent;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\OrdersTable;
use Pdmfc\FilamentAiFilters\Tests\TestCase;

use function Pest\Livewire\livewire;

pest()->extend(TestCase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Feature');

/**
 * Has the model answer with this, whatever it is asked.
 *
 * @param  array<string, mixed>  $answer
 */
function fakeAnswer(array $answer): void
{
    FilterAgent::fake([json_encode($answer)]);
}

/**
 * Submits a description in the table of orders, with the model answering with these conditions.
 *
 * @param  array<mixed>  $conditions
 * @param  array<string, mixed>  $rest
 */
function askFor(array $conditions, array $rest = [], string $description = 'orders'): Testable
{
    fakeAnswer(['conditions' => $conditions, ...$rest]);

    return livewire(OrdersTable::class)->callAction(TestAction::make('aiFilter')->table(), ['description' => $description]);
}

/**
 * @return array{field: string, operator: string, value: mixed}
 */
function condition(string $field, string $operator, mixed $value = null): array
{
    return ['field' => $field, 'operator' => $operator, 'value' => $value];
}
