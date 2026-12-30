<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Provider and model
    |--------------------------------------------------------------------------
    |
    | The name of a provider from your `config/ai.php` file. Leave it empty to
    | use the default provider of the Laravel AI SDK. Separate several names
    | with commas to fail over: when the first one is unreachable, overloaded
    | or rate limited, the next one is tried.
    |
    | The model only applies when there is a single provider.
    |
    */

    'provider' => env('AI_FILTERS_PROVIDER', ''),

    'model' => env('AI_FILTERS_MODEL', ''),

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | "timeout" is how many seconds each provider has to answer. "rate_limit"
    | is how many times per minute the action can be submitted, 0 for no limit.
    | "max_length" is the longest description, in characters, that is accepted.
    |
    */

    'timeout' => (int) env('AI_FILTERS_TIMEOUT', 30),

    'rate_limit' => (int) env('AI_FILTERS_RATE_LIMIT', 20),

    'max_length' => 500,

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | How many seconds the answer to a description is reused, 0 to never reuse
    | it. The key covers the whole prompt, so changing a filter, the language
    | or the day asks the model again.
    |
    */

    'cache_ttl' => (int) env('AI_FILTERS_CACHE_TTL', 600),

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | When a description has a name or a code that no filter covers, it goes to
    | the search of the table, if the table has one. Only words that the person
    | typed are searched for. A table can override this with "search()".
    |
    */

    'search' => (bool) env('AI_FILTERS_SEARCH', true),

    /*
    |--------------------------------------------------------------------------
    | Options sent to the provider
    |--------------------------------------------------------------------------
    |
    | Select filters with up to this many options have them listed in the
    | prompt. Longer lists are left out and matched in your application, as are
    | the options of relationships, whatever their number.
    |
    */

    'max_listed_options' => 50,
];
