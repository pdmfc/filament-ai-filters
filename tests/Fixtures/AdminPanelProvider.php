<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->id('admin')->default()->path('admin')->resources([OrderResource::class]);
    }
}
