<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Laravel\Ai\Enums\Lab;
use LogicException;
use Pdmfc\FilamentAiFilters\Agents\FilterAgent;
use Pdmfc\FilamentAiFilters\CompiledFilters;
use Pdmfc\FilamentAiFilters\Field;
use Pdmfc\FilamentAiFilters\FieldCollector;
use Pdmfc\FilamentAiFilters\FilterCompiler;
use Pdmfc\FilamentAiFilters\FilterForm;
use Pdmfc\FilamentAiFilters\Interpreter;
use Throwable;

/**
 * Filters the table of the current page from a description in plain language.
 */
class AiFilterAction extends Action
{
    private ?string $context = null;

    /**
     * @var array<string>
     */
    private array $except = [];

    private bool|Closure|null $isSearchUsed = null;

    /**
     * @var array<string, array{schema: array<Action|ActionGroup|Component>, state: Closure}>
     */
    private array $mappings = [];

    /**
     * @var array<array-key, Lab|string>|Lab|string|null
     */
    private array|Lab|string|null $provider = null;

    /**
     * Get the name of the action when it is made without one.
     */
    public static function getDefaultName(): ?string
    {
        return 'aiFilter';
    }

    /**
     * Tell the model what it cannot learn from the filters, such as the jargon of the business.
     */
    public function context(?string $context): static
    {
        $this->context = $context;

        return $this;
    }

    /**
     * Keep filters from the model, or only some of the inputs and constraints in them.
     *
     * An input goes by the name of its filter and its own, as in "period.from".
     *
     * @param  array<string>  $names
     */
    public function except(array $names): static
    {
        $this->except = $names;

        return $this;
    }

    /**
     * Explain a filter that the model cannot fill in by itself, such as one with an input of your own.
     *
     * The model fills in the schema instead, and the callback turns its "$data" into the state of the filter,
     * or returns null when what was asked for makes no sense.
     *
     * @param  array<Action|ActionGroup|Component>  $schema
     */
    public function mapFilter(string $name, array $schema, Closure $state): static
    {
        $this->mappings[$name] = ['schema' => $schema, 'state' => $state];

        return $this;
    }

    /**
     * Use this provider instead of the configured one. Several are tried in order.
     *
     * @param  array<array-key, Lab|string>|Lab|string|null  $provider
     */
    public function provider(array|Lab|string|null $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    /**
     * Use the search of the table for the names and codes that no filter covers.
     */
    public function search(bool|Closure|null $condition = true): static
    {
        $this->isSearchUsed = $condition;

        return $this;
    }

    /**
     * Set up the action.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(fn (): string => __('filament-ai-filters::action.label'));
        $this->icon(Heroicon::OutlinedSparkles);
        $this->color('gray');
        $this->rateLimit(fn (): ?int => Config::integer('filament-ai-filters.rate_limit') ?: null);

        $this->modalHeading(fn (): string => __('filament-ai-filters::action.heading'));
        $this->modalDescription(fn (): string => __('filament-ai-filters::action.description'));
        $this->modalSubmitActionLabel(fn (): string => __('filament-ai-filters::action.submit'));
        $this->modalWidth('xl');
        $this->extraModalFooterActions(fn (): array => [
            $this->makeModalSubmitAction('addFilters', ['add' => true])
                ->label(__('filament-ai-filters::action.add')),
        ]);

        $this->schema(fn (): array => [
            Textarea::make('description')
                ->label(__('filament-ai-filters::action.field'))
                ->placeholder(__('filament-ai-filters::action.placeholder'))
                ->rows(3)
                ->maxLength(Config::integer('filament-ai-filters.max_length'))
                ->required()
                ->autofocus(),
        ]);

        $this->action(function (array $data, array $arguments, HasTable $livewire): void {
            $description = Arr::get($data, 'description');

            $this->filter(
                $livewire,
                is_string($description) ? trim($description) : '',
                add: (bool) Arr::get($arguments, 'add', false),
            );
        });
    }

    /**
     * Put the new state where Filament keeps it, as if the person had filled in the filters.
     *
     * @param  array<mixed>  $states  what the new state is added to
     * @param  bool  $clearsSearch  whether the search goes when there is no new one
     */
    private function apply(HasTable $livewire, array $states, CompiledFilters $filters, bool $clearsSearch): void
    {
        if (
            ! property_exists($livewire, 'tableFilters')
            || ! property_exists($livewire, 'tableSearch')
            || ! method_exists($livewire, 'updatedTableFilters')
            || ! method_exists($livewire, 'updatedTableSearch')
            || ! method_exists($livewire, 'sortTable')
        ) {
            throw new LogicException('The component ['.$livewire::class.'] must use the ['.InteractsWithTable::class.'] trait.');
        }

        $livewire->tableFilters = $this->fill($states, $filters->states);
        $livewire->updatedTableFilters();

        if ($filters->sort !== null) {
            $livewire->sortTable($filters->sort['column'], $filters->sort['direction']);
        }

        if ($filters->search !== null || ($clearsSearch && filled($livewire->tableSearch))) {
            $livewire->tableSearch = $filters->search ?? '';
            $livewire->updatedTableSearch();
        }
    }

    /**
     * Get the state without anything filled in of each filter that the fields belong to.
     *
     * @param  array<string, Field>  $fields
     * @return array<string, array<string, mixed>>
     */
    private function blankStates(Table $table, array $fields): array
    {
        $form = new FilterForm($table);

        return collect($fields)
            ->map(fn (Field $field): BaseFilter => $field->filter)
            ->keyBy(fn (BaseFilter $filter): string => $filter->getName())
            ->map($form->blankState(...))
            ->all();
    }

    /**
     * Get the labels of the visible columns that pass the test, by name.
     *
     * @param  callable(Column): bool  $matches
     * @return array<string, string>
     */
    private function columns(Table $table, callable $matches): array
    {
        return collect($table->getVisibleColumns())
            ->filter($matches)
            ->mapWithKeys(function (Column $column): array {
                $label = $column->getLabel();

                return [$column->getName() => strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label)];
            })
            ->all();
    }

    /**
     * Get the state of the filters now applied.
     *
     * @return array<mixed>
     */
    private function currentStates(HasTable $livewire): array
    {
        $states = property_exists($livewire, 'tableFilters') ? $livewire->tableFilters : null;

        return is_array($states) ? $states : [];
    }

    /**
     * Fill in values, by input, over the states of the filters.
     *
     * @param  array<mixed>  $states
     * @param  array<string, array<string, mixed>>  $values
     * @return array<mixed>
     */
    private function fill(array $states, array $values): array
    {
        foreach ($values as $name => $inputs) {
            foreach ($inputs as $path => $value) {
                Arr::set($states, "{$name}.{$path}", $value);
            }
        }

        return $states;
    }

    /**
     * Ask the model what the description stands for, and apply it.
     */
    private function filter(HasTable $livewire, string $description, bool $add): void
    {
        $table = $livewire->getTable();
        $fields = (new FieldCollector($table, $this->except, $this->mappings()))->collect();
        $sortableColumns = $this->columns($table, fn (Column $column): bool => $column->isSortable());
        $isSearchable = $table->isSearchable() && $this->isSearchUsed();

        $interpreter = new Interpreter(
            new FilterAgent(
                $fields,
                $sortableColumns,
                $this->context,
                $isSearchable ? $this->columns($table, fn (Column $column): bool => $column->isGloballySearchable()) : null,
            ),
            $this->provider,
        );

        try {
            $answer = $interpreter->interpret($description);
        } catch (Throwable $exception) {
            report($exception);

            $this->notify('failed')->danger()->send();

            throw new Halt;
        }

        // Only the filters the model can read are cleared. The others were not part of the question.
        $states = $this->fill($this->currentStates($livewire), $add ? [] : $this->blankStates($table, $fields));

        $filters = (new FilterCompiler($fields, array_keys($sortableColumns), $isSearchable))
            ->compile($answer, $description, $states);

        if ($filters->isEmpty()) {
            $this->notify('nothing', $filters->ignored)->warning()->send();

            throw new Halt;
        }

        $this->apply($livewire, $states, $filters, clearsSearch: $isSearchable && ! $add);

        $notification = $this->notify('applied', $filters->ignored);

        $filters->ignored === [] ? $notification->success()->send() : $notification->warning()->persistent()->send();
    }

    /**
     * Determine if the search of the table may be used, by this action or by the configuration.
     */
    private function isSearchUsed(): bool
    {
        return (bool) ($this->evaluate($this->isSearchUsed) ?? Config::boolean('filament-ai-filters.search'));
    }

    /**
     * Get the mapped filters, with callbacks that can also ask for what Filament injects.
     *
     * @return array<string, array{schema: array<Action|ActionGroup|Component>, state: Closure}>
     */
    private function mappings(): array
    {
        return array_map(fn (array $mapping): array => [
            'schema' => $mapping['schema'],
            'state' => fn (array $data): array => Arr::wrap($this->evaluate($mapping['state'], ['data' => $data])),
        ], $this->mappings);
    }

    /**
     * Make the notification of an outcome.
     *
     * @param  array<int, string>  $ignored
     */
    private function notify(string $outcome, array $ignored = []): Notification
    {
        // What was ignored may be in the words of the person, so it is escaped.
        $body = $ignored === []
            ? __("filament-ai-filters::action.{$outcome}.body")
            : __('filament-ai-filters::action.ignored', ['conditions' => e(implode(' · ', $ignored))]);

        return Notification::make()
            ->title(__("filament-ai-filters::action.{$outcome}.title"))
            ->body($body);
    }
}
