<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component as SchemaComponent;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Livewire\Component;
use LogicException;

/**
 * Reads the inputs with which a person would fill in a filter.
 */
final readonly class FilterForm
{
    public const string STATE_PATH = 'tableFilters';

    /**
     * Create a new filter form reader.
     */
    public function __construct(private Table $table) {}

    /**
     * Determine if a person could fill in the input, given what is now on the page.
     */
    public static function isEditable(FormField $input): bool
    {
        if ($input->isDisabled() || (method_exists($input, 'isReadOnly') && $input->isReadOnly())) {
            return false;
        }

        $component = $input;

        while ($component !== null && $component->isVisible()) {
            $component = $component->getContainer()->getParentComponent();
        }

        return $component === null;
    }

    /**
     * Get the state of a filter that has nothing filled in, by input.
     *
     * @return array<string, mixed>
     */
    public function blankState(BaseFilter $filter): array
    {
        if ($filter instanceof QueryBuilder) {
            return ['rules' => []];
        }

        $resetState = $filter->getResetState();

        return collect($this->inputs($filter->getFormSchema(), $filter->getName(), withHidden: true))
            ->map(fn (FormField $input, string $path): mixed => Arr::get($resetState, $path) ?? $this->blankValue($input))
            ->all();
    }

    /**
     * Get the inputs of a schema, by their state path within it.
     *
     * The schema is mounted on the page, at the place where the filter keeps its state, so
     * that whatever its closures depend on is there.
     *
     * @param  array<Action|ActionGroup|SchemaComponent>  $components
     * @return array<string, FormField>
     */
    public function inputs(array $components, string $name, bool $withHidden = false): array
    {
        $livewire = $this->table->getLivewire();

        if (! $livewire instanceof Component || ! $livewire instanceof HasSchemas) {
            throw new LogicException('The table must belong to a Livewire component that implements ['.HasSchemas::class.'].');
        }

        $path = self::STATE_PATH.'.'.$name;

        $schema = Schema::make($livewire)
            ->model($this->table->getModel())
            ->statePath($path)
            ->components($components);

        return collect($this->flatten($schema, $withHidden))
            ->keyBy(fn (FormField $input): string => substr((string) $input->getStatePath(), strlen($path) + 1))
            ->all();
    }

    /**
     * Get the value of an input that is not filled in.
     *
     * @return array<never, never>|false|null
     */
    private function blankValue(FormField $input): array|false|null
    {
        return match (true) {
            $input instanceof Checkbox, $input instanceof Toggle => false,
            $input instanceof CheckboxList, is_array($input->getRawState()) => [],
            default => null,
        };
    }

    /**
     * Get the inputs of a schema, whatever the layout around them.
     *
     * Those inside another input, such as a repeater, only make sense together with it.
     *
     * @return array<int, FormField>
     */
    private function flatten(Schema $schema, bool $withHidden): array
    {
        return collect($schema->getComponents(withActions: false, withHidden: $withHidden))
            ->flatMap(fn (mixed $component): array => match (true) {
                $component instanceof FormField => [$component],
                $component instanceof MorphToSelect && ! $withHidden => [],
                $component instanceof SchemaComponent => collect($component->getChildSchemas($withHidden))
                    ->flatMap(fn (Schema $child): array => $this->flatten($child, $withHidden))
                    ->all(),
                default => [],
            })
            ->values()
            ->all();
    }
}
