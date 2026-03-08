<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Searchable Columns
    |--------------------------------------------------------------------------
    |
    | These columns will be used when no model-specific searchable columns
    | are defined. Used for the ?search= query parameter.
    |
    */
    'searchable' => ['name', 'description'],

    /*
    |--------------------------------------------------------------------------
    | Reserved Query Parameters
    |--------------------------------------------------------------------------
    |
    | These parameters are reserved and will not be treated as filters.
    | They are used for pagination, sorting, search, and debugging.
    |
    */
    'reserved' => [
        'page',
        'per_page',
        'sort',
        'search',
        'filter',
        'debug',
    ],

    /*
    |--------------------------------------------------------------------------
    | Range Filter Suffix
    |--------------------------------------------------------------------------
    |
    | Parameters ending with this suffix will be parsed as range filters.
    | Example: price_between=100,500
    |
    */
    'range_suffix' => '_between',

    /*
    |--------------------------------------------------------------------------
    | Natural Language Operators
    |--------------------------------------------------------------------------
    |
    | Supported operators for the ?filter= parameter.
    |
    */
    'operators' => [
        '>=' => '>=',
        '<=' => '<=',
        '!=' => '!=',
        '=' => '=',
        '>' => '>',
        '<' => '<',
    ],

    /*
    |--------------------------------------------------------------------------
    | Natural Language Logical Operators
    |--------------------------------------------------------------------------
    |
    | Supported logical operators for combining conditions in ?filter= parameter.
    |
    */
    'logical_operators' => ['and', 'or'],

];
