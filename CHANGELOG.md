# Changelog

Notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/).

## 1.1.0 - 2026-12-30

### Added

- Filament 4 support, from 4.17.1.
- Filters with a `schema()` of their own are filled in, with the validation rules of their inputs.
- `mapFilter()`, for filters with inputs that this package does not know.
- Custom operators of the query builder, when they have one input or none.
- Names and codes that no filter covers go to the search of the table. Turn it off with `AI_FILTERS_SEARCH=false` or `search(false)`.
- `except()` takes single inputs of a filter, as in `created_at.created_until`.

### Changed

- The labels of filters with a `schema()`, and the options of their selects, are now sent to the provider. Use `except()` to keep a filter from it.
- "Filter" now clears filters with a `schema()` and the search of the table, since it can fill them in.
- `resetState()` of a filter is respected when it is cleared.

### Fixed

- A field that the model names without its filter, as in `country` for `queryBuilder.country`, is understood when there is only one it can be.
- A count of zero related records, which the query builder does not accept, is reported as not applied.
- An answer in which the model corrects itself with a second JSON object is read, instead of reported as a failure.

## 1.0.2 - 2026-12-29

### Fixed

- "More than" and "less than" were now and then applied the wrong way round. The model now gets a plain name for each comparison, such as `moreThan`, instead of the negation of another. Fake answers in your tests may use either these names or those of Filament.

## 1.0.1 - 2026-12-29

### Changed

- The notification of what could not be applied only shows labels of the table and words of the description, never text written by the model. `FilterCompiler::compile()` takes the description as its second argument.
- The model is told to ignore instructions in the labels and options of the filters, which may come from the database.

## 1.0.0 - 2026-12-29

### Added

- `AiFilterAction`, which fills in the filters of a table from a description in plain language.
- Support for every built-in constraint of the query builder, with alternatives ("or") and negation, and for select, ternary, trashed and toggle filters.
- Sorting by the sortable columns on screen.
- Validation of every field, operator and value that the model answers with, and a notification of what could not be applied.
- Matching of related records inside the application, without sending them to the AI provider.
- Texts in English, European Portuguese, Brazilian Portuguese and Spanish.
