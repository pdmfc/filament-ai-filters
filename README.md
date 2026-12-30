<img src="https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/cover.jpg" alt="AI Filters: describe the records, get the filters" class="filament-hidden">

# AI Filters for Filament

[![Latest version](https://img.shields.io/packagist/v/pdmfc/filament-ai-filters.svg)](https://packagist.org/packages/pdmfc/filament-ai-filters)
[![Tests](https://github.com/pdmfc/filament-ai-filters/actions/workflows/tests.yml/badge.svg)](https://github.com/pdmfc/filament-ai-filters/actions/workflows/tests.yml)
[![License](https://img.shields.io/packagist/l/pdmfc/filament-ai-filters.svg)](https://github.com/pdmfc/filament-ai-filters/blob/main/LICENSE.md)

Your users type "unpaid orders over 500 from last month, most recent first" and the filters of the table fill themselves in.

They are the filters you already have, on Filament 4 and 5: selects, toggles, the whole query builder, and custom filters with inputs of your own. A name that no filter covers goes to the search of the table.

The model only picks. The package checks every pick against the table, Filament runs the query, and the user sees the result as ordinary filters, to review, change or remove. A notification names what was understood but could not be applied.

![The filters of a table being filled in from a description](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/demo.gif)

[![Watch the 43-second video: 17 clicks, or one sentence](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/video.jpg)](https://youtu.be/mTxhPJ0E2aQ)

## What sets it apart

- **Your custom filters work too.** Those with a `schema()` need no setup, and [one method](#filters-with-inputs-of-your-own) covers inputs of your own or of another plugin.
- **The whole query builder.** Every built-in constraint, with "or", negation and relationships, and [your own operators](#operators-of-your-own).
- **Filters and search together.** In "unpaid orders of Amira", "unpaid" becomes a filter and "Amira" goes to the [search](#search).
- **It says what it left out.** When it knows that part of a description was not applied, a notification names that part.
- **Every answer is checked.** The model writes no SQL. What the table does not offer, or your validation rules do not accept, is discarded.
- **Your records stay home.** The provider gets the definition of the filters. Customers, users and other related records are looked up in your application.
- **It behaves like a person.** The form of the filters shows the result, the table goes back to the first page, and session persistence works.
- **Tested where you use it.** On Filament 4 and 5, Laravel 12 and 13, and PHP 8.3 to 8.6, with mutation testing to check the tests themselves.
- **Any provider of the [Laravel AI SDK](https://laravel.com/docs/ai-sdk)**, with failover from one to the next.

## Contents

- [What sets it apart](#what-sets-it-apart)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Supported filters](#supported-filters)
- [Custom filters](#custom-filters)
- [Search](#search)
- [Customizing the action](#customizing-the-action)
- [Configuration](#configuration)
- [Security](#security)
- [Privacy](#privacy)
- [Costs](#costs)
- [Testing your tables](#testing-your-tables)
- [Troubleshooting](#troubleshooting)
- [Limitations](#limitations)

## Requirements

| | Supported |
|---|---|
| PHP | 8.3 to 8.6 |
| Laravel | 12 (up to PHP 8.5), 13 |
| Filament | 4 (4.17.1 or later, tested up to PHP 8.5), 5 (5.12.1 or later) |
| Laravel AI SDK | 1.3 or later |

## Installation

```bash
composer require pdmfc/filament-ai-filters
```

The Laravel AI SDK comes along. If you do not use it yet, publish its configuration:

```bash
php artisan vendor:publish --provider="Laravel\Ai\AiServiceProvider" --tag=ai-config
```

Then add the key of your provider to `.env`, and its name if it is not the default of `config/ai.php`:

```env
ANTHROPIC_API_KEY=...
AI_FILTERS_PROVIDER=anthropic
```

## Usage

Add the action to a table that has filters:

```php
use Pdmfc\FilamentAiFilters\Actions\AiFilterAction;

public static function table(Table $table): Table
{
    return $table
        ->columns([/* ... */])
        ->filters([/* ... */])
        ->toolbarActions([
            AiFilterAction::make(),
        ]);
}
```

It then sits in the same row as the search. It also works among the `headerActions()` of the table or of a list page, and in any Livewire component with a Filament table. There is no plugin to register in the panel.

The modal has two buttons. **Filter** replaces the current filters, and **Add to current filters** keeps them and adds to them.

Below, from top to bottom:

1. A description with a name in it.
2. Its result. No filter covers customers, so the name went to the search of the table.
3. The filters after "pending or shipped gifts, already paid, including deleted ones, placed between 1 June and 30 November 2026, over 100 euros, from Italy, Spain or France".
4. A description that could only be applied in part.

| Light | Dark |
|---|---|
| ![The action open over a table, in light mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/modal-light.png) | ![The action open over a table, in dark mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/modal-dark.png) |
| ![The table with the filters applied, in light mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/result-light.png) | ![The table with the filters applied, in dark mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/result-dark.png) |
| ![The form of the filters, with each kind of filter filled in, in light mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/form-light.png) | ![The form of the filters, with each kind of filter filled in, in dark mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/form-dark.png) |
| ![A notification saying which part was not applied, in light mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/partial-light.png) | ![A notification saying which part was not applied, in dark mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/partial-dark.png) |

## Supported filters

| Filter | What can be asked |
|---|---|
| `SelectFilter` | One option, or several with `multiple()`. With a relationship too. |
| `TernaryFilter`, `TrashedFilter` | Any of their options |
| `Filter` with its default checkbox or toggle | On |
| Any filter with a `schema()` | See [custom filters](#custom-filters) |
| `QueryBuilder` | See below |

| Constraint of the query builder | What can be asked |
|---|---|
| `TextConstraint` | Contains, starts with, ends with, equals |
| `NumberConstraint` | At least, at most, equal to |
| `DateConstraint` | From, until, on a date, in a month, in a year |
| `BooleanConstraint` | True |
| `SelectConstraint` | Is |
| `RelationshipConstraint` | Is related to, has at least, at most or exactly so many, is empty |
| Any `nullable()` constraint | Is filled |
| Any constraint with [operators of your own](#operators-of-your-own) | Those with one input, or none |

Every one can be negated, and combined with "or". Inside the query builder, an operator is on offer only if the constraint has it, so removing one from a constraint removes it from the model too.

The table can also be sorted, by any sortable column on screen.

## Custom filters

### Filters with a schema

There is nothing to set up. Take the date filter from the documentation of Filament:

```php
Filter::make('created_at')
    ->schema([
        DatePicker::make('created_from'),
        DatePicker::make('created_until'),
    ])
    ->query(function (Builder $query, array $data): Builder {
        return $query
            ->when($data['created_from'], fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($data['created_until'], fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date));
    })
```

"Orders from last month" fills in both dates. Each input is described to the model as "Created at: Created from", so its label should say what it does.

| Input | What can be asked |
|---|---|
| `TextInput`, `Textarea` | A text, or a number if the input is `numeric()` |
| `DatePicker`, `DateTimePicker` | A date, with its time |
| `Select`, `Radio`, `ToggleButtons`, `CheckboxList` | One option, or several where the input takes them. Relationships too. |
| `Toggle`, `Checkbox` | On |

The validation rules of the inputs apply, such as `maxValue()`, `minDate()`, `afterOrEqual()` or `rule()`, even though Filament itself does not run them in filters. Inputs that are hidden, disabled or read-only are left out, and so are those of any other kind.

To keep one input from the model, name it after its filter: `->except(['created_at.created_until'])`.

### Filters with inputs of your own

An input that is not in the table above, from your application or from another plugin, keeps its value in a form that only you know. Describe it with inputs that the model can fill in, and turn their values into the state of the filter:

```php
// The filter keeps a period as a single text, "2026-05-01 - 2026-05-31".
Filter::make('period')->schema([DateRangePicker::make('range')])

AiFilterAction::make()
    ->mapFilter(
        'period',
        schema: [
            DatePicker::make('from'),
            DatePicker::make('until')->afterOrEqual('from'),
        ],
        state: fn (array $data): ?array => $data['from'] && $data['until']
            ? ['range' => "{$data['from']} - {$data['until']}"]
            : null,
    )
```

- The values are validated before they reach the callback. Those that were not asked for are `null`.
- Return `null` to turn down what was asked for. The notification then says that it was not applied.
- The callback takes the same [injected parameters](https://filamentphp.com/docs/5.x/actions/overview#action-utility-injection) as any other of the action, such as `$table` and `$livewire`.

It works for any filter, also to describe one in simpler terms than those of its form. A slider that keeps a list of two numbers, for example:

```php
->mapFilter(
    'price',
    schema: [TextInput::make('min')->numeric(), TextInput::make('max')->numeric()],
    state: fn (array $data): array => ['range' => [$data['min'] ?? 0, $data['max'] ?? 1000]],
)
```

### Operators of your own

[Custom operators](https://filamentphp.com/docs/5.x/tables/filters/query-builder#creating-custom-operators) of the query builder are offered to the model with their labels, as long as they have one input of the kinds above, or none:

```php
NumberConstraint::make('total')->pushOperators([
    Operator::make('aboveAverage')
        ->label(fn (bool $isInverse): string => $isInverse ? 'Below average' : 'Above average')
        ->summary(fn (bool $isInverse): string => $isInverse ? 'Total below average' : 'Total above average')
        ->query(fn (Builder $query, bool $isInverse) => $query->where(
            'total', $isInverse ? '<' : '>=', Order::query()->avg('total'),
        )),
])
```

## Search

A description may have a name or a code that no filter covers, as in "unpaid orders of Amira". If the table is searchable, "Amira" goes to its search, next to the filters.

Only words that the person typed are searched for, never one that the model made up, translated or corrected. As with the filters, **Filter** replaces the current search, and **Add to current filters** keeps it unless there is a new one.

To turn it off, set `AI_FILTERS_SEARCH=false`, or do it in one table:

```php
AiFilterAction::make()->search(false)
```

## Customizing the action

`AiFilterAction` is a Filament action, so labels, icons, colors, visibility and authorization work [as in any other](https://filamentphp.com/docs/5.x/actions/overview). It adds five methods:

```php
AiFilterAction::make()
    // Explain what the filters alone do not say.
    ->context('A "big" order has a total over 1000. "Late" means pending for more than a week.')
    // Keep filters, inputs of a filter or constraints of the query builder from the model.
    ->except(['internal_notes', 'created_at.created_until'])
    // Describe a filter that has inputs of your own. See "Custom filters".
    ->mapFilter('period', schema: [/* ... */], state: fn (array $data): array => [/* ... */])
    // Leave the search of the table alone, or use it whatever the configuration says.
    ->search(false)
    // Use another provider in this table. With several, they are tried in order.
    ->provider(['anthropic', 'openai'])
```

To do the same in every table, call `AiFilterAction::configureUsing()` in a service provider.

Good labels help. The model reads the label of each filter and option, so "Paid" says more than "Flag 2".

## Configuration

```bash
php artisan vendor:publish --tag=filament-ai-filters-config
```

| Key | Environment variable | Default | |
|---|---|---|---|
| `provider` | `AI_FILTERS_PROVIDER` | | Provider from `config/ai.php`, or several separated by commas. Empty for the default one. |
| `model` | `AI_FILTERS_MODEL` | | Model to use. Empty for the default of the provider. Ignored with several providers. |
| `timeout` | `AI_FILTERS_TIMEOUT` | `30` | Seconds each provider has to answer |
| `rate_limit` | `AI_FILTERS_RATE_LIMIT` | `20` | Submissions per minute and IP address, `0` for no limit |
| `max_length` | | `500` | Longest description, in characters |
| `cache_ttl` | `AI_FILTERS_CACHE_TTL` | `600` | Seconds an answer is reused, `0` for never |
| `search` | `AI_FILTERS_SEARCH` | `true` | Whether names and codes that no filter covers go to the search of the table |
| `max_listed_options` | | `50` | Select filters with more options than this do not have them listed in the prompt |

The texts come in English, European Portuguese, Brazilian Portuguese and Spanish. To change them:

```bash
php artisan vendor:publish --tag=filament-ai-filters-translations
```

## Security

The answer of the model is treated as untrusted input, like that of a form:

- **Fields** must be among the filters and inputs that the user can see in the table. Hidden and disabled ones are neither described to the model nor accepted from it.
- **Operators** must be among those of the field.
- **Values** must fit the operator: a real date, a number, an option that exists and is not disabled. In a filter with a `schema()`, the validation rules of its inputs must accept them too.
- **Related records** are looked up through the select field of the filter, so `modifyQueryUsing()` and similar scopes apply. If a name matches several records and the filter takes only one, none is chosen.
- **Searching** is limited to words of the description.
- **Sorting** is limited to the sortable columns on screen.
- **Text written by the model** is never shown. What could not be applied is named with the labels of the table and the words of the description.
- **Rule limits** of the query builder, `maxRules()` and `maxNestingDepth()`, are checked before applying the rules.

What remains goes into the state of the filters, and Filament builds the query from it. The scopes and policies of your table apply as always. As with any filter, they are what decides which records a user may see.

## Privacy

What goes to the provider with each description:

- the description itself, as typed;
- the names, labels and operators of the filters and of their inputs, and the labels of the sortable and searchable columns;
- the options of selects and similar inputs, up to `max_listed_options`. If you load those options from the database with `options()`, they are sent too. Use `relationship()` or `except()` to prevent it;
- your `context()`, the language of the application and the date.

What does not go: the records of the table, the options of relationships, and who the user is. For "my orders" the model answers with a placeholder that the package replaces with the signed-in user.

Descriptions are not logged. Answers are kept in the cache of your application for as long as `cache_ttl` says, and may hold the names or words that were typed. How the provider handles what it receives depends on your agreement with it.

## Costs

Each submission is one request to the model, and repeating a description within `cache_ttl` costs nothing. The size of the request depends on the number of filters and options. As a reference, a table with two filters and a query builder of six constraints takes about 4,400 characters of instructions.

This is a small extraction task, so start with a small and fast model.

## Testing your tables

Fake the agent, and no provider is called:

```php
use Filament\Actions\Testing\TestAction;
use Pdmfc\FilamentAiFilters\Agents\FilterAgent;

use function Pest\Livewire\livewire;

it('filters orders from a description', function () {
    $pending = Order::factory()->create(['status' => 'pending']);
    $shipped = Order::factory()->create(['status' => 'shipped']);

    FilterAgent::fake([json_encode([
        'conditions' => [
            ['field' => 'status', 'operator' => 'is', 'value' => 'pending'],
        ],
    ])]);

    livewire(ListOrders::class)
        ->callAction(TestAction::make('aiFilter')->table(), ['description' => 'pending orders'])
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$shipped]);
});
```

Constraints of the query builder go by the name of the filter and their own, as in `queryBuilder.total`. Their operators are those of Filament, with `.inverse` for the negation: `isMin`, `contains.inverse`. Comparisons also go by the names the model gets: `atLeast`, `atMost`, `moreThan` and `lessThan` for numbers, `onOrAfter`, `onOrBefore`, `after` and `before` for dates.

The inputs of a filter with a `schema()` go by the name of the filter and their own, as in `created_at.created_from`, with the operator `is`. The search is a key next to `conditions`: `'search' => 'Amira'`.

## Troubleshooting

**"The description could not be read".** The provider failed or did not answer with JSON. The exception is reported to your log. The usual causes are a missing key, a wrong model name or a short `timeout`.

**Part of the description was not applied.** The notification says which part. Either no filter covers it, or a value was not found. A name that matches several records needs to be more specific when the filter takes only one.

**A description is misread.** Improve the labels, add a `context()`, or try a more capable model. While you do, set `AI_FILTERS_CACHE_TTL=0`.

**To see what is sent and received,** listen to the [events of the Laravel AI SDK](https://laravel.com/docs/ai-sdk#events), such as `Laravel\Ai\Events\AgentPrompted`.

## Limitations

- Inputs of other kinds, such as `TagsInput`, `Slider` or those inside a `Repeater`, need [`mapFilter()`](#filters-with-inputs-of-your-own). So do inputs whose options or visibility depend on another input of the same description, as cities on a country.
- Operators of your own with several inputs are not offered to the model.
- A toggle can be turned on, but "paid" cannot be asked of a filter that only has "unpaid". It is reported as not applied.
- "Or" works only among constraints of the same query builder, or among the options of one filter with `multiple()`.
- **Filter** clears the filters that the model can read as a whole, including the inputs and constraints left out with `except()`.
- Models make mistakes. The checks guarantee that filters are valid, not that they are what the user meant, which is why the result can always be reviewed.

## Changelog

See [CHANGELOG.md](https://github.com/pdmfc/filament-ai-filters/blob/main/CHANGELOG.md).

## Contributing

See [CONTRIBUTING.md](https://github.com/pdmfc/filament-ai-filters/blob/main/CONTRIBUTING.md). For vulnerabilities, see [SECURITY.md](https://github.com/pdmfc/filament-ai-filters/blob/main/SECURITY.md).

## Credits

Made at [PDM](https://pdmfc.com) by [João Mendonça](https://github.com/HenriqueSPin), [Cristian Zacca](https://github.com/criszacca) and Gustavo Caiano.

## License

MIT. See [LICENSE.md](https://github.com/pdmfc/filament-ai-filters/blob/main/LICENSE.md).
