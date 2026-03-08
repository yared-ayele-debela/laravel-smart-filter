<?php

namespace Yared\SmartFilter\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Yared\SmartFilter\Debug\QueryDebugger;
use Yared\SmartFilter\Parsers\QueryParser;

class FilterBuilder
{
    public function __construct(
        protected QueryParser $parser,
        protected QueryDebugger $debugger
    ) {}

    /**
     * Apply filters to the given query builder.
     */
    public function apply(Builder $query, ?Request $request = null, ?array $options = null): Builder
    {
        $this->debugger->reset();

        $request = $request ?? request();
        $parsed = $this->parser->parse($request);

        $model = $query->getModel();
        $searchable = $this->getSearchableColumns($model, $options);

        // Apply search
        if (! empty($parsed['search'])) {
            $this->applySearch($query, $parsed['search'], $searchable);
            $this->debugger->recordSearch($parsed['search'], $searchable);
        }

        // Apply natural language filter
        if (! empty($parsed['natural_filter'])) {
            $this->applyNaturalFilter($query, $parsed['natural_filter']);
            foreach ($parsed['natural_filter'] as $condition) {
                $this->debugger->recordFilter(
                    $condition['column']['path'],
                    $condition['operator'],
                    $condition['value']
                );
            }
        }

        // Apply standard filters
        foreach ($parsed['filters'] as $filter) {
            $this->applyFilter($query, $filter);
            $this->debugger->recordFromParsedFilter($filter);
        }

        // Apply sorting
        if (! empty($parsed['sort'])) {
            $this->applySort($query, $parsed['sort']);
            $this->debugger->recordSort($parsed['sort']);
        }

        return $query;
    }

    /**
     * Apply a single filter to the query.
     */
    protected function applyFilter(Builder $query, array $filter): void
    {
        $column = $filter['column'];
        $segments = $column['segments'];

        switch ($filter['type']) {
            case 'equality':
                $this->applyEqualityFilter($query, $column, $filter['value']);
                break;
            case 'comparison':
                $this->applyComparisonFilter($query, $column, $filter['operator'], $filter['value']);
                break;
            case 'range':
                $this->applyRangeFilter($query, $column, $filter['values']);
                break;
        }
    }

    /**
     * Apply equality filter (supports relationships and JSON columns).
     */
    protected function applyEqualityFilter(Builder $query, array $column, mixed $value): void
    {
        if ($column['is_relationship']) {
            $this->applyRelationshipFilter($query, $column['segments'], '=', $value);
        } elseif ($column['is_json']) {
            $this->applyJsonColumnFilter($query, $column['path'], '=', $value);
        } else {
            $query->where($column['path'], '=', $value);
        }
    }

    /**
     * Apply comparison filter.
     */
    protected function applyComparisonFilter(Builder $query, array $column, string $operator, mixed $value): void
    {
        if ($column['is_relationship']) {
            $this->applyRelationshipFilter($query, $column['segments'], $operator, $value);
        } elseif ($column['is_json']) {
            $this->applyJsonColumnFilter($query, $column['path'], $operator, $value);
        } else {
            $query->where($column['path'], $operator, $value);
        }
    }

    /**
     * Apply range filter (between).
     */
    protected function applyRangeFilter(Builder $query, array $column, array $values): void
    {
        $min = $values[0] ?? null;
        $max = $values[1] ?? null;

        if ($min === null && $max === null) {
            return;
        }

        $path = $column['path'];

        if ($column['is_relationship']) {
            $this->applyRangeRelationshipFilter($query, $column['segments'], $min, $max);
        } elseif ($column['is_json']) {
            if ($min !== null && $max !== null) {
                $query->whereBetween($path, [$min, $max]);
            } elseif ($min !== null) {
                $query->where($path, '>=', $min);
            } else {
                $query->where($path, '<=', $max);
            }
        } else {
            if ($min !== null && $max !== null) {
                $query->whereBetween($path, [$min, $max]);
            } elseif ($min !== null) {
                $query->where($path, '>=', $min);
            } else {
                $query->where($path, '<=', $max);
            }
        }
    }

    /**
     * Apply relationship filter using whereHas (supports nested relationships).
     */
    protected function applyRelationshipFilter(Builder $query, array $segments, string $operator, mixed $value): void
    {
        $relationName = $segments[0];
        $field = $segments[1] ?? $segments[0];

        if (count($segments) === 2) {
            $query->whereHas($relationName, function ($q) use ($field, $operator, $value) {
                $q->where($field, $operator, $value);
            });
        } else {
            // Nested: category.parent.name
            $query->whereHas($relationName, function ($q) use ($segments, $operator, $value) {
                $this->applyNestedRelationshipFilter($q, array_slice($segments, 1), $operator, $value);
            });
        }
    }

    /**
     * Apply range filter for relationship columns (supports nested).
     */
    protected function applyRangeRelationshipFilter(Builder $query, array $segments, ?string $min, ?string $max): void
    {
        $relationName = $segments[0];
        $field = end($segments);

        $callback = function ($q) use ($segments, $field, $min, $max) {
            if (count($segments) === 2) {
                if ($min !== null && $max !== null) {
                    $q->whereBetween($field, [$min, $max]);
                } elseif ($min !== null) {
                    $q->where($field, '>=', $min);
                } else {
                    $q->where($field, '<=', $max);
                }
            } else {
                $q->whereHas($segments[1], function ($subQ) use ($segments, $field, $min, $max) {
                    $this->applyRangeRelationshipFilter($subQ, array_slice($segments, 1), $min, $max);
                });
            }
        };

        $query->whereHas($relationName, $callback);
    }

    /**
     * Apply nested relationship filter recursively.
     */
    protected function applyNestedRelationshipFilter(Builder $query, array $segments, string $operator, mixed $value): void
    {
        if (count($segments) === 1) {
            $query->where($segments[0], $operator, $value);
            return;
        }

        $relationName = $segments[0];
        $query->whereHas($relationName, function ($q) use ($segments, $operator, $value) {
            $this->applyNestedRelationshipFilter($q, array_slice($segments, 1), $operator, $value);
        });
    }

    /**
     * Apply JSON column filter (e.g., attributes->color=red).
     */
    protected function applyJsonColumnFilter(Builder $query, string $path, string $operator, mixed $value): void
    {
        $query->where($path, $operator, $value);
    }

    /**
     * Apply natural language filter conditions.
     */
    protected function applyNaturalFilter(Builder $query, array $conditions): void
    {
        $firstCondition = true;

        foreach ($conditions as $condition) {
            $column = $condition['column'];
            $operator = $condition['operator'];
            $value = $condition['value'];
            $logical = $condition['logical'] ?? 'and';

            $callback = function ($q) use ($column, $operator, $value) {
                if ($column['is_relationship']) {
                    $this->applyRelationshipFilter($q, $column['segments'], $operator, $value);
                } elseif ($column['is_json']) {
                    $this->applyJsonColumnFilter($q, $column['path'], $operator, $value);
                } else {
                    $q->where($column['path'], $operator, $value);
                }
            };

            if ($firstCondition) {
                $query->where($callback);
                $firstCondition = false;
            } else {
                $query->{$logical === 'or' ? 'orWhere' : 'where'}($callback);
            }
        }
    }

    /**
     * Apply search (LIKE across searchable columns).
     */
    protected function applySearch(Builder $query, string $term, array $columns): void
    {
        if (empty($columns)) {
            return;
        }

        $query->where(function ($q) use ($term, $columns) {
            $like = '%' . $term . '%';
            foreach ($columns as $index => $column) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $q->{$method}($column, 'like', $like);
            }
        });
    }

    /**
     * Apply sorting.
     */
    protected function applySort(Builder $query, array $sort): void
    {
        foreach ($sort as $item) {
            $query->orderBy($item['column'], $item['direction']);
        }
    }

    /**
     * Get searchable columns for the model.
     */
    protected function getSearchableColumns(object $model, ?array $options = null): array
    {
        $configSearchable = config('smart-filter.searchable', ['name', 'description']);

        if (isset($options['searchable'])) {
            return (array) $options['searchable'];
        }

        if (method_exists($model, 'getSearchableColumns')) {
            return (array) $model->getSearchableColumns();
        }

        if (property_exists($model, 'searchable')) {
            return (array) $model->searchable;
        }

        return $configSearchable;
    }

    /**
     * Get the debugger instance for retrieving debug metadata.
     */
    public function getDebugger(): QueryDebugger
    {
        return $this->debugger;
    }
}
