<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Enums;

use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\QueryBuilder\Constraints\BooleanConstraint\Operators\IsTrueOperator;
use Filament\QueryBuilder\Constraints\DateConstraint\Operators\IsAfterOperator;
use Filament\QueryBuilder\Constraints\DateConstraint\Operators\IsBeforeOperator;
use Filament\QueryBuilder\Constraints\DateConstraint\Operators\IsDateOperator;
use Filament\QueryBuilder\Constraints\DateConstraint\Operators\IsMonthOperator;
use Filament\QueryBuilder\Constraints\DateConstraint\Operators\IsYearOperator;
use Filament\QueryBuilder\Constraints\NumberConstraint\Operators as NumberOperators;
use Filament\QueryBuilder\Constraints\Operators\IsFilledOperator;
use Filament\QueryBuilder\Constraints\Operators\Operator;
use Filament\QueryBuilder\Constraints\RelationshipConstraint\Operators as RelationshipOperators;
use Filament\QueryBuilder\Constraints\SelectConstraint\Operators\IsOperator;
use Filament\QueryBuilder\Constraints\TextConstraint\Operators as TextOperators;
use Pdmfc\FilamentAiFilters\OptionMatcher;

/**
 * The kind of value that an operator compares with, or that an input takes.
 */
enum Operand: string
{
    case Boolean = 'boolean';
    case Choice = 'choice';
    case Count = 'count';
    case Date = 'date';
    case DateTime = 'datetime';
    case Month = 'month';
    case None = 'none';
    case Number = 'number';
    case Text = 'text';
    case Year = 'year';

    /**
     * Get the kind of value that an input takes.
     *
     * There is no safe way to fill in an input of any other kind, so it is not offered to the model.
     */
    public static function tryFromInput(FormField $input): ?self
    {
        return match (true) {
            OptionMatcher::for($input) !== null => self::Choice,
            $input instanceof Checkbox, $input instanceof Toggle => self::Boolean,
            $input instanceof DateTimePicker && ! $input->hasDate() => null,
            $input instanceof DateTimePicker => $input->hasTime() ? self::DateTime : self::Date,
            $input instanceof TextInput => $input->getType() === 'number' ? self::Number : self::Text,
            $input instanceof Textarea => self::Text,
            default => null,
        };
    }

    /**
     * Get the kind of value that a built-in operator of the query builder compares with.
     */
    public static function tryFromOperator(Operator $operator): ?self
    {
        return match (true) {
            $operator instanceof IsFilledOperator,
            $operator instanceof IsTrueOperator,
            $operator instanceof RelationshipOperators\IsEmptyOperator => self::None,
            $operator instanceof TextOperators\ContainsOperator,
            $operator instanceof TextOperators\EndsWithOperator,
            $operator instanceof TextOperators\EqualsOperator,
            $operator instanceof TextOperators\StartsWithOperator => self::Text,
            $operator instanceof NumberOperators\EqualsOperator,
            $operator instanceof NumberOperators\IsMaxOperator,
            $operator instanceof NumberOperators\IsMinOperator => self::Number,
            $operator instanceof RelationshipOperators\EqualsOperator,
            $operator instanceof RelationshipOperators\HasMaxOperator,
            $operator instanceof RelationshipOperators\HasMinOperator => self::Count,
            $operator instanceof IsAfterOperator,
            $operator instanceof IsBeforeOperator,
            $operator instanceof IsDateOperator => self::Date,
            $operator instanceof IsMonthOperator => self::Month,
            $operator instanceof IsYearOperator => self::Year,
            $operator instanceof IsOperator,
            $operator instanceof RelationshipOperators\IsRelatedToOperator => self::Choice,
            default => null,
        };
    }
}
