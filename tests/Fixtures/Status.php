<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters\Tests\Fixtures;

use Filament\Support\Contracts\HasLabel;

enum Status: string implements HasLabel
{
    case Cancelled = 'cancelled';
    case Draft = 'draft';
    case Shipped = 'shipped';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cancelled => 'Cancelled',
            self::Draft => 'Being prepared',
            self::Shipped => 'On its way',
        };
    }
}
