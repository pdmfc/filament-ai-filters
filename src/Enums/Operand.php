<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Enums;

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

/**
 * The kind of value an operator compares with.
 */
enum Operand: string
{
    case Choice = 'choice';
    case Count = 'count';
    case Date = 'date';
    case Month = 'month';
    case None = 'none';
    case Number = 'number';
    case Text = 'text';
    case Year = 'year';

    /**
     * Operators this package does not know, such as your own, are not offered to the model.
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
