<?php

declare(strict_types=1);
use Illuminate\Support\Facades\DB;

arch()->preset()->php();
arch()->preset()->security();

arch('strict types')->expect('Pdmfc\FilamentAiFilters')->toUseStrictTypes();

arch('no database access of its own')
    ->expect([DB::class, 'Illuminate\Database\Query\Expression'])
    ->not->toBeUsedIn('Pdmfc\FilamentAiFilters');
