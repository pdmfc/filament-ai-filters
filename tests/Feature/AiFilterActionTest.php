<?php

declare(strict_types=1);

use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Prompts\AgentPrompt;
use Pdmfc\FilamentAiFilters\Actions\AiFilterAction;
use Pdmfc\FilamentAiFilters\Agents\FilterAgent;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Customer;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\ListOrders;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Order;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\OrdersTable;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Status;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\User;

use function Pest\Livewire\livewire;

function configureAction(Closure $configure): void
{
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->headerActions([$configure(AiFilterAction::make())]);
}

it('works in the header of a resource page', function (): void {
    $this->actingAs(User::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']));
    $expected = Order::fake(['status' => Status::Shipped]);
    $unexpected = Order::fake(['status' => Status::Draft]);
    fakeAnswer(['conditions' => [condition('status', 'is', 'shipped')]]);

    livewire(ListOrders::class)
        ->callAction('aiFilter', ['description' => 'shipped orders'])
        ->assertNotified(__('filament-ai-filters::action.applied.title'))
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected]);
});

it('works in the toolbar of a table', function (): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->headerActions([])->toolbarActions([AiFilterAction::make()]);
    $expected = Order::fake(['status' => Status::Shipped]);
    $unexpected = Order::fake(['status' => Status::Draft]);
    fakeAnswer(['conditions' => [condition('status', 'is', 'shipped')]]);

    livewire(OrdersTable::class)
        ->callAction(aiFilter(), ['description' => 'shipped orders'])
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords([$unexpected]);
});

it('fills in the filters form, deferred or not', function (bool $isDeferred): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->deferFilters($isDeferred);

    $livewire = askFor([condition('channel', 'is', 'phone')])->assertSet('tableFilters.channel.value', 'phone');

    expect($livewire->instance()->getTableFilterFormState('channel'))->toBe(['value' => 'phone']);
})->with([true, false]);

it('replaces the filters it can read and leaves the others', function (): void {
    configureAction(fn (AiFilterAction $action) => $action->except(['reference']));
    fakeAnswer(['conditions' => [condition('channel', 'is', 'phone')]]);

    livewire(OrdersTable::class)
        ->filterTable('status', ['draft'])
        ->filterTable('gifts')
        ->filterTable('reference', ['reference' => 'ORD-1'])
        ->callAction(aiFilter(), ['description' => 'by phone'])
        ->assertSet('tableFilters.channel.value', 'phone')
        ->assertSet('tableFilters.status.values', [])
        ->assertSet('tableFilters.gifts.isActive', false)
        ->assertSet('tableFilters.reference.reference', 'ORD-1');
});

it('adds to the current filters', function (): void {
    FilterAgent::fake([
        json_encode(['conditions' => [condition('rules.total', 'isMin', 10), condition('channel', 'is', 'phone')]]),
        json_encode(['conditions' => [condition('rules.total', 'isMax', 20), condition('status', 'is', 'draft')]]),
    ]);

    $livewire = livewire(OrdersTable::class)
        ->callAction(aiFilter(), ['description' => 'by phone, from 10'])
        ->callAction([aiFilter()->arguments(['add' => true])], ['description' => 'drafts up to 20'])
        ->assertSet('tableFilters.channel.value', 'phone')
        ->assertSet('tableFilters.status.values', ['draft']);

    expect(array_column($livewire->get('tableFilters.rules.rules'), 'data'))
        ->toHaveCount(2)
        ->sequence(
            fn ($data) => $data->operator->toBe('isMin'),
            fn ($data) => $data->operator->toBe('isMax'),
        );
});

it('goes back to the first page', function (): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->paginated([1]);
    Order::fake(['channel' => 'phone']);
    Order::fake(['channel' => 'web']);
    fakeAnswer(['conditions' => [condition('channel', 'is', 'phone')]]);

    livewire(OrdersTable::class)
        ->call('gotoPage', 2)
        ->callAction(aiFilter(), ['description' => 'by phone'])
        ->assertSet('paginators.page', 1);
});

it('sorts without filtering', function (): void {
    askFor([], ['sort' => ['column' => 'total', 'direction' => 'desc']])
        ->assertNotified(__('filament-ai-filters::action.applied.title'))
        ->assertSet('tableSort', 'total:desc');
});

it('requires a description of a reasonable length', function (string $description, string $rule): void {
    FilterAgent::fake()->preventStrayPrompts();

    livewire(OrdersTable::class)
        ->callAction(aiFilter(), ['description' => $description])
        ->assertHasFormErrors(['description' => $rule]);

    FilterAgent::assertNeverPrompted();
})->with([
    'empty' => ['', 'required'],
    'too long' => [str_repeat('a', 501), 'max'],
]);

it('reports the failure of the provider and keeps the modal open', function (Closure|string $answer): void {
    Exceptions::fake();
    FilterAgent::fake([$answer]);

    livewire(OrdersTable::class)
        ->filterTable('channel', 'web')
        ->callAction(aiFilter(), ['description' => 'by phone'])
        ->assertActionHalted(aiFilter())
        ->assertNotified(__('filament-ai-filters::action.failed.title'))
        ->assertSet('tableFilters.channel.value', 'web');

    Exceptions::assertReportedCount(1);
})->with([
    'overloaded' => [fn () => fn () => throw ProviderOverloadedException::forProvider('openai')],
    'not JSON' => ['I cannot help with that.'],
    'broken JSON' => ['{"conditions": ['],
    'JSON that was cut short' => ['{"conditions": [{"field": "channel", "operator": "is", "value": "phone"}, {"fie'],
    'empty' => [''],
]);

it('reads JSON wrapped in other text', function (string $answer): void {
    FilterAgent::fake([$answer]);

    livewire(OrdersTable::class)
        ->callAction(aiFilter(), ['description' => 'by phone'])
        ->assertSet('tableFilters.channel.value', 'phone');
})->with([
    'code fence' => ["```json\n{\"conditions\": [{\"field\": \"channel\", \"operator\": \"is\", \"value\": \"phone\"}]}\n```"],
    'sentence' => ['Here it is: {"conditions": [{"field": "channel", "operator": "is", "value": "phone"}]} Enjoy!'],
    'sentence with braces and quotes' => ['The {filters} you asked: {"conditions": [{"field": "channel", "operator": "is", "value": "phone"}], "unsupported": ["a } or \\" {"]} Enjoy {it}!'],
    'second thoughts' => ['{"conditions": [{"field": "channel", "operator": "is", "value": "web"}]} Sorry: {"conditions": [{"field": "channel", "operator": "is", "value": "phone"}]}'],
]);

it('asks once for the same description while the answer is cached', function (int $ttl, int $prompts): void {
    Config::set('filament-ai-filters.cache_ttl', $ttl);
    FilterAgent::fake(fn (): string => json_encode(['conditions' => [condition('channel', 'is', 'phone')]]));

    foreach (range(1, 2) as $ignored) {
        livewire(OrdersTable::class)->callAction(aiFilter(), ['description' => 'by phone']);
    }

    FilterAgent::assertPromptedTimes($prompts);
})->with([
    'cached' => [600, 1],
    'not cached' => [0, 2],
]);

it('asks again when the day or the language changes', function (): void {
    FilterAgent::fake(fn (): string => json_encode(['conditions' => [condition('channel', 'is', 'phone')]]));
    $ask = fn () => livewire(OrdersTable::class)->callAction(aiFilter(), ['description' => 'by phone']);

    $ask();
    $this->travel(1)->days();
    $ask();
    app()->setLocale('pt_BR');
    $ask();

    FilterAgent::assertPromptedTimes(3);
});

it('does not cache failures', function (): void {
    FilterAgent::fake(['nonsense', json_encode(['conditions' => [condition('channel', 'is', 'phone')]])]);

    livewire(OrdersTable::class)
        ->callAction(aiFilter(), ['description' => 'by phone']);

    livewire(OrdersTable::class)
        ->callAction(aiFilter(), ['description' => 'by phone'])
        ->assertSet('tableFilters.channel.value', 'phone');
});

it('limits how often it can be submitted', function (): void {
    Config::set('filament-ai-filters.rate_limit', 1);
    FilterAgent::fake(fn (): string => json_encode(['conditions' => [condition('channel', 'is', 'phone')]]));

    foreach (['first', 'second'] as $description) {
        livewire(OrdersTable::class)->callAction(aiFilter(), ['description' => $description]);
    }

    FilterAgent::assertPromptedTimes(1);
});

it('uses the provider and the model of the configuration', function (): void {
    Config::set('filament-ai-filters.provider', 'anthropic');
    Config::set('filament-ai-filters.model', 'some-model');

    askFor([condition('channel', 'is', 'phone')]);

    FilterAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->name() === 'anthropic' && $prompt->model === 'some-model');
});

it('fails over to the next provider', function (): void {
    Config::set('filament-ai-filters.provider', 'openai, anthropic');
    FilterAgent::fake(fn (string $text, $attachments, $provider): string => $provider->name() === 'openai'
        ? throw ProviderOverloadedException::forProvider('openai')
        : json_encode(['conditions' => [condition('channel', 'is', 'phone')]]));

    livewire(OrdersTable::class)
        ->callAction(aiFilter(), ['description' => 'by phone'])
        ->assertSet('tableFilters.channel.value', 'phone');
});

it('prefers the provider of the action', function (): void {
    Config::set('filament-ai-filters.provider', 'openai');
    configureAction(fn (AiFilterAction $action) => $action->provider('anthropic'));

    askFor([condition('channel', 'is', 'phone')]);

    FilterAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->name() === 'anthropic');
});

it('keeps the excluded filters and constraints from the model', function (): void {
    configureAction(fn (AiFilterAction $action) => $action->except(['channel', 'total']));

    askFor([condition('channel', 'is', 'phone'), condition('rules.total', 'isMin', 1)])
        ->assertNotified(__('filament-ai-filters::action.nothing.title'));

    expect(instructions())
        ->not->toContain('"field":"channel"')->not->toContain('"field":"rules.channel"')->not->toContain('"field":"rules.total"')
        ->toContain('"field":"rules.items"');
});

it('passes the context on', function (): void {
    configureAction(fn (AiFilterAction $action) => $action->context('"Big" means a total over 1000.'));

    askFor([]);

    expect(instructions())->toContain('"Big" means a total over 1000.');
});

it('sends the definition of the filters and no records', function (): void {
    $this->actingAs(User::query()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'password' => 'secret']));
    Order::fake(['customer_id' => Customer::query()->create(['name' => 'Harbour Books'])->getKey(), 'notes' => 'Leave at the door']);

    askFor([]);

    expect(instructions())
        ->toContain('"options":{"web":"Website","phone":"By phone"}', '"me":true', 'Reference')
        ->not->toContain('Ada Lovelace')->not->toContain('ada@example.com')->not->toContain('Harbour Books')->not->toContain('Leave at the door');
});

it('describes which fields take several values and which can be put as alternatives', function (): void {
    askFor([]);

    expect(instructions())
        ->toContain('only with fields that start with "rules.", the same for all of them')
        ->and(collect(explode("\n", instructions()))->filter(fn (string $line): bool => str_contains($line, '"many":true'))
            ->map(fn (string $line): string => Str::betweenFirst($line, '"field":"', '"'))->values()->all())
        ->toBe(['status', 'rules.channel', 'rules.tags']);
});

it('lists the options up to the limit', function (int $limit, bool $isListed): void {
    Config::set('filament-ai-filters.max_listed_options', $limit);

    askFor([]);

    expect(str_contains(instructions(), 'By phone'))->toBe($isListed);
})->with(['at the limit' => [2, true], 'over the limit' => [1, false]]);

it('leaves long lists of options out and matches them in the application', function (): void {
    Config::set('filament-ai-filters.max_listed_options', 1);

    askFor([condition('channel', 'is', 'by phone')])->assertSet('tableFilters.channel.value', 'phone');

    expect(instructions())->not->toContain('By phone');
});

it('tells the model what day it is', function (): void {
    Carbon::setTestNow('2026-05-10 12:00:00');

    askFor([]);

    expect(instructions())->toContain('Today is Sunday, 2026-05-10.');
});

it('gives the model a plain name for each comparison', function (): void {
    askFor([]);

    expect(instructions())
        ->toContain('"atLeast":"count","lessThan":"count","atMost":"count","moreThan":"count"')
        ->toContain('"atLeast":"number","lessThan":"number","atMost":"number","moreThan":"number"', '"onOrAfter":"date","before":"date","onOrBefore":"date","after":"date"')
        ->not->toContain('isMin')->not->toContain('isMax')->not->toContain('isAfter')->not->toContain('isBefore');
});
