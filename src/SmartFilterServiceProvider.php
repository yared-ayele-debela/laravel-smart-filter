<?php

namespace Yared\SmartFilter;

use Illuminate\Support\ServiceProvider;
use Yared\SmartFilter\Debug\QueryDebugger;
use Yared\SmartFilter\Parsers\QueryParser;
use Yared\SmartFilter\Services\FilterBuilder;

class SmartFilterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FilterBuilder::class, function ($app) {
            return new FilterBuilder(
                new QueryParser(config('smart-filter', [])),
                new QueryDebugger()
            );
        });

        $this->mergeConfigFrom(
            __DIR__ . '/../config/smart-filter.php',
            'smart-filter'
        );
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/smart-filter.php' => config_path('smart-filter.php'),
        ], 'smart-filter-config');
    }
}
