<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\QueryBuilder;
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

    /**
     * @var array<array-key, Lab|string>|Lab|string|null
     */
    private array|Lab|string|null $provider = null;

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
     * Keep filters, or constraints of a query builder, from the model.
     *
     * @param  array<string>  $names
     */
    public function except(array $names): static
    {
        $this->except = $names;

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
     * Puts the new state where Filament keeps it, as if the person had filled in the filters.
     *
     * @param  array<string, Field>  $fields
     */
    private function apply(HasTable $livewire, array $fields, CompiledFilters $filters, bool $add): void
    {
        $current = $this->currentStates($livewire);

        // Only the filters the model can read are cleared. The others were not part of the question.
        $states = $add ? $filters->states : [...$this->blankStates($fields), ...$filters->states];

        foreach ($states as $name => $state) {
            Arr::set($current, $name, $state);
        }

        if (! property_exists($livewire, 'tableFilters') || ! method_exists($livewire, 'updatedTableFilters') || ! method_exists($livewire, 'sortTable')) {
            throw new LogicException('The component ['.$livewire::class.'] must use the ['.InteractsWithTable::class.'] trait.');
        }

        $livewire->tableFilters = $current;
        $livewire->updatedTableFilters();

        if ($filters->sort !== null) {
            $livewire->sortTable($filters->sort['column'], $filters->sort['direction']);
        }
    }

    /**
     * @param  array<string, Field>  $fields
     * @return array<string, array<string, mixed>>
     */
    private function blankStates(array $fields): array
    {
        return collect($fields)
            ->mapWithKeys(fn (Field $field): array => [$field->filter->getName() => match (true) {
                $field->filter instanceof QueryBuilder => ['rules' => []],
                $field->select !== null => [(string) $field->select->getName() => $field->acceptsMany() ? [] : null],
                default => ['isActive' => false],
            }])
            ->all();
    }

    /**
     * @return array<mixed>
     */
    private function currentStates(HasTable $livewire): array
    {
        $states = property_exists($livewire, 'tableFilters') ? $livewire->tableFilters : null;

        return is_array($states) ? $states : [];
    }

    private function filter(HasTable $livewire, string $description, bool $add): void
    {
        $table = $livewire->getTable();
        $fields = (new FieldCollector($table, $this->except))->collect();
        $columns = $this->sortableColumns($table);

        $interpreter = new Interpreter(
            new FilterAgent($fields, $columns, $this->context),
            $this->provider,
        );

        try {
            $answer = $interpreter->interpret($description);
        } catch (Throwable $exception) {
            report($exception);

            $this->notify('failed')->danger()->send();

            throw new Halt;
        }

        $filters = (new FilterCompiler($fields, array_keys($columns)))->compile($answer, $description, $add ? $this->currentStates($livewire) : []);

        if ($filters->isEmpty()) {
            $this->notify('nothing', $filters->ignored)->warning()->send();

            throw new Halt;
        }

        $this->apply($livewire, $fields, $filters, $add);

        $notification = $this->notify('applied', $filters->ignored);

        $filters->ignored === [] ? $notification->success()->send() : $notification->warning()->persistent()->send();
    }

    /**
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

    /**
     * @return array<string, string>
     */
    private function sortableColumns(Table $table): array
    {
        return collect($table->getVisibleColumns())
            ->filter(fn (Column $column): bool => $column->isSortable())
            ->mapWithKeys(function (Column $column): array {
                $label = $column->getLabel();

                return [$column->getName() => strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label)];
            })
            ->all();
    }
}
