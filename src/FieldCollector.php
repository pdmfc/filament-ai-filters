<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Select;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Constraints\Operators\Operator;
use Filament\QueryBuilder\Constraints\RelationshipConstraint\Operators\IsRelatedToOperator;
use Filament\QueryBuilder\Constraints\SelectConstraint\Operators\IsOperator;
use Filament\Schemas\Components\Component;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Pdmfc\FilamentAiFilters\Enums\Operand;

/**
 * Lists what the model may filter by, reading the filters that the current user can see in the table.
 */
final readonly class FieldCollector
{
    private FilterForm $form;

    /**
     * Create a new field collector.
     *
     * @param  array<string>  $except  names of filters, inputs and constraints to keep from the model
     * @param  array<string, array{schema: array<Action|ActionGroup|Component>, state: Closure}>  $mappings  by filter name
     */
    public function __construct(
        private Table $table,
        private array $except = [],
        private array $mappings = [],
    ) {
        $this->form = new FilterForm($table);
    }

    /**
     * Get the fields of the table, by key.
     *
     * @return array<string, Field>
     */
    public function collect(): array
    {
        return collect($this->table->getFilters())
            ->reject(fn (BaseFilter $filter): bool => $this->isExcluded($filter->getName()))
            ->flatMap($this->fieldsOfFilter(...))
            ->filter(fn (Field $field): bool => $field->operators !== [] && ! $this->isExcluded($field->key))
            ->keyBy(fn (Field $field): string => $field->key)
            ->all();
    }

    /**
     * Get a copy of an operator that knows its constraint, as it otherwise only does while it is being used.
     */
    private function attach(Operator $operator, Constraint $constraint): Operator
    {
        return (clone $operator)->constraint($constraint);
    }

    /**
     * Get the operators of a constraint that this package does not know.
     *
     * @return array<Operator>
     */
    private function customOperatorsOf(Constraint $constraint): array
    {
        return collect($constraint->getOperators())
            ->filter(fn (Operator $operator): bool => Operand::tryFromOperator($operator) === null)
            ->all();
    }

    /**
     * Get the field that stands for a constraint of a query builder.
     */
    private function fieldOfConstraint(QueryBuilder $filter, Constraint $constraint): Field
    {
        $key = "{$filter->getName()}.{$constraint->getName()}";
        $label = $this->plainText($constraint->getLabel());

        $operators = collect($constraint->getOperators())
            ->map(Operand::tryFromOperator(...))
            ->filter()
            ->all();

        $customOperators = [];
        $operatorLabels = [];

        foreach ($this->customOperatorsOf($constraint) as $operator) {
            $name = $operator->getName();
            $operator = $this->attach($operator, $constraint);
            $inputs = $this->form->inputs($operator->getFormSchema(), $key);

            // With several inputs there is no telling which of them the value is for.
            if (count($inputs) > 1) {
                continue;
            }

            $field = collect($inputs)
                ->map(fn (FormField $input, string $path): Field => $this->fieldOfInput($filter, $input, $path, $key, $label))
                ->first();

            $operand = $field === null ? Operand::None : ($field->operators['is'] ?? null);

            if ($operand === null) {
                continue;
            }

            $operators[$name] = $operand;
            $operatorLabels[$name] = $this->attach($operator, $constraint)->inverse(false)->getLabel();
            $operatorLabels["{$name}.inverse"] = $this->attach($operator, $constraint)->inverse()->getLabel();

            if ($field !== null) {
                $customOperators[$name] = $customOperators["{$name}.inverse"] = $field;
            }
        }

        [$input, $relatedQuery] = $this->selectOfConstraint($constraint, $key);

        return new Field(
            key: $key,
            label: $label,
            filter: $filter,
            operators: collect($operators)
                ->flatMap(fn (Operand $operand, string $name): array => [$name => $operand, "{$name}.inverse" => $operand])
                ->all(),
            constraint: $constraint,
            input: $input,
            path: (string) $input?->getName(),
            relatedQuery: $relatedQuery,
            listedOptions: $input === null
                ? (Arr::first($customOperators, fn (Field $field): bool => $field->listedOptions !== [])->listedOptions ?? [])
                : $this->listedOptions($input),
            customOperators: $customOperators,
            operatorLabels: $operatorLabels,
        );
    }

    /**
     * Get the field that stands for an input.
     */
    private function fieldOfInput(BaseFilter $filter, FormField $input, string $path, string $key, string $label): Field
    {
        $operand = Operand::tryFromInput($input);

        return new Field(
            key: $key,
            label: $label,
            filter: $filter,
            operators: $operand === null || ! FilterForm::isEditable($input) ? [] : ['is' => $operand],
            input: $input,
            path: $path,
            relatedQuery: $this->relatedQuery($filter, $input),
            listedOptions: $this->listedOptions($input),
            stateUsing: $this->mappings[$filter->getName()]['state'] ?? null,
        );
    }

    /**
     * Get the fields that stand for a filter.
     *
     * @return array<int, Field>
     */
    private function fieldsOfFilter(BaseFilter $filter): array
    {
        $name = $filter->getName();
        $label = $this->plainText($filter->getLabel());
        $mapping = $this->mappings[$name] ?? null;

        if ($mapping === null && $filter instanceof QueryBuilder) {
            return collect($filter->getConstraints())
                ->reject(fn (Constraint $constraint): bool => $this->isExcluded($constraint->getName()))
                ->map(fn (Constraint $constraint): Field => $this->fieldOfConstraint($filter, $constraint))
                ->values()
                ->all();
        }

        // The toggle of a plain filter is either on or not part of the question.
        if ($mapping === null && $filter instanceof Filter && ! $filter->hasSchema()) {
            return [new Field(key: $name, label: $label, filter: $filter, operators: ['isActive' => Operand::None], path: 'isActive')];
        }

        $isBuiltIn = $mapping === null && $filter instanceof SelectFilter && ! $filter->hasSchema();

        return collect($this->form->inputs($mapping['schema'] ?? $filter->getFormSchema(), $name))
            ->map(fn (FormField $input, string $path): Field => $this->fieldOfInput(
                $filter,
                $input,
                $path,
                key: $isBuiltIn ? $name : "{$name}.{$path}",
                label: $isBuiltIn ? $label : $this->joinLabels($label, $this->plainText($input->getLabel())),
            ))
            ->values()
            ->all();
    }

    /**
     * Determine if a filter, an input or a constraint is to be kept from the model.
     */
    private function isExcluded(string $name): bool
    {
        return in_array($name, $this->except, true);
    }

    /**
     * Get the label of an input, preceded by that of its filter when it adds something.
     */
    private function joinLabels(string $filter, string $input): string
    {
        return $filter === $input ? $input : "{$filter}: {$input}";
    }

    /**
     * Get the options of an input that the model may see.
     *
     * The records of a relationship never leave the application, so their labels are not listed.
     *
     * @return array<array-key, string>
     */
    private function listedOptions(?FormField $input): array
    {
        $matcher = OptionMatcher::for($input);

        if ($matcher === null || $matcher->hasRelationship()) {
            return [];
        }

        $options = $matcher->options();

        return count($options) <= Config::integer('filament-ai-filters.max_listed_options') ? $options : [];
    }

    /**
     * Get a label without its HTML.
     */
    private function plainText(Htmlable|string|null $label): string
    {
        return html_entity_decode(strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label));
    }

    /**
     * Get the records at the other end of a relationship.
     *
     * @return Builder<covariant Model>|null
     */
    private function recordsOf(mixed $relationship): ?Builder
    {
        return $relationship instanceof Relation && ! $relationship instanceof MorphTo ? $relationship->getRelated()->newQuery() : null;
    }

    /**
     * Get the records that an input offers.
     *
     * @return Builder<covariant Model>|null
     */
    private function relatedQuery(BaseFilter $filter, FormField $input): ?Builder
    {
        if (! $input instanceof CheckboxList && ! $input instanceof Select) {
            return null;
        }

        // The scope that the input may have is checked later on, by its validation rules.
        return $this->recordsOf($input->getRelationship());
    }

    /**
     * Get the select of a constraint, if it has one, and the records it offers.
     *
     * @return array{FormField|null, Builder<covariant Model>|null}
     */
    private function selectOfConstraint(Constraint $constraint, string $key): array
    {
        $operator = Arr::first(
            $constraint->getOperators(),
            fn (Operator $operator): bool => $operator instanceof IsOperator || $operator instanceof IsRelatedToOperator,
        );

        if (! $operator instanceof Operator) {
            return [null, null];
        }

        $operator = $this->attach($operator, $constraint);

        return [
            Arr::first($this->form->inputs($operator->getFormSchema(), $key)),
            $operator instanceof IsRelatedToOperator ? $operator->getRelationshipQuery() : null,
        ];
    }
}
