<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use DateTimeImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\QueryBuilder\Constraints\DateConstraint;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Pdmfc\FilamentAiFilters\Enums\Operand;

/**
 * Turns the values that the model answers with into those that the filters keep.
 *
 * @throws ConditionException when a value does not fit
 */
final readonly class ValueReader
{
    private const array DATE_FORMATS = ['Y-m-d'];

    private const array DATE_TIME_FORMATS = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d'];

    /**
     * Create a new value reader.
     */
    public function __construct(
        private Description $description,
        private InputValidator $validator = new InputValidator,
    ) {}

    /**
     * Get the value of an input, in the form in which the input itself keeps it.
     */
    public function forInput(Field $field, Operand $operand, mixed $value): mixed
    {
        return match ($operand) {
            Operand::Boolean => $this->boolean($field, $value),
            Operand::Choice => $this->choice($field, $value),
            Operand::Date => $this->moment($field, $value, self::DATE_FORMATS),
            Operand::DateTime => $this->moment($field, $value, self::DATE_TIME_FORMATS),
            Operand::None => true,
            Operand::Number => $this->numericInput($field, $value),
            Operand::Text => $this->text($field, $value),
            default => throw new ConditionException($field->label),
        };
    }

    /**
     * Get the settings of an operator of the query builder.
     *
     * @return array<string, mixed>
     */
    public function forOperator(Field $field, string $operator, Operand $operand, mixed $value): array
    {
        if (isset($field->customOperators[$operator])) {
            return $this->customSettings($field->customOperators[$operator], $operand, $value);
        }

        return match ($operand) {
            Operand::Choice => [$field->path => $this->choice($field, $value)],
            Operand::Count => ['count' => $this->integer($field, $value, 1, PHP_INT_MAX)],
            Operand::Date => $this->dateSettings($field, $operator, $value),
            Operand::Month => ['month' => $this->integer($field, $value, 1, 12)],
            Operand::None => [],
            Operand::Number => ['number' => $this->number($field, $value)],
            Operand::Text => ['text' => $this->text($field, $value)],
            Operand::Year => ['year' => $this->integer($field, $value, 1, 9999)],
            default => throw new ConditionException($field->label),
        };
    }

    /**
     * Get a value that must be true or false.
     */
    private function boolean(Field $field, mixed $value): bool
    {
        $boolean = is_scalar($value) && $value !== ''
            ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        return $boolean ?? $this->reject($field, $value);
    }

    /**
     * Get a value that must be among the options of the input.
     *
     * @return array<int, string>|string
     */
    private function choice(Field $field, mixed $value): array|string
    {
        $matcher = OptionMatcher::for($field->input) ?? $this->reject($field, $value);

        $choices = collect(is_array($value) ? $value : [$value])
            ->flatMap(function (mixed $choice) use ($field, $matcher): array {
                $keys = is_scalar($choice) && ! is_bool($choice) ? $this->optionKeys($field, $matcher, (string) $choice) : [];

                return $keys === [] ? $this->reject($field, $choice) : $keys;
            })
            ->unique()
            ->values()
            ->all();

        // More than one match for a field that holds one value is a doubt, not an answer.
        if ($choices === [] || (count($choices) > 1 && ! $matcher->isMultiple())) {
            $this->reject($field, $value);
        }

        return $matcher->isMultiple() ? $choices : $choices[0];
    }

    /**
     * Get the key of the signed-in user, when they are among the records on offer.
     *
     * @return array<int, string>
     */
    private function currentUser(Field $field): array
    {
        $key = Auth::id();

        if (! $field->pointsToUsers() || $field->relatedQuery?->clone()->whereKey($key)->exists() !== true) {
            return [];
        }

        return [(string) $key];
    }

    /**
     * Get the settings of a custom operator, whose input has rules of its own.
     *
     * @return array<string, mixed>
     */
    private function customSettings(Field $field, Operand $operand, mixed $value): array
    {
        $values = [$field->path => $this->forInput($field, $operand, $value)];

        if ($field->input !== null && $this->validator->invalid($field->key, [$field->path => $field->input], $values) !== []) {
            $this->reject($field, $value);
        }

        [$name, $path] = array_pad(explode('.', $field->path, 2), 2, null);

        return [$name => $path === null ? $values[$field->path] : Arr::undot([$path => $values[$field->path]])];
    }

    /**
     * Get a value that must be a date.
     *
     * @param  array<int, string>  $formats
     */
    private function date(Field $field, mixed $value, array $formats): DateTimeImmutable
    {
        $text = is_string($value) ? $value : '';

        foreach ($formats as $format) {
            $date = date_create_immutable_from_format("!{$format}", $text);

            // Comparing back rejects dates such as 31 February, which PHP would turn into 3 March.
            if ($date !== false && $date->format($format) === $text) {
                return $date;
            }
        }

        $this->reject($field, $value);
    }

    /**
     * Get the settings of an operator that compares with a date.
     *
     * @return array<string, string>
     */
    private function dateSettings(Field $field, string $operator, mixed $value): array
    {
        $date = $this->date($field, $value, self::DATE_FORMATS)->format('Y-m-d');

        if (str_starts_with($operator, 'isDate')) {
            return ['date' => $date];
        }

        // When times are compared, "until the 5th" would otherwise stop at the first second of the 5th.
        if ($field->constraint instanceof DateConstraint && $field->constraint->hasTime()) {
            $date .= str_starts_with($operator, 'isBefore') ? ' 23:59:59' : ' 00:00:00';
        }

        return ['mode' => 'absolute', 'date' => $date];
    }

    /**
     * Get a value that must be an integer within these limits.
     */
    private function integer(Field $field, mixed $value, int $min, int $max): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return is_int($integer) ? $integer : $this->reject($field, $value);
    }

    /**
     * Get a value that must be a date, in the format of the input.
     *
     * @param  array<int, string>  $formats
     */
    private function moment(Field $field, mixed $value, array $formats): string
    {
        $date = $this->date($field, $value, $formats);

        return $date->format($field->input instanceof DateTimePicker ? $field->input->getInternalFormat() : $formats[0]);
    }

    /**
     * Get a value that must be a number.
     */
    private function number(Field $field, mixed $value): float|int
    {
        if ($field->constraint instanceof NumberConstraint && $field->constraint->isInteger()) {
            return $this->integer($field, $value, PHP_INT_MIN, PHP_INT_MAX);
        }

        if (! is_numeric($value) || ! is_finite((float) $value)) {
            $this->reject($field, $value);
        }

        return $value + 0;
    }

    /**
     * Get a value that must be a number, as text if that is how the input keeps it.
     */
    private function numericInput(Field $field, mixed $value): float|int|string
    {
        $number = $this->number($field, $value);

        return $field->input instanceof TextInput && ! $field->input->isNumeric() ? (string) $number : $number;
    }

    /**
     * Get the keys of the options that a choice of the model stands for.
     *
     * @return array<int, string>
     */
    private function optionKeys(Field $field, OptionMatcher $matcher, string $choice): array
    {
        if ($choice === FilterCompiler::CURRENT_USER) {
            return $this->currentUser($field);
        }

        return array_key_exists($choice, $field->listedOptions) ? [$choice] : $matcher->match($choice);
    }

    /**
     * Refuse a value, naming it as the person did.
     */
    private function reject(Field $field, mixed $value): never
    {
        throw new ConditionException($this->description->nameValue($field, $value));
    }

    /**
     * Get a value that must be a text.
     */
    private function text(Field $field, mixed $value): string
    {
        $text = is_scalar($value) && ! is_bool($value) ? trim((string) $value) : '';

        return $text === '' ? $this->reject($field, $value) : $text;
    }
}
