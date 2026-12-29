<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\Forms\Components\Select;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Constraints\Operators\Operator;
use Filament\QueryBuilder\Constraints\RelationshipConstraint\Operators\IsRelatedToOperator;
use Filament\QueryBuilder\Constraints\SelectConstraint\Operators\IsOperator;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Livewire\Component;
use LogicException;
use Pdmfc\FilamentAiFilters\Enums\Operand;

/**
 * Lists what the model may filter by, reading the filters that the current user can see in the table.
 */
final readonly class FieldCollector
{
    /**
     * @param  array<string>  $except  names of filters and constraints to keep from the model
     */
    public function __construct(
        private Table $table,
        private array $except = [],
    ) {}

    /**
     * @return array<string, Field>
     */
    public function collect(): array
    {
        return collect($this->table->getFilters())
            ->reject(fn (BaseFilter $filter): bool => $this->isExcluded($filter->getName()))
            ->flatMap($this->fieldsOfFilter(...))
            ->filter(fn (Field $field): bool => $field->operators !== [])
            ->keyBy(fn (Field $field): string => $field->key)
            ->all();
    }

    private function fieldOfConstraint(QueryBuilder $filter, Constraint $constraint): Field
    {
        $select = $this->selectOfConstraint($constraint);

        return new Field(
            key: "{$filter->getName()}.{$constraint->getName()}",
            label: $this->plainText($constraint->getLabel()),
            filter: $filter,
            operators: $this->operatorsOf($constraint),
            constraint: $constraint,
            select: $select,
            relatedQuery: $this->withOperator(
                $constraint,
                fn (Operator $operator) => $operator instanceof IsRelatedToOperator ? $operator->getRelationshipQuery() : null,
            ),
            listedOptions: $this->listedOptions($select),
        );
    }

    /**
     * Filters with a schema of their own are left out: there is no telling what their fields mean.
     *
     * @return array<int, Field>
     */
    private function fieldsOfFilter(BaseFilter $filter): array
    {
        if ($filter instanceof QueryBuilder) {
            return collect($filter->getConstraints())
                ->reject(fn (Constraint $constraint): bool => $this->isExcluded($constraint->getName()))
                ->map(fn (Constraint $constraint): Field => $this->fieldOfConstraint($filter, $constraint))
                ->values()
                ->all();
        }

        if ($filter->hasSchema()) {
            return [];
        }

        if ($filter instanceof SelectFilter) {
            return $this->fieldsOfSelectFilter($filter);
        }

        if ($filter instanceof Filter) {
            return [new Field(
                key: $filter->getName(),
                label: $this->plainText($filter->getLabel()),
                filter: $filter,
                operators: ['isActive' => Operand::None],
            )];
        }

        return [];
    }

    /**
     * @return array<int, Field>
     */
    private function fieldsOfSelectFilter(SelectFilter $filter): array
    {
        $select = Arr::first($filter->getFormSchema());

        if (! $select instanceof Select) {
            return [];
        }

        $this->mount($select);

        return [new Field(
            key: $filter->getName(),
            label: $this->plainText($filter->getLabel()),
            filter: $filter,
            operators: ['is' => Operand::Choice],
            select: $select,
            relatedQuery: $select->hasRelationship() ? $filter->getRelationshipQuery() : null,
            listedOptions: $this->listedOptions($select),
        )];
    }

    private function isExcluded(string $name): bool
    {
        return in_array($name, $this->except, true);
    }

    /**
     * The records of a relationship never leave the application, so their labels are not listed.
     *
     * @return array<array-key, string>
     */
    private function listedOptions(?Select $select): array
    {
        if (! $select instanceof Select || $select->hasRelationship()) {
            return [];
        }

        $options = (new OptionMatcher($select))->options();

        return count($options) <= Config::integer('filament-ai-filters.max_listed_options') ? $options : [];
    }

    /**
     * A field resolves its options through the schema it belongs to.
     */
    private function mount(Select $select): Select
    {
        $livewire = $this->table->getLivewire();

        if (! $livewire instanceof Component || ! $livewire instanceof HasSchemas) {
            throw new LogicException('The table must belong to a Livewire component that implements ['.HasSchemas::class.'].');
        }

        return $select->container(Schema::make($livewire)->model($this->table->getModel()));
    }

    /**
     * @return array<string, Operand>
     */
    private function operatorsOf(Constraint $constraint): array
    {
        return collect($constraint->getOperators())
            ->map(Operand::tryFromOperator(...))
            ->filter()
            ->flatMap(fn (Operand $operand, string $name): array => [$name => $operand, "{$name}.inverse" => $operand])
            ->all();
    }

    private function plainText(Htmlable|string|null $label): string
    {
        return html_entity_decode(strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label));
    }

    private function selectOfConstraint(Constraint $constraint): ?Select
    {
        $select = $this->withOperator($constraint, fn (Operator $operator): mixed => Arr::first($operator->getFormSchema()));

        return $select instanceof Select ? $this->mount($select) : null;
    }

    /**
     * Operators only know their constraint while they are being used, so it is lent to them.
     *
     * @template TReturn
     *
     * @param  callable(Operator): TReturn  $callback
     * @return TReturn|null
     */
    private function withOperator(Constraint $constraint, callable $callback): mixed
    {
        $operator = Arr::first(
            $constraint->getOperators(),
            fn (Operator $operator): bool => $operator instanceof IsOperator || $operator instanceof IsRelatedToOperator,
        );

        if (! $operator instanceof Operator) {
            return null;
        }

        $operator->constraint($constraint);

        try {
            return $callback($operator);
        } finally {
            $operator->constraint(null);
        }
    }
}
