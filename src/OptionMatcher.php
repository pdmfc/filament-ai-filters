<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\Forms\Components\Select;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/**
 * Finds the options of a select field that a text refers to.
 *
 * It only reaches what a person could pick in that same field: the options it shows,
 * or the results of its search, with whatever scope the application gave them.
 */
final readonly class OptionMatcher
{
    public function __construct(private Select $select) {}

    /**
     * The keys of the options with exactly this label or, failing that, of those containing it.
     *
     * @return array<int, string>
     */
    public function match(string $text): array
    {
        $text = $this->normalize($text);

        if ($text === '') {
            return [];
        }

        $options = $this->options() + $this->selectable($this->select->getSearchResults($text));

        $exact = $this->keysWhere($options, fn (string $label): bool => $label === $text);

        return $exact === []
            ? $this->keysWhere($options, fn (string $label): bool => str_contains($label, $text))
            : $exact;
    }

    /**
     * @return array<array-key, string>
     */
    public function options(): array
    {
        return $this->selectable($this->select->getOptions());
    }

    /**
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

    private function normalize(string $text): string
    {
        return Str::lower(Str::squish($text));
    }

    /**
     * Flattens groups of options and drops the disabled ones.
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

            if (is_scalar($label) && ! $this->select->isOptionDisabled($key, (string) $label)) {
                $selectable[$key] = html_entity_decode(strip_tags((string) $label));
            }
        }

        return $selectable;
    }
}
