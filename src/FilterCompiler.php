<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\Forms\Components\Field as FormField;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\Tables\Filters\QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Pdmfc\FilamentAiFilters\Enums\Operand;

/**
 * Turns the model's answer into the state of the table's own filters.
 *
 * The answer is untrusted input. A condition is only kept when its field, its operator
 * and its value are all among those the table offers; anything else is reported as ignored.
 */
final class FilterCompiler
{
    public const string CURRENT_USER = '@me';

    /**
     * What the model calls the comparisons. In Filament some of them are the negation of another,
     * as "more than" is of "at most", which models get backwards now and then.
     */
    public const array OPERATOR_NAMES = [
        'isMin' => 'atLeast',
        'isMin.inverse' => 'lessThan',
        'isMax' => 'atMost',
        'isMax.inverse' => 'moreThan',
        'hasMin' => 'atLeast',
        'hasMin.inverse' => 'lessThan',
        'hasMax' => 'atMost',
        'hasMax.inverse' => 'moreThan',
        'isAfter' => 'onOrAfter',
        'isAfter.inverse' => 'before',
        'isBefore' => 'onOrBefore',
        'isBefore.inverse' => 'after',
    ];

    private const int MAX_CONDITIONS = 25;

    private const int MAX_IGNORED = 5;

    /**
     * @var array<mixed>
     */
    private array $current = [];

    private Description $description;

    /**
     * @var array<int, string>
     */
    private array $ignored = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $states = [];

    private ValueReader $values;

    /**
     * Create a new filter compiler.
     *
     * @param  array<string, Field>  $fields
     * @param  array<int, string>  $sortableColumns
     * @param  bool  $isSearchable  whether the answer may use the search of the table
     */
    public function __construct(
        private readonly array $fields,
        private readonly array $sortableColumns = [],
        private readonly bool $isSearchable = false,
    ) {}

    /**
     * Get what the answer asks for, as far as the table allows it.
     *
     * @param  array<mixed>  $answer
     * @param  string  $description  what the person typed
     * @param  array<mixed>  $current  the state of the filters that the answer adds to
     */
    public function compile(array $answer, string $description, array $current = []): CompiledFilters
    {
        $this->current = $current;
        $this->description = new Description($description);
        $this->values = new ValueReader($this->description);
        $this->ignored = [];
        $this->states = [];

        $conditions = $this->listOf(Arr::get($answer, 'conditions'));

        foreach (array_slice($conditions, 0, self::MAX_CONDITIONS) as $condition) {
            $this->attempt(fn () => $this->addCondition($condition));
        }

        foreach (array_slice($conditions, self::MAX_CONDITIONS) as $condition) {
            $this->ignored[] = $this->describe($condition);
        }

        foreach (array_keys($this->states) as $name) {
            $this->settle($name);
        }

        $search = $this->search(Arr::get($answer, 'search'));
        $sort = $this->sort(Arr::get($answer, 'sort'));

        foreach ($this->listOf(Arr::get($answer, 'unsupported')) as $phrase) {
            $this->ignored[] = $this->describe($phrase);
        }

        return new CompiledFilters(
            states: $this->states,
            sort: $sort,
            search: $search,
            ignored: array_slice(array_values(array_unique(array_filter($this->ignored))), 0, self::MAX_IGNORED),
        );
    }

    /**
     * Add an "or" block, which only a query builder can hold.
     *
     * If one of the alternatives is not valid none is applied, since leaving it out would
     * change what the others mean.
     */
    private function addAlternatives(mixed $alternatives): void
    {
        $groups = [];
        $filter = null;

        foreach ($this->listOf($alternatives) as $alternative) {
            $rules = [];

            foreach ($this->listOf($alternative) as $condition) {
                $field = $this->field($condition);
                $filter ??= $field->filter;

                if ($field->filter !== $filter || $field->constraint === null) {
                    throw new ConditionException($field->label);
                }

                $rules[$this->newKey()] = $this->rule($field, $condition);
            }

            if ($rules !== []) {
                $groups[$this->newKey()] = ['rules' => $rules];
            }
        }

        if (! $filter instanceof QueryBuilder) {
            return;
        }

        $this->addRule($filter, [
            'type' => RuleBuilder::OR_BLOCK_NAME,
            'data' => [RuleBuilder::OR_BLOCK_GROUPS_REPEATER_NAME => $groups],
        ]);
    }

    /**
     * Add a condition of the answer to the state of its filter.
     */
    private function addCondition(mixed $condition): void
    {
        if (is_array($condition) && array_key_exists('any', $condition)) {
            $this->addAlternatives($condition['any']);

            return;
        }

        $field = $this->field($condition);

        if ($field->constraint !== null && $field->filter instanceof QueryBuilder) {
            $this->addRule($field->filter, $this->rule($field, $condition));

            return;
        }

        $name = $field->filter->getName();

        if (array_key_exists($field->path, $this->states[$name] ?? [])) {
            throw new ConditionException($field->label);
        }

        [, $operand] = $this->operator($field, $condition);

        $value = $this->values->forInput($field, $operand, $this->value($condition));

        if ($value === false && ! $this->canTurnOff($field)) {
            throw new ConditionException($field->label);
        }

        $this->states[$name][$field->path] = $value;
    }

    /**
     * Add a rule to a query builder.
     *
     * Past its own limits a query builder applies no rule at all, so they are checked beforehand.
     *
     * @param  array<string, mixed>  $rule
     */
    private function addRule(QueryBuilder $filter, array $rule): void
    {
        $rules = $this->states[$filter->getName()]['rules'] ?? Arr::get($this->current, "{$filter->getName()}.rules");
        $rules = array_filter(is_array($rules) ? $rules : [], is_string(...), ARRAY_FILTER_USE_KEY);

        $rules[$this->newKey()] = $rule;

        if ($filter->exceedsRuleLimits($rules)) {
            throw new ConditionException(__('filament-ai-filters::action.rule_limit'));
        }

        $this->states[$filter->getName()] = ['rules' => $rules];
    }

    /**
     * Run the callback, and report the condition as ignored if the table does not allow it.
     */
    private function attempt(callable $callback): void
    {
        try {
            $callback();
        } catch (ConditionException $exception) {
            $this->ignored[] = $exception->getMessage();
        }
    }

    /**
     * Determine if turning the input off changes anything.
     *
     * It is off to begin with, so "paid" would otherwise be taken as applied when all there is
     * is a toggle for "only unpaid". What it means in a mapped filter is up to the callback.
     */
    private function canTurnOff(Field $field): bool
    {
        return $field->stateUsing !== null
            || Arr::get($this->current, "{$field->filter->getName()}.{$field->path}") === true;
    }

    /**
     * Get the name of a condition, or of a part of the description, that cannot be applied.
     */
    private function describe(mixed $condition): string
    {
        $key = is_array($condition) ? Arr::get($condition, 'field') : $condition;

        if (is_array($condition) && is_string($key) && isset($this->fields[$key])) {
            return Str::limit($this->fields[$key]->label, 60);
        }

        return $this->description->name($key);
    }

    /**
     * Get the field of a condition.
     */
    private function field(mixed $condition): Field
    {
        $key = is_array($condition) ? Arr::get($condition, 'field') : null;

        if (! is_string($key)) {
            throw new ConditionException($this->describe($condition));
        }

        // Models now and then leave out the name of the filter, which is fine while it is clear which one it is.
        $matches = isset($this->fields[$key])
            ? [$this->fields[$key]]
            : array_values(array_filter($this->fields, fn (Field $field): bool => str_ends_with($field->key, ".{$key}")));

        return count($matches) === 1 ? $matches[0] : throw new ConditionException($this->describe($condition));
    }

    /**
     * Get a list, even if the model answered with a single item where one was asked for.
     *
     * @return array<int, mixed>
     */
    private function listOf(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return is_array($value) && array_is_list($value) ? $value : [$value];
    }

    /**
     * Get a key for a new item of the query builder.
     */
    private function newKey(): string
    {
        return (string) Str::uuid();
    }

    /**
     * Get the operator of a condition, by its name in Filament, and what it compares with.
     *
     * @return array{string, Operand}
     */
    private function operator(Field $field, mixed $condition): array
    {
        $operator = is_array($condition) ? Arr::get($condition, 'operator') : null;

        if (is_string($operator) && ! isset($field->operators[$operator])) {
            $operator = Arr::first(array_keys(self::OPERATOR_NAMES, $operator, true), fn (string $name): bool => isset($field->operators[$name]));
        }

        $operand = is_string($operator) ? ($field->operators[$operator] ?? null) : null;

        if (! is_string($operator) || $operand === null) {
            throw new ConditionException($field->label);
        }

        return [$operator, $operand];
    }

    /**
     * Get the rule of the query builder that stands for a condition.
     *
     * @return array<string, mixed>
     */
    private function rule(Field $field, mixed $condition): array
    {
        [$operator, $operand] = $this->operator($field, $condition);

        return [
            'type' => $field->constraint?->getName(),
            'data' => [
                Constraint::OPERATOR_SELECT_NAME => $operator,
                'settings' => $this->values->forOperator($field, $operator, $operand, $this->value($condition)),
            ],
        ];
    }

    /**
     * Get what to look for in the search of the table.
     *
     * Only words that the person typed are searched for. The model may drop some of them,
     * but one that it translated, corrected or made up would find something else.
     */
    private function search(mixed $search): ?string
    {
        if ($search === null || $search === '') {
            return null;
        }

        $words = Str::of(is_string($search) ? $search : '')->squish()->explode(' ')->filter(filled(...));

        if (! $this->isSearchable || $words->isEmpty() || ! $words->every($this->description->contains(...))) {
            $this->ignored[] = $this->describe($search);

            return null;
        }

        return $words->implode(' ');
    }

    /**
     * Finish the state of a filter, now that the values of all its inputs are known.
     *
     * The rules of an input may depend on another, such as an end date that must follow the start.
     */
    private function settle(string $name): void
    {
        $fields = collect($this->fields)
            ->filter(fn (Field $field): bool => $field->filter->getName() === $name && $field->constraint === null)
            ->keyBy(fn (Field $field): string => $field->path);

        $inputs = $fields->map(fn (Field $field): ?FormField => $field->input)->filter()->all();
        $stateUsing = $fields->first()?->stateUsing;

        // A mapped filter does not keep its state by input, so what it had is of no use here.
        $current = $stateUsing === null ? Arr::get($this->current, $name) : [];

        foreach ((new InputValidator)->invalid($name, $inputs, $this->states[$name], is_array($current) ? $current : []) as $path) {
            $this->ignored[] = $fields[$path]->label;

            unset($this->states[$name][$path]);
        }

        if ($stateUsing !== null && $this->states[$name] !== []) {
            $data = [];

            foreach (array_keys($inputs) as $path) {
                Arr::set($data, $path, $this->states[$name][$path] ?? null);
            }

            $asked = array_intersect_key($fields->all(), $this->states[$name]);

            $this->states[$name] = $stateUsing($data);

            // The callback may turn down what was asked for, and then none of it is applied.
            if ($this->states[$name] === []) {
                array_push($this->ignored, ...array_values(array_map(fn (Field $field): string => $field->label, $asked)));
            }
        }

        if ($this->states[$name] === []) {
            unset($this->states[$name]);
        }
    }

    /**
     * Get the column to sort by.
     *
     * @return array{column: string, direction: string}|null
     */
    private function sort(mixed $sort): ?array
    {
        if (! is_array($sort)) {
            return null;
        }

        $column = Arr::get($sort, 'column');

        if (! is_string($column) || ! in_array($column, $this->sortableColumns, true)) {
            $this->ignored[] = $this->describe($column);

            return null;
        }

        return [
            'column' => $column,
            'direction' => Arr::get($sort, 'direction') === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * Get the value of a condition.
     */
    private function value(mixed $condition): mixed
    {
        return is_array($condition) ? Arr::get($condition, 'value') : null;
    }
}
