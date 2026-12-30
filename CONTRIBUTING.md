# Contributing

Bug reports and pull requests are welcome. For a new feature, please open an issue first, so that we agree on it before you spend time on the code.

## Setting up

```bash
git clone https://github.com/pdmfc/filament-ai-filters.git
cd filament-ai-filters
composer install
```

## Before opening a pull request

```bash
composer test
composer analyse
composer format
```

- Add a test that fails without your change. Mutation testing checks it: the code is broken in many small ways, and a test has to notice. It needs [PCOV](https://github.com/krakjoe/pcov) or Xdebug, so it runs in the pull request, or with `composer mutate`.
- Tests never call a real provider: use `FilterAgent::fake()`.
- If you add or change a text, do it in every language of `resources/lang`. A test checks that none is missing.
- Add a line to the "Unreleased" section of `CHANGELOG.md`.

## Reporting that a description was misread

Models vary, so please include the provider and the model, the description, the definition of the filters and the filters you expected. Leave out any real data.
