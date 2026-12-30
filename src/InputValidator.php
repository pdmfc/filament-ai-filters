<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Select;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Checks values against the validation rules of the inputs they are meant for.
 */
final class InputValidator
{
    /**
     * Get the paths of the values to refuse.
     *
     * Refusing one may leave another without support, such as a city whose country is gone,
     * so they are checked again until what is left holds together.
     *
     * @param  string  $name  where the page keeps the state, within that of all the filters
     * @param  array<string, FormField>  $inputs  by path
     * @param  array<string, mixed>  $values  by path
     * @param  array<mixed>  $state  the state of the filter that the values are to be added to
     * @return array<int, string>
     */
    public function invalid(string $name, array $inputs, array $values, array $state = []): array
    {
        $livewire = Arr::first($inputs)?->getLivewire();

        if ($livewire === null || ! property_exists($livewire, FilterForm::STATE_PATH)) {
            return [];
        }

        $original = $livewire->tableFilters;
        $accepted = $values;

        try {
            do {
                $refused = $this->refused($livewire, $name, $inputs, $accepted, $state);
                $accepted = array_diff_key($accepted, array_flip($refused));
            } while ($refused !== [] && $accepted !== []);
        } finally {
            $livewire->tableFilters = $original;
        }

        return array_keys(array_diff_key($values, $accepted));
    }

    /**
     * Determine if a rule compares with another input that is not filled in.
     *
     * @param  array<mixed>  $data
     */
    private function comparesWithBlank(mixed $rule, array $data): bool
    {
        $path = is_string($rule) ? Str::after($rule, ':') : '';

        return str_starts_with($path, FilterForm::STATE_PATH.'.') && blank(Arr::get($data, $path));
    }

    /**
     * Put a state on the page and get the paths of the inputs whose rules it breaks.
     *
     * Rules may read the state of the page, as the options of a select do, so it has to be there.
     *
     * @param  array<string, FormField>  $inputs
     * @param  array<mixed>  $state
     * @return array<int, string>
     */
    private function failing(Component $livewire, string $name, array $inputs, array $state): array
    {
        if (! property_exists($livewire, FilterForm::STATE_PATH)) {
            return [];
        }

        $filters = is_array($livewire->tableFilters) ? $livewire->tableFilters : [];

        Arr::set($filters, $name, $state);

        $livewire->tableFilters = $filters;
        $data = [FilterForm::STATE_PATH => $filters];

        $filled = array_filter($inputs, fn (FormField $input): bool => filled(Arr::get($data, (string) $input->getStatePath())) && $input->isVisible());
        $errors = Validator::make($data, $this->rules($filled, $data))->errors();

        return collect($filled)
            ->filter(fn (FormField $input): bool => $errors->hasAny([(string) $input->getStatePath(), "{$input->getStatePath()}.*"]))
            ->keys()
            ->all();
    }

    /**
     * Get the paths of the values to refuse, going through them once.
     *
     * @param  array<string, FormField>  $inputs
     * @param  array<string, mixed>  $values
     * @param  array<mixed>  $state
     * @return array<int, string>
     */
    private function refused(Component $livewire, string $name, array $inputs, array $values, array $state): array
    {
        $alreadyFailing = $this->failing($livewire, $name, $inputs, $state);

        foreach ($values as $path => $value) {
            Arr::set($state, $path, $value);
        }

        $failing = $this->failing($livewire, $name, $inputs, $state);

        // The state is on the page now, so this is about what the person is going to see.
        $locked = array_filter($values, fn (string $path): bool => ! FilterForm::isEditable($inputs[$path]), ARRAY_FILTER_USE_KEY);
        $refused = array_keys(array_intersect_key($values, array_flip($failing)) + $locked);

        // A value that breaks one that was already there gives way to it.
        return $refused === [] && array_diff($failing, $alreadyFailing) !== [] ? array_keys($values) : $refused;
    }

    /**
     * Get the rules of the inputs, by state path.
     *
     * @param  array<string, FormField>  $inputs
     * @param  array<mixed>  $data
     * @return array<string, array<mixed>>
     */
    private function rules(array $inputs, array $data): array
    {
        $rules = [];

        foreach ($inputs as $input) {
            // What a search found was found there and then. No list of options has it, to check it against.
            if ($input instanceof Select && ! $input->hasRelationship() && $input->hasDynamicSearchResults() && $input->getOptions() === []) {
                $found = Arr::wrap(Arr::get($data, (string) $input->getStatePath()));
                $input = (clone $input)->in(array_filter($found, is_scalar(...)));
            }

            $input->dehydrateValidationRules($rules);
        }

        return array_map(
            fn (array $rules): array => array_filter($rules, fn (mixed $rule): bool => ! $this->comparesWithBlank($rule, $data)),
            $rules,
        );
    }
}
