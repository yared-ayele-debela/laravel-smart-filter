<?php

namespace Yared\SmartFilter\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Yared\SmartFilter\Services\FilterBuilder;

trait HasSmartFilter
{
    /**
     * Scope to apply smart filters from request query parameters.
     */
    public function scopeFilter(Builder $query, ?Request $request = null, ?array $options = null): Builder
    {
        $filterBuilder = app(FilterBuilder::class);

        return $filterBuilder->apply($query, $request, $options);
    }

    /**
     * Scope to apply filters and paginate with optional debug metadata.
     */
    public function scopeFilterAndPaginate(Builder $query, ?Request $request = null, ?array $options = null)
    {
        $request = $request ?? request();
        $filterBuilder = app(FilterBuilder::class);

        $query = $filterBuilder->apply($query, $request, $options);

        $parsed = app(\Yared\SmartFilter\Parsers\QueryParser::class)->parse($request);
        $perPage = $parsed['pagination']['per_page'] ?? $request->input('per_page', 15);

        $result = $query->paginate($perPage)->withQueryString();

        if ($parsed['debug']) {
            $result->additional = array_merge(
                $result->additional ?? [],
                $filterBuilder->getDebugger()->getMetadata()
            );
        }

        return $result;
    }
}
