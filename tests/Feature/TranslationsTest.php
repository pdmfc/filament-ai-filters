<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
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

it('publishes the configuration and the translations', function (): void {
    $this->artisan('vendor:publish', ['--tag' => ['filament-ai-filters-config', 'filament-ai-filters-translations']])->assertSuccessful();

    $files = [config_path('filament-ai-filters.php'), lang_path('vendor/filament-ai-filters')];

    try {
        expect($files[0])->toBeFile()->and($files[1])->toBeDirectory();
    } finally {
        File::delete($files[0]);
        File::deleteDirectory($files[1]);
    }
});
