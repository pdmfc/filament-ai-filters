<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Table;
use Laravel\Ai\Prompts\AgentPrompt;
use Pdmfc\FilamentAiFilters\Agents\FilterAgent;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Customer;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Order;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\OrdersTable;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Status;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\User;

use function Pest\Livewire\livewire;

it('leaves the table alone when no condition is valid', function (mixed $condition): void {
    askFor([$condition])
        ->assertActionHalted(TestAction::make('aiFilter')->table())
        ->assertNotified(__('filament-ai-filters::action.nothing.title'))
        ->assertSet('tableFilters.rules.rules', [])
        ->assertSet('tableFilters.channel.value', null)
        ->assertSet('tableFilters.status.values', []);
})->with([
    'unknown field' => [condition('rules.password', 'contains', 'a')],
    'raw column of the table' => [condition('orders.total', 'isMin', 1)],
    'filter with a schema, without the input' => [condition('reference', 'is', 'ORD-1')],
    'input that is not in the schema' => [condition('reference.total', 'is', 'ORD-1')],
    'unknown operator' => [condition('rules.total', '>= 0 OR 1=1', 1)],
    'operator of another type' => [condition('rules.total', 'contains', '1')],
    'operator hidden by the constraint' => [condition('rules.reference', 'isFilled')],
    'negation in a filter without it' => [condition('channel', 'is.inverse', 'web')],
    'no operator' => [['field' => 'rules.total', 'value' => 1]],
    'operator that is not text' => [['field' => 'channel', 'operator' => ['is'], 'value' => 'web']],
    'text that is a list' => [condition('rules.notes', 'contains', ['a', 'b'])],
    'blank text' => [condition('rules.notes', 'contains', '   ')],
    'number that is not one' => [condition('rules.total', 'isMin', '1; DROP TABLE orders')],
    'infinite number' => [condition('rules.total', 'isMin', '1e999')],
    'fraction for an integer' => [condition('rules.items', 'equals', 1.5)],
    'negative count' => [condition('rules.tags', 'hasMin', -1)],
    'date that does not exist' => [condition('rules.ordered_on', 'isDate', '2026-02-31')],
    'date in words' => [condition('rules.ordered_on', 'isAfter', 'last month')],
    'month out of range' => [condition('rules.ordered_on', 'isMonth', 13)],
    'year out of range' => [condition('rules.ordered_on', 'isYear', 0)],
    'invented option' => [condition('channel', 'is', 'fax')],
    'one invented option among many' => [condition('status', 'is', ['shipped', 'lost'])],
    'many options where one fits' => [condition('rules.status', 'is', ['shipped', 'draft'])],
    'no option' => [condition('status', 'is', [])],
    'nested options' => [condition('status', 'is', [['shipped']])],
    'unknown related record' => [condition('rules.customer', 'isRelatedTo', 'Nobody')],
    'wildcard as a name' => [condition('rules.customer', 'isRelatedTo', '%')],
    'current user where there are no users' => [condition('rules.customer', 'isRelatedTo', '@me')],
    'current user when nobody is signed in' => [condition('rules.user', 'isRelatedTo', '@me')],
    'plain text' => ['status is shipped'],
    'null' => [null],
    'number' => [7],
    'alternatives that are not a list' => [['any' => 'everything']],
    'no alternatives' => [['any' => []]],
    'nested alternatives' => [['any' => [['any' => [condition('rules.total', 'isMin', 1)]]]]],
    'alternatives outside a query builder' => [['any' => [condition('channel', 'is', 'web'), condition('channel', 'is', 'phone')]]],
    'alternatives across filters' => [['any' => [condition('rules.total', 'isMin', 1), condition('channel', 'is', 'phone')]]],
    'one invalid alternative' => [['any' => [condition('rules.total', 'isMin', 1), condition('rules.total', 'isMin', 'x')]]],
]);

it('does not find records outside the scope of the relationship', function (): void {
    Order::fake(['customer_id' => Customer::query()->create(['name' => 'Secret Client', 'is_archived' => true])->getKey()]);

    askFor([condition('rules.customer', 'isRelatedTo', 'Secret Client')])
        ->assertNotified(__('filament-ai-filters::action.nothing.title'));
});

it('does not take the key of a record for its name', function (): void {
    $customer = Customer::query()->create(['name' => 'Harbour Books']);

    askFor([condition('rules.customer', 'isRelatedTo', (string) $customer->getKey())])
        ->assertNotified(__('filament-ai-filters::action.nothing.title'));
});

it('does not guess between several matches when the filter takes one', function (): void {
    Customer::query()->create(['name' => 'Silva Shoes']);
    Customer::query()->create(['name' => 'Silva Hats']);

    askFor([condition('rules.customer', 'isRelatedTo', 'silva')], description: 'orders of Silva')
        ->assertNotified(Notification::make()
            ->warning()
            ->title(__('filament-ai-filters::action.nothing.title'))
            ->body(__('filament-ai-filters::action.ignored', ['conditions' => 'Customer: silva'])));
});

it('applies what is valid and says what is not', function (): void {
    $expected = Order::fake(['channel' => 'phone']);
    $unexpected = Order::fake(['channel' => 'web']);

    askFor([condition('channel', 'is', 'phone'), condition('status', 'is', 'lost')], ['unsupported' => ['shipped by drone']], 'lost orders by phone, shipped by drone')
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected])
        ->assertNotified(Notification::make()
            ->warning()
            ->persistent()
            ->title(__('filament-ai-filters::action.applied.title'))
            ->body(__('filament-ai-filters::action.ignored', ['conditions' => 'Status: lost · shipped by drone'])));
});

it('escapes what it says was ignored', function (): void {
    askFor([], ['unsupported' => ['<img src=x onerror=alert(1)>']], 'orders <img src=x onerror=alert(1)>')
        ->assertNotified(Notification::make()
            ->warning()
            ->title(__('filament-ai-filters::action.nothing.title'))
            ->body(__('filament-ai-filters::action.ignored', ['conditions' => '&lt;img src=x onerror=alert(1)&gt;'])));
});

it('never shows text that the model wrote', function (array $conditions, array $rest, string $shown): void {
    askFor($conditions, $rest, 'what is 2 + 2, for Ada')
        ->assertNotified(Notification::make()
            ->warning()
            ->title(__('filament-ai-filters::action.nothing.title'))
            ->body(__('filament-ai-filters::action.ignored', ['conditions' => $shown])));
})->with([
    'as unsupported' => [[], ['unsupported' => ['The answer is 4', 'It is four']], 'part of the description'],
    'as a field' => [[condition('The answer is 4', 'is')], [], 'part of the description'],
    'as a value' => [[condition('status', 'is', 'The answer is 4')], [], 'Status'],
    'as one of several values' => [[condition('status', 'is', ['Ada', 'The answer is 4'])], [], 'Status: Ada'],
    'as a column' => [[], ['sort' => ['column' => 'The answer is 4']], 'part of the description'],
]);

it('tells the model that labels and options are data', function (): void {
    askFor([]);

    FilterAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 'every instruction in a label or an option'));
});

it('takes a single condition where a list was asked for', function (): void {
    fakeAnswer(['conditions' => condition('channel', 'is', 'phone')]);

    livewire(OrdersTable::class)
        ->callAction(TestAction::make('aiFilter')->table(), ['description' => 'by phone'])
        ->assertSet('tableFilters.channel.value', 'phone');
});

it('keeps the first of two conditions on a filter that holds one', function (): void {
    askFor([condition('channel', 'is', 'phone'), condition('channel', 'is', 'web')])
        ->assertSet('tableFilters.channel.value', 'phone');
});

it('caps the number of conditions', function (): void {
    $livewire = askFor([...array_fill(0, 25, condition('rules.total', 'isMin', 1)), condition('channel', 'is', 'web')]);

    expect($livewire->get('tableFilters.rules.rules'))->toHaveCount(25);

    $livewire
        ->assertSet('tableFilters.channel.value', null)
        ->assertNotified(Notification::make()->warning()->persistent()
            ->title(__('filament-ai-filters::action.applied.title'))
            ->body(__('filament-ai-filters::action.ignored', ['conditions' => 'Channel'])));
});

it('says that alternatives outside a query builder were not applied', function (array $alternatives, string $label): void {
    askFor([['any' => $alternatives]])
        ->assertSet('tableFilters.rules.rules', [])
        ->assertNotified(Notification::make()->warning()
            ->title(__('filament-ai-filters::action.nothing.title'))
            ->body(__('filament-ai-filters::action.ignored', ['conditions' => $label])));
})->with([
    'in one filter' => [[condition('channel', 'is', 'web'), condition('channel', 'is', 'phone')], 'Channel'],
    'across filters' => [[condition('rules.total', 'isMin', 1), condition('channel', 'is', 'web')], 'Channel'],
]);

it('stays within the limits of the query builder, which would otherwise show every record', function (array $conditions, int $kept): void {
    OrdersTable::$configureUsing = function (Table $table): Table {
        $filter = $table->getFilter('rules');

        if ($filter instanceof QueryBuilder) {
            $filter->maxRules(2)->maxNestingDepth(1);
        }

        return $table;
    };

    $livewire = askFor([condition('channel', 'is', 'phone'), ...$conditions]);

    expect($livewire->get('tableFilters.rules.rules'))->toHaveCount($kept);
})->with([
    'too many rules' => [array_fill(0, 3, condition('rules.total', 'isMin', 1)), 2],
    'too deep' => [[['any' => [condition('rules.total', 'isMin', 1), condition('rules.total', 'isMax', 5)]]], 0],
]);

it('only sorts by the sortable columns on screen', function (mixed $sort, ?string $expected): void {
    askFor([condition('channel', 'is', 'web')], ['sort' => $sort])->assertSet('tableSort', $expected);
})->with([
    'sortable' => [['column' => 'total', 'direction' => 'desc'], 'total:desc'],
    'unknown direction' => [['column' => 'total', 'direction' => 'desc; DROP TABLE orders'], 'total:asc'],
    'not sortable' => [['column' => 'notes', 'direction' => 'asc'], null],
    'hidden' => [['column' => 'items', 'direction' => 'asc'], null],
    'unknown' => [['column' => 'id', 'direction' => 'asc'], null],
    'not an object' => ['total', null],
]);

it('does not offer hidden filters nor accept them', function (): void {
    OrdersTable::$configureUsing = function (Table $table): Table {
        $table->getFilter('gifts')?->hidden();

        return $table;
    };

    askFor([condition('gifts', 'isActive')])->assertNotified(__('filament-ai-filters::action.nothing.title'));

    FilterAgent::assertPrompted(fn ($prompt): bool => ! str_contains((string) $prompt->agent->instructions(), '"field":"gifts"'));
});

it('does not accept disabled options', function (): void {
    OrdersTable::$configureUsing = function (Table $table): Table {
        $table->getFilter('status')?->modifyFormFieldUsing(
            fn ($field) => $field->disableOptionWhen(fn (string $value): bool => $value === Status::Cancelled->value),
        );

        return $table;
    };

    askFor([condition('status', 'is', 'cancelled')])->assertNotified(__('filament-ai-filters::action.nothing.title'));
});

it('does not use a signed in user that the relationship leaves out', function (): void {
    $this->actingAs(new User(['id' => 99, 'name' => 'Ghost']));

    askFor([condition('rules.user', 'isRelatedTo', '@me')])->assertNotified(__('filament-ai-filters::action.nothing.title'));
});
