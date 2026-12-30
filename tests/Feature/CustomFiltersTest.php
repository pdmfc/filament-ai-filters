<?php

declare(strict_types=1);

use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\QueryBuilder\Constraints\Operators\Operator;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Livewire\Features\SupportTesting\Testable;
use Pdmfc\FilamentAiFilters\Actions\AiFilterAction;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Customer;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Order;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\OrdersTable;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\RangeOperator;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\Status;
use Pdmfc\FilamentAiFilters\Tests\Fixtures\User;

use function Pest\Livewire\livewire;

/**
 * Has the table use only these filters, made anew each time it is, as in an application.
 */
function useFilters(Closure $filters): void
{
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->filters($filters());
}

/**
 * The example of a date filter in the documentation of Filament.
 */
function periodFilter(FormField ...$inputs): Filter
{
    return Filter::make('ordered_on')
        ->schema($inputs === [] ? [DatePicker::make('from'), DatePicker::make('until')] : $inputs)
        ->query(fn (Builder $query, array $data): Builder => $query
            ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('ordered_on', '>=', $date))
            ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('ordered_on', '<=', $date)));
}

function filterWith(Closure $input): void
{
    useFilters(fn (): array => [Filter::make('custom')->schema([$input()])]);
}

function assertIgnored(Testable $livewire, string $title, string $conditions): void
{
    $notification = Notification::make()->warning()
        ->title(__("filament-ai-filters::action.{$title}.title"))
        ->body(__('filament-ai-filters::action.ignored', ['conditions' => $conditions]));

    $livewire->assertNotified($title === 'applied' ? $notification->persistent() : $notification);
}

it('fills in the inputs of a filter with a schema of its own', function (bool $isDeferred): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table->filters([periodFilter()])->deferFilters($isDeferred);
    $expected = Order::fake(['ordered_on' => '2026-05-31']);
    $unexpected = [Order::fake(['ordered_on' => '2026-04-30']), Order::fake(['ordered_on' => '2026-06-01'])];

    $livewire = askFor([condition('ordered_on.from', 'is', '2026-05-01'), condition('ordered_on.until', 'is', '2026-05-31')])
        ->assertHasNoActionErrors()
        ->assertCanSeeTableRecords([$expected])
        ->assertCanNotSeeTableRecords($unexpected);

    expect($livewire->instance()->getTableFilterFormState('ordered_on'))->toBe(['from' => '2026-05-01', 'until' => '2026-05-31']);
})->with(['deferred' => true, 'live' => false]);

it('describes each input with the label of its filter', function (): void {
    useFilters(fn (): array => [periodFilter(DatePicker::make('from')->label('Ordered <b>from</b>'), DatePicker::make('until')),
        Filter::make('reference')->schema([TextInput::make('reference')])]);

    askFor([]);

    expect(instructions())->toContain(
        '{"field":"ordered_on.from","label":"Ordered on: Ordered from","operators":{"is":"date"}}',
        '{"field":"ordered_on.until","label":"Ordered on: Until","operators":{"is":"date"}}',
        '{"field":"reference.reference","label":"Reference","operators":{"is":"text"}}',
    );
});

it('fills in each kind of input the way it keeps its value', function (Closure $input, mixed $value, mixed $state): void {
    filterWith($input);

    $livewire = askFor([condition('custom.value', 'is', $value)])
        ->assertNotified(__('filament-ai-filters::action.applied.title'));

    expect($livewire->get('tableFilters.custom.value'))->toBe($state);
})->with([
    'text' => [fn () => TextInput::make('value'), ' EU-1 ', 'EU-1'],
    'text area' => [fn () => Textarea::make('value'), 'fragile', 'fragile'],
    'number' => [fn () => TextInput::make('value')->numeric(), '12.5', 12.5],
    'number by its type' => [fn () => TextInput::make('value')->type('number'), 12, '12'],
    'zero' => [fn () => TextInput::make('value')->integer(), 0, 0],
    'toggle, on' => [fn () => Toggle::make('value'), true, true],
    'toggle, on in words' => [fn () => Toggle::make('value'), 'true', true],
    'checkbox' => [fn () => Checkbox::make('value'), 1, true],
    'date' => [fn () => DatePicker::make('value'), '2026-05-31', '2026-05-31'],
    'date with a picker of Filament' => [fn () => DatePicker::make('value')->native(false), '2026-05-31', '2026-05-31 00:00:00'],
    'date and time' => [fn () => DateTimePicker::make('value')->native(false), '2026-05-31 23:59:59', '2026-05-31 23:59:59'],
    'date and time, without seconds' => [fn () => DateTimePicker::make('value')->native(false), '2026-05-31 08:30', '2026-05-31 08:30:00'],
    'date and time, in an input without seconds' => [fn () => DateTimePicker::make('value')->seconds(false), '2026-05-31T08:30:15', '2026-05-31 08:30'],
    'date and time, without time' => [fn () => DateTimePicker::make('value')->native(false), '2026-05-31', '2026-05-31 00:00:00'],
    'select' => [fn () => Select::make('value')->options(['a' => 'First', 'b' => 'Second']), 'b', 'b'],
    'select, by label' => [fn () => Select::make('value')->options(['a' => 'First', 'b' => 'Second']), 'second', 'b'],
    'select, by enum' => [fn () => Select::make('value')->options(Status::class), 'shipped', 'shipped'],
    'select with many values' => [fn () => Select::make('value')->options(['a' => 'First', 'b' => 'Second'])->multiple(), ['a', 'Second'], ['a', 'b']],
    'select that searches' => [
        fn () => Select::make('value')->searchable()
            ->getSearchResultsUsing(fn (string $search): array => $search === 'lisbon' ? [7 => 'Lisbon'] : [])
            ->getOptionLabelUsing(fn (mixed $value): ?string => (string) $value === '7' ? 'Lisbon' : null),
        'Lisbon', '7',
    ],
    'select that only searches' => [
        fn () => Select::make('value')->searchable()->getSearchResultsUsing(fn (string $search): array => $search === 'lisbon' ? [7 => 'Lisbon'] : []),
        'Lisbon', '7',
    ],
    'select that only searches, with many values' => [
        fn () => Select::make('value')->multiple()->searchable()->getSearchResultsUsing(fn (string $search): array => $search === 'lisbon' ? [7 => 'Lisbon'] : []),
        ['Lisbon'], ['7'],
    ],
    'radio' => [fn () => Radio::make('value')->options(['a' => 'First', 'b' => 'Second']), 'b', 'b'],
    'yes or no' => [fn () => Radio::make('value')->boolean(), 'Yes', '1'],
    'toggle buttons' => [fn () => ToggleButtons::make('value')->options(['a' => 'First', 'b' => 'Second']), 'b', 'b'],
    'toggle buttons with many values' => [fn () => ToggleButtons::make('value')->options(['a' => 'First', 'b' => 'Second'])->multiple(), 'b', ['b']],
    'checkbox list, with one option twice' => [fn () => CheckboxList::make('value')->options(['a' => 'First', 'b' => 'Second']), ['a', 'First', 'b'], ['a', 'b']],
    'option with a label in HTML' => [fn () => Select::make('value')->allowHtml()->options(['a' => '<b>First</b> &amp; last']), 'first & last', 'a'],
    'checkbox list' => [fn () => CheckboxList::make('value')->options(['a' => 'First', 'b' => 'Second']), ['b', 'a'], ['b', 'a']],
]);

it('only turns off what is on', function (bool $isOn, bool $add, ?bool $resetState, string $outcome): void {
    useFilters(fn (): array => [Filter::make('custom')->schema([Toggle::make('unpaid')])->resetState(['unpaid' => $resetState])]);
    fakeAnswer(['conditions' => [condition('custom.unpaid', 'is', false)]]);

    livewire(OrdersTable::class)
        ->filterTable('custom', ['unpaid' => $isOn])
        ->callAction([aiFilter()->arguments($add ? ['add' => true] : [])], ['description' => 'paid orders'])
        ->assertNotified(__("filament-ai-filters::action.{$outcome}.title"))
        ->assertSet('tableFilters.custom.unpaid', $isOn && $outcome === 'nothing');
})->with([
    'off, when adding' => [false, true, null, 'nothing'],
    'on, when adding' => [true, true, null, 'applied'],
    'on, when replacing' => [true, false, null, 'nothing'],
    'on after a reset' => [true, false, true, 'applied'],
]);

it('does not fill in what the input would not accept', function (Closure $input, mixed $value): void {
    filterWith($input);

    $livewire = askFor([condition('custom.value', 'is', $value)]);

    $livewire->assertNotified(__('filament-ai-filters::action.nothing.title'));
    expect($livewire->get('tableFilters.custom.value'))->toBeIn([null, false, []]);
})->with([
    'text that is a list' => [fn () => TextInput::make('value'), ['a']],
    'text that is too long' => [fn () => TextInput::make('value')->maxLength(3), 'abcd'],
    'text that is no e-mail address' => [fn () => TextInput::make('value')->email(), 'ada'],
    'text against a rule of the application' => [fn () => TextInput::make('value')->rule(fn (): Closure => fn (string $attribute, mixed $value, Closure $fail) => $fail('No.')), 'abc'],
    'number that is not one' => [fn () => TextInput::make('value')->numeric(), '1 OR 1=1'],
    'number above the maximum' => [fn () => TextInput::make('value')->numeric()->maxValue(10), 11],
    'fraction for an integer' => [fn () => TextInput::make('value')->integer(), 1.5],
    'toggle that is neither' => [fn () => Toggle::make('value'), 'maybe'],
    'toggle without a value' => [fn () => Toggle::make('value'), null],
    'date that does not exist' => [fn () => DatePicker::make('value'), '2026-02-31'],
    'date with a time' => [fn () => DatePicker::make('value'), '2026-05-31 10:00'],
    'date before the first one allowed' => [fn () => DatePicker::make('value')->minDate('2026-01-01'), '2025-12-31'],
    'time that does not exist' => [fn () => DateTimePicker::make('value'), '2026-05-31 25:00:00'],
    'invented option' => [fn () => Select::make('value')->options(['a' => 'First']), 'z'],
    'disabled option' => [fn () => Radio::make('value')->options(['a' => 'First'])->disableOptionWhen(fn (string $value): bool => $value === 'a'), 'a'],
    'one invented option among many' => [fn () => CheckboxList::make('value')->options(['a' => 'First']), ['a', 'z']],
    'more options than allowed' => [fn () => CheckboxList::make('value')->options(['a' => 'First', 'b' => 'Second'])->rule('max:1'), ['a', 'b']],
]);

it('leaves out the inputs it cannot fill in', function (Closure $input): void {
    filterWith($input);

    askFor([condition('custom.value', 'is', 'x')])->assertNotified(__('filament-ai-filters::action.nothing.title'));

    expect(instructions())->not->toContain('"field":"custom');
})->with([
    'tags' => [fn () => TagsInput::make('value')],
    'time' => [fn () => TimePicker::make('value')],
    'record of several types' => [fn () => MorphToSelect::make('subject')->types([MorphToSelect\Type::make(Customer::class)->titleAttribute('name')])],
    'inside a repeater' => [fn () => Repeater::make('items')->schema([TextInput::make('value')])->default([['value' => 'a']])],
    'hidden' => [fn () => TextInput::make('value')->hidden()],
    'disabled' => [fn () => TextInput::make('value')->disabled()],
    'read only' => [fn () => TextInput::make('value')->readOnly()],
    'inside a hidden section' => [fn () => Section::make('Section')->schema([TextInput::make('value')])->hidden()],
    'inside a disabled section' => [fn () => Section::make('Section')->schema([TextInput::make('value')])->disabled()],
]);

it('finds inputs whatever the layout around them', function (): void {
    useFilters(fn (): array => [Filter::make('custom')->schema([
        Section::make('Section')->schema([Fieldset::make('Fieldset')->schema([TextInput::make('inner')])]),
        Group::make([TextInput::make('nested')])->statePath('group'),
    ])]);

    askFor([condition('custom.inner', 'is', 'a'), condition('custom.group.nested', 'is', 'b')])
        ->assertSet('tableFilters.custom.inner', 'a')
        ->assertSet('tableFilters.custom.group.nested', 'b');
});

it('reads the inputs of any filter class', function (Closure $filter): void {
    useFilters(fn (): array => [$filter()]);

    askFor([condition('custom.channel', 'is', 'phone')])->assertSet('tableFilters.custom.channel', 'phone');
})->with([
    'select filter with a schema' => fn () => SelectFilter::make('custom')->schema([Select::make('channel')->options(['phone' => 'By phone'])]),
    'class of the application' => fn () => (new class('custom') extends BaseFilter {})->schema([Select::make('channel')->options(['phone' => 'By phone'])]),
]);

it('still fills in a select filter that only searches', function (bool $isMultiple, string $path, array|string $state): void {
    useFilters(fn (): array => [SelectFilter::make('channel')->multiple($isMultiple)->searchable()->getSearchResultsUsing(fn (): array => [7 => 'Lisbon'])]);

    askFor([condition('channel', 'is', 'Lisbon')])->assertSet("tableFilters.channel.{$path}", $state);
})->with([[false, 'value', '7'], [true, 'values', ['7']]]);

it('resolves the current user through any relationship', function (): void {
    Order::resolveRelationUsing('owners', fn (Order $order): HasMany => $order->hasMany(User::class, 'id', 'user_id'));
    $user = User::query()->create(['name' => 'Ada', 'email' => 'someone@example.com', 'password' => 'secret']);
    $this->actingAs($user);
    useFilters(fn (): array => [SelectFilter::make('owners')->relationship('owners', 'name')]);

    askFor([condition('owners', 'is', '@me')])->assertSet('tableFilters.owners.value', (string) $user->getKey());
});

it('validates an input against the others of the filter', function (array $dates, ?string $from, ?string $until, ?string $ignored): void {
    useFilters(fn (): array => [periodFilter(DatePicker::make('from'), DatePicker::make('until')->afterOrEqual('from'))]);

    $livewire = askFor(collect($dates)->map(fn (string $date, string $input): array => condition("ordered_on.{$input}", 'is', $date))->values()->all());

    expect($livewire->get('tableFilters.ordered_on'))->toBe(['from' => $from, 'until' => $until]);
    $ignored === null
        ? $livewire->assertNotified(__('filament-ai-filters::action.applied.title'))
        : assertIgnored($livewire, 'applied', $ignored);
})->with([
    'in order' => [['from' => '2026-05-01', 'until' => '2026-05-31'], '2026-05-01', '2026-05-31', null],
    'out of order' => [['from' => '2026-05-31', 'until' => '2026-05-01'], '2026-05-31', null, 'Ordered on: Until'],
    'only the end' => [['until' => '2026-05-31'], null, '2026-05-31', null],
]);

it('validates an added value against the ones already there', function (): void {
    useFilters(fn (): array => [periodFilter(DatePicker::make('from'), DatePicker::make('until')->afterOrEqual('from'))]);
    fakeAnswer(['conditions' => [condition('ordered_on.until', 'is', '2026-05-01')]]);

    livewire(OrdersTable::class)
        ->filterTable('ordered_on', ['from' => '2026-05-31'])
        ->callAction([aiFilter()->arguments(['add' => true])], ['description' => 'until 1 May'])
        ->assertNotified(__('filament-ai-filters::action.nothing.title'))
        ->assertSet('tableFilters.ordered_on.until', null);
});

it('does not add a value that breaks the ones already there', function (?string $before, string $from, string $outcome): void {
    useFilters(fn (): array => [periodFilter(DatePicker::make('from'), DatePicker::make('until')->afterOrEqual('from')->minDate('2026-01-01'))]);
    fakeAnswer(['conditions' => [condition('ordered_on.from', 'is', $from)]]);

    livewire(OrdersTable::class)
        ->filterTable('ordered_on', ['until' => $before])
        ->callAction([aiFilter()->arguments(['add' => true])], ['description' => 'since then'])
        ->assertNotified(__("filament-ai-filters::action.{$outcome}.title"))
        ->assertSet('tableFilters.ordered_on.from', $outcome === 'applied' ? $from : null)
        ->assertSet('tableFilters.ordered_on.until', $before);
})->with([
    'breaks it' => ['2026-05-01', '2026-06-01', 'nothing'],
    'agrees with it' => ['2026-05-01', '2026-04-01', 'applied'],
    'was broken before' => ['2025-05-01', '2025-04-01', 'applied'],
]);

it('does not validate against what is about to be cleared', function (): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table
        ->filters([periodFilter(DatePicker::make('from'), DatePicker::make('until')->afterOrEqual('from'))])
        ->headerActions([AiFilterAction::make()->except(['ordered_on.from'])]);
    fakeAnswer(['conditions' => [condition('ordered_on.until', 'is', '2026-05-01')]]);

    livewire(OrdersTable::class)
        ->filterTable('ordered_on', ['from' => '2026-06-01'])
        ->callAction(aiFilter(), ['description' => 'until 1 May'])
        ->assertSet('tableFilters.ordered_on', ['from' => null, 'until' => '2026-05-01']);
});

it('refuses a value that depended on a refused one', function (): void {
    useFilters(fn (): array => [Filter::make('place')->schema([
        Select::make('country')->options(['pt' => 'Portugal', 'es' => 'Spain'])->rule('not_in:pt'),
        Select::make('city')->options(fn (Get $get): array => $get('country') === 'pt' ? ['l' => 'Lisbon'] : []),
    ])]);
    fakeAnswer(['conditions' => [condition('place.country', 'is', 'pt'), condition('place.city', 'is', 'Lisbon')]]);

    livewire(OrdersTable::class)
        ->filterTable('place', ['country' => 'pt'])
        ->callAction(aiFilter(), ['description' => 'Lisbon'])
        ->assertNotified(__('filament-ai-filters::action.nothing.title'))
        ->assertSet('tableFilters.place.city', null);
});

it('adds to a filter without touching its other inputs', function (): void {
    useFilters(fn (): array => [periodFilter()]);
    fakeAnswer(['conditions' => [condition('ordered_on.until', 'is', '2026-05-31')]]);

    livewire(OrdersTable::class)
        ->filterTable('ordered_on', ['from' => '2026-05-01'])
        ->callAction([aiFilter()->arguments(['add' => true])], ['description' => 'until the end of May'])
        ->assertSet('tableFilters.ordered_on', ['from' => '2026-05-01', 'until' => '2026-05-31']);
});

it('clears the whole filter when replacing', function (): void {
    useFilters(fn (): array => [SelectFilter::make('channel')->options(['phone' => 'By phone']),
        Filter::make('custom')->resetState(['kept' => 'initial'])->schema([
            TextInput::make('text'),
            Toggle::make('toggle'),
            CheckboxList::make('list')->options(['a' => 'First']),
            TagsInput::make('tags'),
            TextInput::make('kept'),
        ])]);
    fakeAnswer(['conditions' => [condition('channel', 'is', 'phone')]]);

    livewire(OrdersTable::class)
        ->filterTable('custom', ['text' => 'a', 'toggle' => true, 'list' => ['a'], 'tags' => ['b'], 'kept' => 'c'])
        ->callAction(aiFilter(), ['description' => 'by phone'])
        ->assertSet('tableFilters.custom', ['text' => null, 'toggle' => false, 'list' => [], 'tags' => [], 'kept' => 'initial']);
});

it('keeps an excluded input from the model', function (): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table
        ->filters([periodFilter()])
        ->headerActions([AiFilterAction::make()->except(['ordered_on.until'])]);

    askFor([condition('ordered_on.until', 'is', '2026-05-31')])->assertNotified(__('filament-ai-filters::action.nothing.title'));

    expect(instructions())->toContain('"field":"ordered_on.from"')->not->toContain('ordered_on.until');
});

it('understands a field without the name of its filter, while there is only one', function (string $field, ?string $state): void {
    useFilters(fn (): array => [
        Filter::make('first')->schema([TextInput::make('code'), TextInput::make('note')]),
        Filter::make('second')->schema([TextInput::make('note')]),
    ]);

    $livewire = askFor([condition($field, 'is', 'a')]);

    expect($livewire->get("tableFilters.first.{$field}"))->toBe($state)
        ->and($livewire->get("tableFilters.second.{$field}"))->toBeNull();
})->with([['code', 'a'], ['note', null]]);

it('ignores a second value for the same input', function (): void {
    useFilters(fn (): array => [periodFilter()]);

    $livewire = askFor([condition('ordered_on.from', 'is', '2026-05-01'), condition('ordered_on.from', 'is', '2026-06-01')])
        ->assertSet('tableFilters.ordered_on.from', '2026-05-01');

    assertIgnored($livewire, 'applied', 'Ordered on: From');
});

it('offers an input that depends on the state of the table', function (): void {
    useFilters(fn (): array => [Filter::make('custom')->schema([
        Toggle::make('advanced'),
        TextInput::make('code')->visible(fn (Get $get): bool => (bool) $get('advanced')),
    ])]);
    fakeAnswer(['conditions' => [condition('custom.code', 'is', 'a')]]);

    livewire(OrdersTable::class)
        ->filterTable('custom', ['advanced' => true])
        ->callAction([aiFilter()->arguments(['add' => true])], ['description' => 'code a'])
        ->assertSet('tableFilters.custom', ['advanced' => true, 'code' => 'a']);
});

it('does not fill in an input that ends up out of reach', function (Closure $restrict, bool $add, bool $advanced, ?string $code): void {
    useFilters(fn (): array => [Filter::make('custom')->schema([Toggle::make('advanced'), $restrict(TextInput::make('code'))])]);
    fakeAnswer(['conditions' => [condition('custom.advanced', 'is', $advanced), condition('custom.code', 'is', 'a')]]);

    livewire(OrdersTable::class)
        ->filterTable('custom', ['advanced' => true])
        ->callAction([aiFilter()->arguments($add ? ['add' => true] : [])], ['description' => 'code a'])
        ->assertSet('tableFilters.custom.code', $code);
})->with([
    'hidden' => [fn (TextInput $input): TextInput => $input->visible(fn (Get $get): bool => (bool) $get('advanced'))],
    'disabled' => [fn (TextInput $input): TextInput => $input->disabled(fn (Get $get): bool => ! $get('advanced'))],
    'read only' => [fn (TextInput $input): TextInput => $input->readOnly(fn (Get $get): bool => ! $get('advanced'))],
    'in a hidden section' => [fn (TextInput $input): Section => Section::make('More')->schema([$input])->visible(fn (Get $get): bool => (bool) $get('advanced'))],
])->with([
    'turned off' => [true, false, null],
    'cleared' => [false, false, null],
    'still on' => [false, true, 'a'],
]);

it('works wherever the filters are shown', function (FiltersLayout $layout): void {
    OrdersTable::$configureUsing = fn (Table $table): Table => $table
        ->filters([periodFilter()], layout: $layout)
        ->filtersFormSchema(fn (array $filters): array => [Section::make('Dates')->schema([$filters['ordered_on']])]);

    askFor([condition('ordered_on.from', 'is', '2026-05-01')])->assertSet('tableFilters.ordered_on.from', '2026-05-01');
})->with([FiltersLayout::Dropdown, FiltersLayout::AboveContent]);

describe('relationships in a schema', function (): void {
    beforeEach(fn () => useFilters(fn (): array => [Filter::make('custom')->schema([
        Select::make('customer_id')->relationship('customer', 'name', fn (Builder $query): Builder => $query->where('is_archived', false))->searchable(),
        Select::make('user_id')->relationship('user', 'name', fn (Builder $query): Builder => $query->where('name', '!=', 'Mallory'))->preload(),
    ])->query(fn (Builder $query, array $data): Builder => $query->when($data['customer_id'] ?? null, fn (Builder $query, string $id): Builder => $query->where('customer_id', $id)))]));

    it('finds records by name without sending them', function (): void {
        $expected = Order::fake(['customer_id' => Customer::query()->create(['name' => 'Harbour Books'])->getKey()]);
        $unexpected = Order::fake(['customer_id' => Customer::query()->create(['name' => 'Hill Bikes'])->getKey()]);

        askFor([condition('custom.customer_id', 'is', 'harbour')])
            ->assertCanSeeTableRecords([$expected])
            ->assertCanNotSeeTableRecords([$unexpected]);

        expect(instructions())->toContain('custom.customer_id')->not->toContain('Harbour Books')->not->toContain('Hill Bikes');
    });

    it('does not send the records that a select lists', function (): void {
        User::query()->create(['name' => 'Ada Lovelace', 'email' => 'someone@example.com', 'password' => 'secret']);

        askFor([condition('custom.user_id', 'is', 'ada')])->assertNotified(__('filament-ai-filters::action.applied.title'));

        expect(instructions())->toContain('custom.user_id')->not->toContain('Ada Lovelace');
    });

    it('does not find records outside the scope', function (): void {
        Customer::query()->create(['name' => 'Secret Client', 'is_archived' => true]);

        askFor([condition('custom.customer_id', 'is', 'Secret Client')])->assertNotified(__('filament-ai-filters::action.nothing.title'));
    });

    it('resolves the current user, within the scope', function (string $name, bool $isApplied): void {
        $user = User::query()->create(['name' => $name, 'email' => 'someone@example.com', 'password' => 'secret']);
        $this->actingAs($user);

        askFor([condition('custom.user_id', 'is', '@me')])
            ->assertSet('tableFilters.custom.user_id', $isApplied ? (string) $user->getKey() : null);
    })->with([['Ada', true], ['Mallory', false]]);
});

describe('mapped filters', function (): void {
    beforeEach(function (): void {
        // An input that the package knows nothing about, which keeps a period in a single text.
        $this->filter = fn (): Filter => Filter::make('period')
            ->schema([ColorPicker::make('range')])
            ->query(function (Builder $query, array $data): void {
                if (filled($data['range'] ?? null)) {
                    $query->whereBetween('ordered_on', explode(' - ', $data['range']));
                }
            });

        $this->useMapping = function (Closure $state): void {
            $filter = $this->filter;

            OrdersTable::$configureUsing = fn (Table $table): Table => $table->filters([$filter()])->headerActions([
                AiFilterAction::make()->mapFilter('period', [DatePicker::make('from')->minDate('2026-01-01'), DatePicker::make('until')], $state),
            ]);
        };
    });

    it('is left out until it is mapped', function (): void {
        useFilters(fn (): array => [($this->filter)()]);

        askFor([]);

        expect(instructions())->not->toContain('"field":"period');
    });

    it('turns the values into the state of the filter', function (): void {
        ($this->useMapping)(fn (array $data): array => ['range' => ($data['from'] ?? '2000-01-01').' - '.($data['until'] ?? '2099-12-31')]);
        $expected = Order::fake(['ordered_on' => '2026-05-10']);
        $unexpected = Order::fake(['ordered_on' => '2026-04-10']);

        askFor([condition('period.from', 'is', '2026-05-01')])
            ->assertSet('tableFilters.period', ['range' => '2026-05-01 - 2099-12-31'])
            ->assertCanSeeTableRecords([$expected])
            ->assertCanNotSeeTableRecords([$unexpected]);

        expect(instructions())->toContain('"field":"period.from","label":"Period: From"')->not->toContain('period.range');
    });

    it('validates the values before mapping them', function (): void {
        ($this->useMapping)(fn (): array => throw new RuntimeException('Not to be called.'));

        askFor([condition('period.from', 'is', '2025-12-31')])->assertNotified(__('filament-ai-filters::action.nothing.title'));
    });

    it('can turn down what was asked for', function (?array $state): void {
        ($this->useMapping)(fn (): ?array => $state);

        assertIgnored(askFor([condition('period.from', 'is', '2026-05-01')]), 'nothing', 'Period: From');
    })->with(['null' => [null], 'empty' => [[]]]);

    it('injects what Filament injects', function (): void {
        ($this->useMapping)(fn (array $data, Table $table, AiFilterAction $action): array => ['range' => $table->getModel().$action->getName().$data['from']]);

        askFor([condition('period.from', 'is', '2026-05-01')])
            ->assertSet('tableFilters.period.range', Order::class.'aiFilter2026-05-01');
    });

    it('is cleared with the others', function (): void {
        ($this->useMapping)(fn (array $data): array => ['range' => '2026-05-01 - 2026-05-31']);
        fakeAnswer(['sort' => ['column' => 'total', 'direction' => 'asc']]);

        livewire(OrdersTable::class)
            ->set('tableFilters.period.range', '2026-05-01 - 2026-05-31')
            ->callAction(aiFilter(), ['description' => 'cheapest first'])
            ->assertSet('tableFilters.period.range', null);
    });

    it('takes precedence over how the filter would be read', function (): void {
        OrdersTable::$configureUsing = fn (Table $table): Table => $table
            ->filters([SelectFilter::make('channel')->options(['phone' => 'By phone', 'web' => 'Website'])])
            ->headerActions([AiFilterAction::make()->mapFilter(
                'channel',
                [Toggle::make('remote')->label('Ordered from home')],
                fn (array $data): array => ['value' => $data['remote'] ? 'web' : 'phone'],
            )]);

        askFor([condition('channel.remote', 'is', true)])->assertSet('tableFilters.channel.value', 'web');

        expect(instructions())->toContain('"field":"channel.remote"')->not->toContain('"field":"channel"');
    });
});

describe('custom operators', function (): void {
    beforeEach(fn () => useFilters(fn (): array => [QueryBuilder::make('rules')->constraints([
        Constraint::make('total')->operators([
            Operator::make('round')
                ->label(fn (bool $isInverse): string => $isInverse ? 'Is not a round number' : 'Is a round number')
                ->summary('Round')
                ->query(fn (Builder $query, bool $isInverse): Builder => $query->whereRaw('total % 10 '.($isInverse ? '!=' : '=').' 0')),
            RangeOperator::make('near')->label('Near')->summary('Near'),
            RangeOperator::make('between')->label('Between')->summary('Between')->withTwoInputs(),
            RangeOperator::make('locked')->label('Locked')->summary('Locked')->usingInput(fn (): TextInput => TextInput::make('number')->numeric()->disabled()),
            RangeOperator::make('nested')->label('Nested')->summary('Nested')->usingInput(fn (): Group => Group::make([TextInput::make('number')->numeric()])->statePath('group')),
            RangeOperator::make('listed')->label('Listed')->summary('Listed')
                ->usingInput(fn (RangeOperator $operator): Select => Select::make('number')->options(fn (): array => ['50' => "Fifty of {$operator->getConstraint()?->getName()}"])),
        ]),
    ])]));

    it('offers those with one input or none, with their labels', function (): void {
        askFor([]);

        expect(instructions())
            ->toContain('"operators":{"round":"none","round.inverse":"none","near":"number","near.inverse":"number","nested":"number","nested.inverse":"number","listed":"choice","listed.inverse":"choice"}')
            ->toContain('"round":"Is a round number","round.inverse":"Is not a round number"')
            ->toContain('"options":{"50":"Fifty of total"}')
            ->not->toContain('between')
            ->not->toContain('locked');
    });

    it('applies them', function (string $operator, mixed $value, int $match, int $other): void {
        $expected = Order::fake(['total' => $match]);
        $unexpected = Order::fake(['total' => $other]);

        askFor([condition('rules.total', $operator, $value)])
            ->assertCanSeeTableRecords([$expected])
            ->assertCanNotSeeTableRecords([$unexpected]);
    })->with([
        'without input' => ['round', null, 100, 101],
        'without input, inverse' => ['round.inverse', null, 101, 100],
        'with input' => ['near', 50, 52, 60],
        'with input, inverse' => ['near.inverse', 50, 60, 52],
        'with input that keeps its value deeper' => ['nested', 50, 52, 60],
        'with options that depend on the constraint' => ['listed', 'fifty of total', 52, 60],
    ]);

    it('validates their input', function (mixed $value): void {
        askFor([condition('rules.total', 'near', $value)])->assertNotified(__('filament-ai-filters::action.nothing.title'));
    })->with(['not a number' => 'x', 'above the maximum' => 1001, 'nothing' => null]);
});

describe('examples of the documentation', function (): void {
    it('maps a slider', function (): void {
        OrdersTable::$configureUsing = fn (Table $table): Table => $table
            ->filters([
                Filter::make('price')
                    ->schema([Slider::make('range')->range(minValue: 0, maxValue: 1000)])
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['range'] ?? null, fn (Builder $query, array $range): Builder => $query->whereBetween('total', $range))),
            ])
            ->headerActions([AiFilterAction::make()->mapFilter(
                'price',
                schema: [TextInput::make('min')->numeric(), TextInput::make('max')->numeric()],
                state: fn (array $data): array => ['range' => [$data['min'] ?? 0, $data['max'] ?? 1000]],
            )]);
        $expected = Order::fake(['total' => 500]);
        $unexpected = Order::fake(['total' => 499]);

        askFor([condition('price.min', 'is', 500)])
            ->assertSet('tableFilters.price.range', [500, 1000])
            ->assertCanSeeTableRecords([$expected])
            ->assertCanNotSeeTableRecords([$unexpected]);
    });

    it('adds an operator to a built-in constraint', function (string $operator, int $match, int $other): void {
        useFilters(fn (): array => [QueryBuilder::make('rules')->constraints([
            NumberConstraint::make('total')->pushOperators([
                Operator::make('aboveAverage')
                    ->label(fn (bool $isInverse): string => $isInverse ? 'Below average' : 'Above average')
                    ->summary(fn (bool $isInverse): string => $isInverse ? 'Total below average' : 'Total above average')
                    ->query(fn (Builder $query, bool $isInverse) => $query->where('total', $isInverse ? '<' : '>=', Order::query()->avg('total'))),
            ]),
        ])]);
        $expected = Order::fake(['total' => $match]);
        $unexpected = Order::fake(['total' => $other]);

        askFor([condition('rules.total', $operator)])
            ->assertCanSeeTableRecords([$expected])
            ->assertCanNotSeeTableRecords([$unexpected]);

        expect(instructions())->toContain('"aboveAverage":"Above average","aboveAverage.inverse":"Below average"', '"atLeast":"number"');
    })->with([['aboveAverage', 200, 100], ['aboveAverage.inverse', 100, 200]]);
});
