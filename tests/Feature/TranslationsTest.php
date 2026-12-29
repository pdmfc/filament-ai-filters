<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Pdmfc\FilamentAiFilters\AiFiltersServiceProvider;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\OrdersTable;

use function Pest\Livewire\livewire;

function translations(string $locale): array
{
    return Arr::dot(require __DIR__."/../../resources/lang/{$locale}/action.php");
}

it('has every text in every language', function (string $locale): void {
    expect(array_keys(translations($locale)))->toBe(array_keys(translations('en')))
        ->and(translations($locale))->each->not->toBeEmpty()
        ->and(translations($locale)['ignored'])->toContain(':conditions');
})->with(fn (): array => array_map(basename(...), glob(__DIR__.'/../../resources/lang/*')));

it('shows the action in the language of the application', function (): void {
    app()->setLocale('pt_BR');

    livewire(OrdersTable::class)->assertSee('Filtro com IA');
});

it('offers the configuration and the translations for publishing', function (string $tag, string $destination): void {
    // Publishing for real would write to the application that the parallel processes share.
    $paths = ServiceProvider::pathsToPublish(AiFiltersServiceProvider::class, $tag);

    expect(array_values($paths))->toBe([base_path($destination)])
        ->and(file_exists((string) array_key_first($paths)))->toBeTrue();
})->with([
    ['filament-ai-filters-config', 'config/filament-ai-filters.php'],
    ['filament-ai-filters-translations', 'lang/vendor/filament-ai-filters'],
]);
