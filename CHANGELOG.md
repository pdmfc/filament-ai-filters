# Changelog

Notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/).

## Unreleased

## 1.0.0 - 2026-12-29

### Added

- `AiFilterAction`, which fills in the filters of a table from a description in plain language.
- Support for every built-in constraint of the query builder, with alternatives ("or") and negation, and for select, ternary, trashed and toggle filters.
- Sorting by the sortable columns on screen.
- Validation of every field, operator and value that the model answers with, and a notification of what could not be applied.
- Matching of related records inside the application, without sending them to the AI provider.
- Texts in English, European Portuguese, Brazilian Portuguese and Spanish.
