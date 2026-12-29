# Changelog

Notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/).

## Unreleased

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
