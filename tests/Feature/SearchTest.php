<?php

declare(strict_types=1);

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Pdmfc\FilamentAiFilters\Actions\AiFilterAction;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Order;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\OrdersTable;

use function Pest\Livewire\livewire;

function useSearchableColumns(?Closure $configureAction = null): void
{
    OrdersTable::$configureUsing = fn (Table $table): Table => $table
        ->columns([
            TextColumn::make('reference')->label('Order <i>number</i>')->searchable()->sortable(),
            TextColumn::make('notes')->searchable(),
            TextColumn::make('total'),
            TextColumn::make('items')->searchable()->hidden(),
        ])
        ->headerActions([$configureAction === null ? AiFilterAction::make() : $configureAction(AiFilterAction::make())]);
}

it('searches for what no filter covers', function (): void {
    useSearchableColumns();
    $expected = Order::fake(['notes' => 'Gift for Amira', 'channel' => 'phone']);
    $unexpected = [Order::fake(['notes' => 'Gift for Bruno', 'channel' => 'phone']), Order::fake(['notes' => 'Gift for Amira', 'channel' => 'web'])];

    askFor([condition('channel', 'is', 'phone')], ['search' => 'amira'], 'orders by phone for Amira')
        ->assertNotified(__('filament-ai-filters::action.applied.title'))
        ->assertSet('tableSearch', 'amira')
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords($unexpected);
});

it('tells the model which columns are searched', function (): void {
    useSearchableColumns();

    askFor([]);

    expect(instructions())->toContain('looks for words in these columns: ["Order number","Notes"]', '"search": "..."', 'Use "search" for');
});

it('remembers the search', function (): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->searchable()->persistSearchInSession();
    fakeAnswer(['search' => 'Amira']);

    $livewire = livewire(OrdersTable::class)->callAction(aiFilter(), ['description' => 'Amira']);

    expect(session($livewire->instance()->getTableSearchSessionKey()))->toBe('Amira');
});

it('replaces the current search, or keeps it when adding', function (bool $add, ?string $search, string $expected): void {
    useSearchableColumns();
    fakeAnswer(['conditions' => [condition('channel', 'is', 'phone')], 'search' => $search]);

    livewire(OrdersTable::class)
        ->searchTable('Bruno')
        ->callAction([aiFilter()->arguments($add ? ['add' => true] : [])], ['description' => 'by phone for Amira'])
        ->assertSet('tableSearch', $expected);
})->with([
    'filter, with a search' => [false, 'Amira', 'Amira'],
    'filter, without a search' => [false, null, ''],
    'add, with a search' => [true, 'Amira', 'Amira'],
    'add, without a search' => [true, null, 'Bruno'],
]);

it('only searches for words that the person typed', function (mixed $search, ?string $expected): void {
    useSearchableColumns();

    $livewire = askFor([], ['search' => $search], "orders  from \n Amira in Cairo, number 0");

    $livewire->assertSet('tableSearch', $expected ?? '')
        ->assertNotified(__('filament-ai-filters::action.'.($expected === null ? 'nothing' : 'applied').'.title'));
})->with([
    'as typed' => ['Amira', 'Amira'],
    'in another case' => ['AMIRA', 'AMIRA'],
    'some of the words' => ['Amira  Cairo', 'Amira Cairo'],
    'zero' => ['0', '0'],
    'translated' => ['Amira Le Caire', null],
    'invented' => ['password', null],
    'a list' => [['Amira'], null],
    'a number' => [7, null],
    'blank' => ['   ', null],
    'nothing' => ['', null],
]);

it('leaves the search alone when it is turned off', function (Closure $turnOff): void {
    $turnOff();
    fakeAnswer(['conditions' => [condition('channel', 'is', 'phone')], 'search' => 'Amira']);

    livewire(OrdersTable::class)
        ->searchTable('Bruno')
        ->callAction(aiFilter(), ['description' => 'by phone for Amira'])
        ->assertSet('tableSearch', 'Bruno')
        ->assertSet('tableFilters.channel.value', 'phone');

    expect(instructions())->not->toContain('search');
})->with([
    'in the configuration' => fn () => function (): void {
        Config::set('filament-ai-filters.search', false);
        useSearchableColumns();
    },
    'in the action' => fn () => fn () => useSearchableColumns(fn (AiFilterAction $action) => $action->search(false)),
    'in the action, by a closure' => fn () => fn () => useSearchableColumns(fn (AiFilterAction $action) => $action->search(fn (): bool => false)),
]);

it('lets the action override the configuration', function (): void {
    Config::set('filament-ai-filters.search', false);
    useSearchableColumns(fn (AiFilterAction $action) => $action->search());

    askFor([], ['search' => 'Amira'], 'for Amira')->assertSet('tableSearch', 'Amira');
});

it('does not search a table without a search', function (): void {
    askFor([], ['search' => 'Amira'], 'for Amira')
        ->assertNotified(__('filament-ai-filters::action.nothing.title'))
        ->assertSet('tableSearch', '');

    expect(instructions())->not->toContain('search');
});

it('uses the search of the application', function (): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->searchable()->searchUsing(fn (Builder $query, string $search): Builder => $query->where('notes', $search));
    $expected = Order::fake(['notes' => 'Amira']);
    $unexpected = Order::fake(['notes' => 'For Amira']);

    askFor([], ['search' => 'Amira'], 'for Amira')
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected]);
});
