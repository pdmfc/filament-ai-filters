<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * What the person typed, and how to name the parts of it that cannot be applied.
 *
 * A name is always a label of the table or words of the person, never text that the model
 * wrote, which would let anyone have it answer something else in the notification.
 */
final readonly class Description
{
    /**
     * Create a new description.
     */
    public function __construct(private string $text) {}

    /**
     * Determine if the person typed this, whatever the case and the spacing.
     */
    public function contains(string $text): bool
    {
        return Str::contains(Str::squish($this->text), Str::squish($text), ignoreCase: true);
    }

    /**
     * Get the name of a part of the description.
     */
    public function name(mixed $part): string
    {
        if (! is_string($part) || trim($part) === '') {
            return '';
        }

        return $this->contains($part)
            ? Str::limit(Str::squish($part), 60)
            : __('filament-ai-filters::action.unnamed');
    }

    /**
     * Get the name of a value that a field does not accept.
     */
    public function nameValue(Field $field, mixed $value): string
    {
        $value = collect(is_array($value) ? Arr::flatten($value) : [$value])
            ->filter(fn (mixed $part): bool => is_scalar($part) && ! is_bool($part) && $this->contains((string) $part))
            ->implode(', ');

        return Str::limit($value === '' ? $field->label : "{$field->label}: {$value}", 60);
    }
}
