<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests\Fixtures;

use Filament\Resources\Pages\ListRecords;
use Pdmfc\FilamentAiFilters\Actions\AiFilterAction;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [AiFilterAction::make()];
    }
}
