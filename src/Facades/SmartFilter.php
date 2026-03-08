<?php

namespace Yared\SmartFilter\Facades;

use Illuminate\Support\Facades\Facade;
use Yared\SmartFilter\Services\FilterBuilder;

/**
 * @method static \Illuminate\Database\Eloquent\Builder apply(\Illuminate\Database\Eloquent\Builder $query, ?\Illuminate\Http\Request $request = null, ?array $options = null)
 * @method static \Yared\SmartFilter\Debug\QueryDebugger getDebugger()
 *
 * @see \Yared\SmartFilter\Services\FilterBuilder
 */
class SmartFilter extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FilterBuilder::class;
    }
}
