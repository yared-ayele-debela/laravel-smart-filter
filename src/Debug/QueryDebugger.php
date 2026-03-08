<?php

namespace Yared\SmartFilter\Debug;

class QueryDebugger
{
    protected array $filtersApplied = [];

    protected ?array $sorting = null;

    protected ?string $searchTerm = null;

    protected ?array $searchColumns = null;

    /**
     * Record a filter that was applied.
     */
    public function recordFilter(string $column, string $operator, mixed $value): void
    {
        $this->filtersApplied[] = "{$column} {$operator} " . $this->formatValue($value);
    }

    /**
     * Record a filter from parsed filter data.
     */
    public function recordFromParsedFilter(array $filter): void
    {
        $column = $filter['column'];
        $path = is_array($column) ? ($column['path'] ?? $column['segments'][0] ?? '') : $column;

        switch ($filter['type']) {
            case 'equality':
                $this->filtersApplied[] = "{$path} = " . $this->formatValue($filter['value']);
                break;
            case 'comparison':
                $this->filtersApplied[] = "{$path} {$filter['operator']} " . $this->formatValue($filter['value']);
                break;
            case 'range':
                $values = $filter['values'] ?? [];
                $this->filtersApplied[] = "{$path} BETWEEN " . implode(' AND ', array_map([$this, 'formatValue'], $values));
                break;
        }
    }

    /**
     * Record search that was applied.
     */
    public function recordSearch(string $term, array $columns): void
    {
        $this->searchTerm = $term;
        $this->searchColumns = $columns;
        $this->filtersApplied[] = 'search: "' . $term . '" (columns: ' . implode(', ', $columns) . ')';
    }

    /**
     * Record sorting that was applied.
     */
    public function recordSort(array $sort): void
    {
        $this->sorting = $sort;
    }

    /**
     * Get debug metadata for API response.
     */
    public function getMetadata(): array
    {
        $sorting = null;
        if (! empty($this->sorting)) {
            $parts = [];
            foreach ($this->sorting as $item) {
                $dir = strtoupper($item['direction']);
                $parts[] = "{$item['column']} {$dir}";
            }
            $sorting = implode(', ', $parts);
        }

        return [
            'filters_applied' => $this->filtersApplied,
            'sorting' => $sorting,
            'search' => $this->searchTerm ? [
                'term' => $this->searchTerm,
                'columns' => $this->searchColumns,
            ] : null,
        ];
    }

    /**
     * Reset the debugger state for a new query.
     */
    public function reset(): void
    {
        $this->filtersApplied = [];
        $this->sorting = null;
        $this->searchTerm = null;
        $this->searchColumns = null;
    }

    /**
     * Format value for display in debug output.
     */
    protected function formatValue(mixed $value): string
    {
        if (is_array($value)) {
            return json_encode($value);
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_null($value)) {
            return 'null';
        }

        return (string) $value;
    }
}
