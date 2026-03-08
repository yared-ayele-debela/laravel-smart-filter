<?php

namespace Yared\SmartFilter\Parsers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class QueryParser
{
    public function __construct(
        protected array $config = []
    ) {
        $this->config = array_merge([
            'reserved' => ['page', 'per_page', 'sort', 'search', 'filter', 'debug'],
            'range_suffix' => '_between',
            'operators' => [
                '>=' => '>=',
                '<=' => '<=',
                '!=' => '!=',
                '=' => '=',
                '>' => '>',
                '<' => '<',
            ],
            'logical_operators' => ['and', 'or'],
        ], $config);
    }

    /**
     * Parse request query parameters into structured filter data.
     */
    public function parse(?Request $request = null): array
    {
        $request = $request ?? request();
        $params = $request->query();

        return [
            'filters' => $this->parseFilters($params),
            'sort' => $this->parseSort($params),
            'search' => $this->parseSearch($params),
            'natural_filter' => $this->parseNaturalFilter($params),
            'pagination' => $this->parsePagination($params),
            'debug' => filter_var($params['debug'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * Parse standard filter parameters.
     */
    protected function parseFilters(array $params): array
    {
        $filters = [];
        $reserved = $this->config['reserved'] ?? [];
        $rangeSuffix = $this->config['range_suffix'] ?? '_between';

        foreach ($params as $key => $value) {
            if (in_array($key, $reserved) || $value === '' || $value === null) {
                continue;
            }

            // Range filter: price_between=100,500
            if (Str::endsWith($key, $rangeSuffix)) {
                $column = Str::beforeLast($key, $rangeSuffix);
                $values = is_array($value) ? $value : explode(',', (string) $value);
                $filters[] = [
                    'type' => 'range',
                    'column' => $this->parseColumn($column),
                    'values' => array_map('trim', (array) $values),
                ];
                continue;
            }

            // Operator in key: price>100, price<500, price>=100, price<=500, price!=0
            // For ?price>100, the key is "price>100" and value may be empty
            $operatorMatch = $this->extractOperatorFromKey($key);
            if ($operatorMatch) {
                [$column, $operator, $extractedValue] = $operatorMatch;
                $filterValue = $value !== '' && $value !== null ? $value : $extractedValue;
                $filters[] = [
                    'type' => 'comparison',
                    'column' => $this->parseColumn($column),
                    'operator' => $operator,
                    'value' => $this->castValue((string) $filterValue),
                ];
                continue;
            }

            // Basic equality or relationship: category=phone, category.name=electronics
            $filters[] = [
                'type' => 'equality',
                'column' => $this->parseColumn($key),
                'value' => $value,
            ];
        }

        return $filters;
    }

    /**
     * Extract operator from parameter key (e.g., price>100 -> ['price', '>', '100']).
     */
    protected function extractOperatorFromKey(string $key): ?array
    {
        $operators = ['>=', '<=', '!=', '>', '<'];

        foreach ($operators as $op) {
            if (Str::contains($key, $op)) {
                $parts = explode($op, $key, 2);
                if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                    return [$parts[0], $op, trim($parts[1])];
                }
            }
        }

        return null;
    }

    /**
     * Parse column notation for relationships and JSON.
     * Examples: category.name, attributes->color, attributes->nested->key
     */
    protected function parseColumn(string $column): array
    {
        $result = [
            'path' => $column,
            'is_relationship' => Str::contains($column, '.'),
            'is_json' => Str::contains($column, '->'),
            'segments' => [],
        ];

        if ($result['is_json']) {
            $result['segments'] = explode('->', $column);
        } elseif ($result['is_relationship']) {
            $result['segments'] = explode('.', $column);
        } else {
            $result['segments'] = [$column];
        }

        return $result;
    }

    /**
     * Parse sort parameter: sort=-price (desc) or sort=price (asc).
     */
    protected function parseSort(array $params): ?array
    {
        $sort = $params['sort'] ?? null;

        if (empty($sort)) {
            return null;
        }

        $sort = is_array($sort) ? $sort : explode(',', (string) $sort);
        $result = [];

        foreach ((array) $sort as $item) {
            $item = trim($item);
            if (Str::startsWith($item, '-')) {
                $result[] = ['column' => Str::substr($item, 1), 'direction' => 'desc'];
            } else {
                $result[] = ['column' => $item, 'direction' => 'asc'];
            }
        }

        return $result;
    }

    /**
     * Parse search parameter.
     */
    protected function parseSearch(array $params): ?string
    {
        $search = $params['search'] ?? null;

        return $search ? trim((string) $search) : null;
    }

    /**
     * Parse natural language filter: filter=price > 100 and stock > 0.
     */
    protected function parseNaturalFilter(array $params): ?array
    {
        $filter = $params['filter'] ?? null;

        if (empty($filter) || ! is_string($filter)) {
            return null;
        }

        return $this->parseNaturalFilterString(trim($filter));
    }

    /**
     * Parse natural language filter string into conditions.
     */
    public function parseNaturalFilterString(string $filter): array
    {
        $conditions = [];
        $logicalOperators = $this->config['logical_operators'] ?? ['and', 'or'];
        $operators = $this->config['operators'] ?? [];

        // Split by logical operators while preserving them
        $pattern = '/\s+(' . implode('|', $logicalOperators) . ')\s+/i';
        $parts = preg_split($pattern, $filter, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        $currentLogical = 'and';

        foreach ($parts as $part) {
            $part = trim($part);

            if (in_array(strtolower($part), $logicalOperators)) {
                $currentLogical = strtolower($part);
                continue;
            }

            // Try to parse as condition: column operator value
            $condition = $this->parseNaturalCondition($part);
            if ($condition) {
                $conditions[] = array_merge($condition, ['logical' => $currentLogical]);
            }
        }

        return $conditions;
    }

    /**
     * Parse a single natural language condition.
     */
    protected function parseNaturalCondition(string $part): ?array
    {
        $operators = ['>=', '<=', '!=', '=', '>', '<'];

        foreach ($operators as $op) {
            if (Str::contains($part, $op)) {
                $pos = strpos($part, $op);
                $column = trim(substr($part, 0, $pos));
                $value = trim(substr($part, $pos + strlen($op)));

                // Remove quotes from value if present
                $value = trim($value, '"\'');
                $value = $this->castValue($value);

                if ($column !== '' && $value !== '') {
                    return [
                        'column' => $this->parseColumn($column),
                        'operator' => $op,
                        'value' => $value,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Cast string value to appropriate type.
     */
    protected function castValue(string $value): mixed
    {
        if (is_numeric($value)) {
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }

        if (in_array(strtolower($value), ['true', 'false'])) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return $value;
    }

    /**
     * Parse pagination parameters.
     */
    protected function parsePagination(array $params): array
    {
        return [
            'page' => (int) ($params['page'] ?? 1),
            'per_page' => (int) ($params['per_page'] ?? 15),
        ];
    }
}
