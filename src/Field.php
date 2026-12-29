<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\Forms\Components\Select;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Pdmfc\FilamentAiFilters\Enums\Operand;

/**
 * Something the model may filter by: a filter of the table, or one constraint of its query builder.
 */
final readonly class Field
{
    /**
     * @param  string  $key  the name by which the model refers to the field
     * @param  array<string, Operand>  $operators  the operators the model may use, by name
     * @param  Select|null  $select  the control in which a person would pick the value
     * @param  Builder<covariant Model>|null  $relatedQuery  the records that control offers
     * @param  array<array-key, string>  $listedOptions  the options the model gets to see
     */
    public function __construct(
        public string $key,
        public string $label,
        public BaseFilter $filter,
        public array $operators,
        public ?Constraint $constraint = null,
        public ?Select $select = null,
        public ?Builder $relatedQuery = null,
        public array $listedOptions = [],
    ) {}

    public function acceptsMany(): bool
    {
        return $this->select?->isMultiple() ?? false;
    }

    /**
     * Whether "mine" and "assigned to me" mean something for this field.
     */
    public function pointsToUsers(): bool
    {
        $user = Auth::user();

        return $user instanceof Model && $this->relatedQuery?->getModel() instanceof $user;
    }
}
