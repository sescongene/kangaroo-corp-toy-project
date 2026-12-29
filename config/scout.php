<?php

use App\Models\Customer;

return [
    'driver' => env('SCOUT_DRIVER', 'database'),
    'prefix' => env('SCOUT_PREFIX', 'kangaroo_crm_'),
    'queue' => env('SCOUT_DRIVER', 'database') === 'meilisearch' && env('SCOUT_QUEUE', true),
    'after_commit' => true,

    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'),
        'key' => env('MEILISEARCH_KEY'),
        'index-settings' => [
            Customer::class => [
                'searchableAttributes' => ['name', 'email', 'phone', 'phone_digits', 'phone_last_four', 'company'],
                'displayedAttributes' => ['id'],
                'filterableAttributes' => ['company', 'status'],
                'sortableAttributes' => ['created_at', 'id'],
                'rankingRules' => ['sort', 'words', 'typo', 'proximity', 'attribute', 'exactness'],
                'typoTolerance' => [
                    'disableOnAttributes' => ['email', 'phone', 'phone_digits', 'phone_last_four'],
                ],
                'pagination' => ['maxTotalHits' => 1000],
            ],
        ],
    ],
];
