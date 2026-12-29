<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\QueryBuilder\Constraints\Constraint;
use Filament\QueryBuilder\Constraints\DateConstraint;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\Tables\Filters\QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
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

    private int $count = 0;

    /**
     * @var array<mixed>
     */
    private array $current = [];

    private string $description = '';

    /**
     * @var array<int, string>
     */
    private array $ignored = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $states = [];

    /**
     * @param  array<string, Field>  $fields
     * @param  array<int, string>  $sortableColumns
     */
    public function __construct(
        private readonly array $fields,
        private readonly array $sortableColumns = [],
    ) {}

    /**
     * @param  array<mixed>  $answer
     * @param  string  $description  what the person typed
     * @param  array<mixed>  $current  the state of the filters, when new rules are to be added to the ones in it
     */
    public function compile(array $answer, string $description, array $current = []): CompiledFilters
    {
        $this->current = $current;
        $this->description = $description;
        $this->count = 0;
        $this->ignored = [];
        $this->states = [];

        $conditions = $this->listOf(Arr::get($answer, 'conditions'));

        foreach (array_slice($conditions, 0, self::MAX_CONDITIONS) as $condition) {
            $this->attempt(fn () => $this->addCondition($condition));
        }

        foreach (array_slice($conditions, self::MAX_CONDITIONS) as $condition) {
            $this->ignored[] = $this->describe($condition);
        }

        $sort = $this->sort(Arr::get($answer, 'sort'));

        foreach ($this->listOf(Arr::get($answer, 'unsupported')) as $phrase) {
            $this->ignored[] = $this->describe($phrase);
        }

        return new CompiledFilters(
            states: $this->states,
            sort: $sort,
            count: $this->count,
            ignored: array_slice(array_values(array_unique(array_filter($this->ignored))), 0, self::MAX_IGNORED),
        );
    }

    /**
     * Alternatives become an "or" block, which only a query builder can hold. If one of them
     * is not valid none is applied, since leaving it out would change what the others mean.
     */
    private function addAlternatives(mixed $alternatives): void
    {
        $groups = [];
        $filter = null;
        $ruleCount = 0;

        foreach ($this->listOf($alternatives) as $alternative) {
            $rules = [];

            foreach ($this->listOf($alternative) as $condition) {
                $field = $this->field($condition);
                $filter ??= $field->filter;

                if ($field->filter !== $filter || ! $filter instanceof QueryBuilder) {
                    throw new ConditionException($field->label);
                }

                $rules[$this->newKey()] = $this->rule($field, $condition);
                $ruleCount++;
            }

            if ($rules !== []) {
                $groups[$this->newKey()] = ['rules' => $rules];
            }
        }

        if (! $filter instanceof QueryBuilder) {
            return;
        }

        $this->addRules($filter, [[
            'type' => RuleBuilder::OR_BLOCK_NAME,
            'data' => [RuleBuilder::OR_BLOCK_GROUPS_REPEATER_NAME => $groups],
        ]], $ruleCount);
    }

    private function addCondition(mixed $condition): void
    {
        if (is_array($condition) && array_key_exists('any', $condition)) {
            $this->addAlternatives($condition['any']);

            return;
        }

        $field = $this->field($condition);

        if ($field->filter instanceof QueryBuilder) {
            $this->addRules($field->filter, [$this->rule($field, $condition)], ruleCount: 1);

            return;
        }

        $name = $field->filter->getName();

        if (array_key_exists($name, $this->states)) {
            throw new ConditionException($field->label);
        }

        $this->states[$name] = $this->filterState($field, $condition);
        $this->count++;
    }

    /**
     * Past its own limits a query builder applies no rule at all, so they are checked beforehand.
     *
     * @param  array<int, array<string, mixed>>  $newRules
     */
    private function addRules(QueryBuilder $filter, array $newRules, int $ruleCount): void
    {
        $rules = $this->states[$filter->getName()]['rules'] ?? Arr::get($this->current, "{$filter->getName()}.rules");
        $rules = array_filter(is_array($rules) ? $rules : [], is_string(...), ARRAY_FILTER_USE_KEY);

        foreach ($newRules as $rule) {
            $rules[$this->newKey()] = $rule;
        }

        if ($filter->exceedsRuleLimits($rules)) {
            throw new ConditionException(__('filament-ai-filters::action.rule_limit'));
        }

        $this->states[$filter->getName()] = ['rules' => $rules];
        $this->count += $ruleCount;
    }

    private function attempt(callable $callback): void
    {
        try {
            $callback();
        } catch (ConditionException $exception) {
            $this->ignored[] = $exception->getMessage();
        }
    }

    /**
     * @return array<int, string>
     */
    private function choices(Field $field, mixed $value): array
    {
        $select = $field->select;

        if ($select === null) {
            throw new ConditionException($field->label);
        }

        $matcher = new OptionMatcher($select);

        $choices = collect(is_array($value) ? $value : [$value])
            ->flatMap(function (mixed $choice) use ($field, $matcher): array {
                $keys = is_scalar($choice) && ! is_bool($choice) ? $this->optionKeys($field, $matcher, (string) $choice) : [];

                return $keys === [] ? throw new ConditionException($this->describeValue($field, $choice)) : $keys;
            })
            ->unique()
            ->values()
            ->all();

        // More than one match for a field that holds one value is a doubt, not an answer.
        if ($choices === [] || (count($choices) > 1 && ! $field->acceptsMany())) {
            throw new ConditionException($this->describeValue($field, $value));
        }

        return $choices;
    }

    /**
     * @return array<int, string>
     */
    private function currentUser(Field $field): array
    {
        $key = Auth::id();

        // The user must be among the records on offer, like any other choice.
        if (! $field->pointsToUsers() || $field->relatedQuery?->clone()->whereKey($key)->exists() !== true) {
            return [];
        }

        return [(string) $key];
    }

    private function date(Field $field, mixed $value): string
    {
        return is_string($value) && $this->isDate($value)
            ? $value
            : throw new ConditionException($this->describeValue($field, $value));
    }

    /**
     * @return array<string, string>
     */
    private function dateSettings(Field $field, string $operator, string $date): array
    {
        if (str_starts_with($operator, 'isDate')) {
            return ['date' => $date];
        }

        $hasTime = $field->constraint instanceof DateConstraint && $field->constraint->hasTime();

        // When times are compared, "until the 5th" would otherwise stop at the first second of the 5th.
        if ($hasTime) {
            $date .= str_starts_with($operator, 'isBefore') ? ' 23:59:59' : ' 00:00:00';
        }

        return ['mode' => 'absolute', 'date' => $date];
    }

    /**
     * What to call, in front of the user, a condition that cannot be applied.
     *
     * It is always a label of the table or words of the user, never text that the model wrote,
     * which would let anyone have it answer something else in the notification.
     */
    private function describe(mixed $condition): string
    {
        if (is_array($condition)) {
            $key = Arr::get($condition, 'field');

            if (is_string($key) && isset($this->fields[$key])) {
                return Str::limit($this->fields[$key]->label, 60);
            }

            $condition = $key;
        }

        if (! is_string($condition) || trim($condition) === '') {
            return '';
        }

        return $this->wasTyped($condition)
            ? Str::limit(Str::squish($condition), 60)
            : __('filament-ai-filters::action.unnamed');
    }

    private function describeValue(Field $field, mixed $value): string
    {
        $value = collect(is_array($value) ? Arr::flatten($value) : [$value])->filter(fn (mixed $part): bool => is_scalar($part) && $this->wasTyped((string) $part))->implode(', ');

        return $value === '' ? $field->label : Str::limit("{$field->label}: {$value}", 60);
    }

    private function field(mixed $condition): Field
    {
        $key = is_array($condition) ? Arr::get($condition, 'field') : null;

        return (is_string($key) ? ($this->fields[$key] ?? null) : null)
            ?? throw new ConditionException($this->describe($condition));
    }

    /**
     * @return array<string, mixed>
     */
    private function filterState(Field $field, mixed $condition): array
    {
        [, $operand] = $this->operator($field, $condition);

        if ($operand === Operand::None) {
            return ['isActive' => true];
        }

        return $this->selection($field, $this->choices($field, $this->value($condition)));
    }

    private function integer(Field $field, mixed $value, int $min, int $max): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return is_int($integer) ? $integer : throw new ConditionException($this->describeValue($field, $value));
    }

    private function isDate(string $value): bool
    {
        $date = date_create_immutable_from_format('!Y-m-d', $value);

        // Comparing back rejects dates such as 31 February, which PHP would turn into 3 March.
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * Models sometimes answer with a single item where a list was asked for.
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

    private function newKey(): string
    {
        return (string) Str::uuid();
    }

    private function number(Field $field, mixed $value): float|int
    {
        if ($field->constraint instanceof NumberConstraint && $field->constraint->isInteger()) {
            return $this->integer($field, $value, PHP_INT_MIN, PHP_INT_MAX);
        }

        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw new ConditionException($this->describeValue($field, $value));
        }

        return $value + 0;
    }

    /**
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
     * @return array<int, string>
     */
    private function optionKeys(Field $field, OptionMatcher $matcher, string $choice): array
    {
        if ($choice === self::CURRENT_USER) {
            return $this->currentUser($field);
        }

        return array_key_exists($choice, $field->listedOptions) ? [$choice] : $matcher->match($choice);
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(Field $field, mixed $condition): array
    {
        [$operator, $operand] = $this->operator($field, $condition);

        return [
            'type' => $field->constraint?->getName(),
            'data' => [
                Constraint::OPERATOR_SELECT_NAME => $operator,
                'settings' => $this->settings($field, $operator, $operand, $this->value($condition)),
            ],
        ];
    }

    /**
     * @param  array<int, string>  $choices
     * @return array<string, mixed>
     */
    private function selection(Field $field, array $choices): array
    {
        return [(string) $field->select?->getName() => $field->acceptsMany() ? $choices : $choices[0]];
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(Field $field, string $operator, Operand $operand, mixed $value): array
    {
        return match ($operand) {
            Operand::Choice => $this->selection($field, $this->choices($field, $value)),
            Operand::Count => ['count' => $this->integer($field, $value, 0, PHP_INT_MAX)],
            Operand::Date => $this->dateSettings($field, $operator, $this->date($field, $value)),
            Operand::Month => ['month' => $this->integer($field, $value, 1, 12)],
            Operand::None => [],
            Operand::Number => ['number' => $this->number($field, $value)],
            Operand::Text => ['text' => $this->text($field, $value)],
            Operand::Year => ['year' => $this->integer($field, $value, 1, 9999)],
        };
    }

    /**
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

    private function text(Field $field, mixed $value): string
    {
        $text = is_scalar($value) && ! is_bool($value) ? trim((string) $value) : '';

        return $text === '' ? throw new ConditionException($this->describeValue($field, $value)) : $text;
    }

    private function value(mixed $condition): mixed
    {
        return is_array($condition) ? Arr::get($condition, 'value') : null;
    }

    private function wasTyped(string $text): bool
    {
        return Str::contains(Str::squish($this->description), Str::squish($text), ignoreCase: true);
    }
}
