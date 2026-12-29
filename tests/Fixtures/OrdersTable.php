<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests\Fixtures;

use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\QueryBuilder\Constraints\BooleanConstraint;
use Filament\QueryBuilder\Constraints\DateConstraint;
use Filament\QueryBuilder\Constraints\NumberConstraint;
use Filament\QueryBuilder\Constraints\RelationshipConstraint;
use Filament\QueryBuilder\Constraints\RelationshipConstraint\Operators\IsRelatedToOperator;
use Filament\QueryBuilder\Constraints\SelectConstraint;
use Filament\QueryBuilder\Constraints\TextConstraint;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Pdmfc\FilamentAiFilters\Actions\AiFilterAction;

class OrdersTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /**
     * Lets a test change the table before it is used.
     */
    public static ?Closure $configureUsing = null;

    public function render(): View
    {
        return view()->file(__DIR__.'/table.blade.php');
    }

    public function table(Table $table): Table
    {
        $table
            ->query(Order::query())
            ->paginated(false)
            ->columns([
                TextColumn::make('reference')->sortable(),
                TextColumn::make('total')->sortable(),
                TextColumn::make('notes'),
                TextColumn::make('items')->sortable()->hidden(),
            ])
            ->filters([
                SelectFilter::make('channel')->options(['web' => 'Website', 'phone' => 'By phone']),
                SelectFilter::make('status')->options(Status::class)->multiple(),
                SelectFilter::make('customer')->relationship('customer', 'name')->searchable(),
                TernaryFilter::make('is_paid')->label('Paid'),
                TrashedFilter::make(),
                Filter::make('gifts')->query(fn (Builder $query): Builder => $query->where('is_gift', true)),
                Filter::make('reference')->schema([TextInput::make('reference')])->query(
                    fn (Builder $query, array $data): Builder => $query->when(
                        $data['reference'] ?? null,
                        fn (Builder $query, string $reference): Builder => $query->where('reference', $reference),
                    ),
                ),
                QueryBuilder::make('rules')->constraints([
                    TextConstraint::make('reference'),
                    TextConstraint::make('notes')->nullable(),
                    NumberConstraint::make('total'),
                    NumberConstraint::make('items')->integer(),
                    BooleanConstraint::make('is_gift')->label('Gift'),
                    DateConstraint::make('ordered_on'),
                    DateConstraint::make('shipped_at')->time()->nullable(),
                    SelectConstraint::make('status')->options(Status::class),
                    SelectConstraint::make('channel')->options(['web' => 'Website', 'phone' => 'By phone'])->multiple(),
                    RelationshipConstraint::make('customer')->selectable(
                        IsRelatedToOperator::make()
                            ->titleAttribute('name')
                            ->searchable()
                            ->modifyRelationshipQueryUsing(fn (Builder $query): Builder => $query->where('is_archived', false)),
                    ),
                    RelationshipConstraint::make('user')->selectable(
                        IsRelatedToOperator::make()->titleAttribute('name')->preload(),
                    ),
                    RelationshipConstraint::make('tags')->multiple()->selectable(
                        IsRelatedToOperator::make()->titleAttribute('name')->searchable()->multiple(),
                    ),
                ]),
            ])
            ->headerActions([AiFilterAction::make()]);

        return (self::$configureUsing instanceof Closure) ? (self::$configureUsing)($table) : $table;
    }
}
