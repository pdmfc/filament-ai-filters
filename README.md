<img src="https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/cover.jpg" alt="AI Filters: describe the records, get the filters" class="filament-hidden">

# AI Filters for Filament

[![Latest version](https://img.shields.io/packagist/v/pdmfc/filament-ai-filters.svg)](https://packagist.org/packages/pdmfc/filament-ai-filters)
[![Tests](https://github.com/pdmfc/filament-ai-filters/actions/workflows/tests.yml/badge.svg)](https://github.com/pdmfc/filament-ai-filters/actions/workflows/tests.yml)
[![License](https://img.shields.io/packagist/l/pdmfc/filament-ai-filters.svg)](https://github.com/pdmfc/filament-ai-filters/blob/main/LICENSE.md)

Your users type "unpaid orders over 500 from last month, most recent first" and the filters of the table fill themselves in.

They are the filters you already have. The model picks among them, the package checks every pick against the table, and Filament runs the query. The user sees the result as ordinary filters, to review, change or remove.

![The filters of a table being filled in from a description](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/demo.gif)

[![Watch the 43-second video: 17 clicks, or one sentence](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/video.jpg)](https://youtu.be/mTxhPJ0E2aQ)

- **No SQL from the model.** It answers with field names, operators and values. Whatever the table does not offer is discarded.
- **Honest about what it left out.** When part of a description cannot be applied, a notification says which part.
- **Your records stay home.** The provider gets the definition of the filters. Customers, users and other related records are looked up in your application.
- **Query builder included.** Every built-in constraint, with "or" and negation, as well as select, ternary, trashed and toggle filters.
- **Any provider of the [Laravel AI SDK](https://laravel.com/docs/ai-sdk)**, with failover from one to the next.

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Supported filters](#supported-filters)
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
| Filament | 5.12.1 or later |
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

| Light | Dark |
|---|---|
| ![The action open over a table, in light mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/modal-light.png) | ![The action open over a table, in dark mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/modal-dark.png) |
| ![The table with the filters applied, in light mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/result-light.png) | ![The table with the filters applied, in dark mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/result-dark.png) |
| ![A notification saying which part was not applied, in light mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/partial-light.png) | ![A notification saying which part was not applied, in dark mode](https://raw.githubusercontent.com/pdmfc/filament-ai-filters/main/art/partial-dark.png) |

## Supported filters

| Filter | What can be asked |
|---|---|
| `SelectFilter` | One option, or several with `multiple()`. With a relationship too. |
| `TernaryFilter`, `TrashedFilter` | Any of their options |
| `Filter` with its default checkbox or toggle | On |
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

Every one can be negated, and combined with "or". Inside the query builder, an operator is on offer only if the constraint has it, so removing one from a constraint removes it from the model too.

The table can also be sorted, by any sortable column on screen.

## Customizing the action

`AiFilterAction` is a Filament action, so labels, icons, colors, visibility and authorization work [as in any other](https://filamentphp.com/docs/5.x/actions/overview). It adds three methods:

```php
AiFilterAction::make()
    // Explain what the filters alone do not say.
    ->context('A "big" order has a total over 1000. "Late" means pending for more than a week.')
    // Keep filters, or constraints of the query builder, from the model.
    ->except(['internal_notes'])
    // Use another provider in this table. With several, they are tried in order.
    ->provider(['anthropic', 'openai'])
```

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
| `max_listed_options` | | `50` | Select filters with more options than this do not have them listed in the prompt |

The texts come in English, European Portuguese, Brazilian Portuguese and Spanish. To change them:

```bash
php artisan vendor:publish --tag=filament-ai-filters-translations
```

## Security

The answer of the model is treated as untrusted input, like that of a form:

- **Fields** must be among the filters that the user can see in the table. Hidden filters are neither described to the model nor accepted from it.
- **Operators** must be among those of the field.
- **Values** must fit the operator: a real date, a number, an option that exists and is not disabled.
- **Related records** are looked up through the select field of the filter, so `modifyQueryUsing()` and similar scopes apply. If a name matches several records and the filter takes only one, none is chosen.
- **Sorting** is limited to the sortable columns on screen.
- **Text written by the model** is never shown. What could not be applied is named with the labels of the table and the words of the description.
- **Rule limits** of the query builder, `maxRules()` and `maxNestingDepth()`, are checked before applying the rules.

What remains goes into the state of the filters, and Filament builds the query from it. The scopes and policies of your table apply as always. As with any filter, they are what decides which records a user may see.

## Privacy

What goes to the provider with each description:

- the description itself, as typed;
- the names, labels and operators of the filters, and the names and labels of the sortable columns;
- the options of select filters, up to `max_listed_options`. If you load those options from the database with `options()`, they are sent too. Use `relationship()` or `except()` to prevent it;
- your `context()`, the language of the application and the date.

What does not go: the records of the table, the options of relationships, and who the user is. For "my orders" the model answers with a placeholder that the package replaces with the signed-in user.

Descriptions are not logged. Answers are kept in the cache of your application for as long as `cache_ttl` says, and may hold the names or words that were typed. How the provider handles what it receives depends on your agreement with it.

## Costs

Each submission is one request to the model, and repeating a description within `cache_ttl` costs nothing. The size of the request depends on the number of filters and options. As a reference, a table with two filters and a query builder of six constraints takes about 3,700 characters of instructions.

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

## Troubleshooting

**"The description could not be read".** The provider failed or did not answer with JSON. The exception is reported to your log. The usual causes are a missing key, a wrong model name or a short `timeout`.

**Part of the description was not applied.** The notification says which part. Either no filter covers it, or a value was not found. A name that matches several records needs to be more specific when the filter takes only one.

**A description is misread.** Improve the labels, add a `context()`, or try a more capable model. While you do, set `AI_FILTERS_CACHE_TTL=0`.

**To see what is sent and received,** listen to the [events of the Laravel AI SDK](https://laravel.com/docs/ai-sdk#events), such as `Laravel\Ai\Events\AgentPrompted`.

## Limitations

- Filters with a `schema()` of their own are not supported, since their fields can mean anything. They keep their state when the action runs. Consider a constraint of the query builder instead.
- Your own operators for the query builder are not offered to the model.
- "Or" works only among constraints of the same query builder, or among the options of one filter with `multiple()`.
- **Filter** clears the whole query builder, including rules on constraints left out with `except()`.
- Models make mistakes. The checks guarantee that filters are valid, not that they are what the user meant, which is why the result can always be reviewed.

## Changelog

See [CHANGELOG.md](https://github.com/pdmfc/filament-ai-filters/blob/main/CHANGELOG.md).

## Contributing

See [CONTRIBUTING.md](https://github.com/pdmfc/filament-ai-filters/blob/main/CONTRIBUTING.md). For vulnerabilities, see [SECURITY.md](https://github.com/pdmfc/filament-ai-filters/blob/main/SECURITY.md).

## Credits

Made at [PDM](https://pdmfc.com) by João Mendonça, [Cristian Zacca](https://github.com/criszacca) and Gustavo Caiano.

## License

MIT. See [LICENSE.md](https://github.com/pdmfc/filament-ai-filters/blob/main/LICENSE.md).
