<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use Illuminate\Support\ServiceProvider;

class AiFiltersServiceProvider extends ServiceProvider
{
    private const string NAME = 'filament-ai-filters';

    /**
     * Bootstrap the services of the package.
     */
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', self::NAME);

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/filament-ai-filters.php' => $this->app->configPath('filament-ai-filters.php'),
        ], self::NAME.'-config');

        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/'.self::NAME),
        ], self::NAME.'-translations');
    }

    /**
     * Register the services of the package.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/filament-ai-filters.php', self::NAME);
    }
}
