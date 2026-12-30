<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/**
 * Finds the options of an input that a text refers to.
 *
 * It only reaches what a person could pick in that same input: the options it shows,
 * or the results of its search, with whatever scope the application gave them.
 */
final readonly class OptionMatcher
{
    /**
     * Create a new option matcher.
     */
    private function __construct(private CheckboxList|Radio|Select|ToggleButtons $input) {}

    /**
     * Create a matcher for an input, unless it is of a kind that has no options.
     */
    public static function for(?FormField $input): ?self
    {
        return match (true) {
            $input instanceof CheckboxList,
            $input instanceof Radio,
            $input instanceof Select,
            $input instanceof ToggleButtons => new self($input),
            default => null,
        };
    }

    /**
     * Determine if the options are records of a relationship.
     */
    public function hasRelationship(): bool
    {
        return match (true) {
            $this->input instanceof CheckboxList => $this->input->getRelationship() !== null,
            $this->input instanceof Select => $this->input->hasRelationship(),
            default => false,
        };
    }

    /**
     * Determine if the input takes several options.
     */
    public function isMultiple(): bool
    {
        return match (true) {
            $this->input instanceof CheckboxList => true,
            $this->input instanceof Radio => false,
            default => $this->input->isMultiple(),
        };
    }

    /**
     * Get the keys of the options with exactly this label or, failing that, of those containing it.
     *
     * @return array<int, string>
     */
    public function match(string $text): array
    {
        $text = $this->normalize($text);

        if ($text === '') {
            return [];
        }

        $options = $this->options();

        if ($this->input instanceof Select) {
            $options += $this->selectable($this->input->getSearchResults($text));
        }

        $exact = $this->keysWhere($options, fn (string $label): bool => $label === $text);

        return $exact === []
            ? $this->keysWhere($options, fn (string $label): bool => str_contains($label, $text))
            : $exact;
    }

    /**
     * Get the labels of the options that can be picked, by key.
     *
     * @return array<array-key, string>
     */
    public function options(): array
    {
        return $this->selectable($this->input->getOptions());
    }

    /**
     * Get the keys of the options whose label passes the test.
     *
     * @param  array<array-key, string>  $options
     * @param  callable(string): bool  $matches
     * @return array<int, string>
     */
    private function keysWhere(array $options, callable $matches): array
    {
        return collect($options)
            ->filter(fn (string $label): bool => $matches($this->normalize($label)))
            ->keys()
            ->map(fn (int|string $key): string => (string) $key)
            ->all();
    }

    /**
     * Leave case and spacing out of the comparison.
     */
    private function normalize(string $text): string
    {
        return Str::lower(Str::squish($text));
    }

    /**
     * Flatten the groups of options and drop the disabled ones.
     *
     * @param  array<mixed>  $options
     * @return array<array-key, string>
     */
    private function selectable(array $options): array
    {
        $selectable = [];

        foreach ($options as $key => $label) {
            if (is_array($label)) {
                $selectable += $this->selectable($label);

                continue;
            }

            $label = $label instanceof Htmlable ? $label->toHtml() : $label;

            if (is_scalar($label) && ! $this->input->isOptionDisabled($key, (string) $label)) {
                $selectable[$key] = html_entity_decode(strip_tags((string) $label));
            }
        }

        return $selectable;
    }
}
