<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests\Fixtures;

use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/')];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('reference')])
            ->filters([SelectFilter::make('status')->options(Status::class)]);
    }
}
