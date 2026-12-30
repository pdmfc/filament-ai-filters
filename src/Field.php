<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Closure;
use Filament\Forms\Components\Field as FormField;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Pdmfc\FilamentAiFilters\Enums\Operand;

/**
 * Something the model may filter by: an input of a filter, or a constraint of its query builder.
 */
final readonly class Field
{
    /**
     * Create a new field.
     *
     * @param  string  $key  the name by which the model refers to the field
     * @param  array<string, Operand>  $operators  the operators the model may use, by name
     * @param  FormField|null  $input  the input in which a person would enter the value
     * @param  string  $path  where that input keeps its value, within the state of the filter
     * @param  Builder<covariant Model>|null  $relatedQuery  the records that the input offers
     * @param  array<array-key, string>  $listedOptions  the options the model gets to see
     * @param  array<string, self>  $customOperators  the value that each custom operator takes, by operator name
     * @param  array<string, string>  $operatorLabels  the labels of the custom operators, by operator name
     * @param  (Closure(array<mixed>): array<string, mixed>)|null  $stateUsing  turns the values of all the inputs into the state of the filter
     */
    public function __construct(
        public string $key,
        public string $label,
        public BaseFilter $filter,
        public array $operators,
        public ?Constraint $constraint = null,
        public ?FormField $input = null,
        public string $path = '',
        public ?Builder $relatedQuery = null,
        public array $listedOptions = [],
        public array $customOperators = [],
        public array $operatorLabels = [],
        public ?Closure $stateUsing = null,
    ) {}

    /**
     * Determine if the field takes several values, meaning any of them.
     */
    public function acceptsMany(): bool
    {
        return OptionMatcher::for($this->input)?->isMultiple() ?? false;
    }

    /**
     * Determine if "mine" and "assigned to me" mean something for this field.
     */
    public function pointsToUsers(): bool
    {
        $user = Auth::user();

        return $user instanceof Model && $this->relatedQuery?->getModel() instanceof $user;
    }
}
