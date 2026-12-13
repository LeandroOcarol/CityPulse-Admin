<?php

return [
    // Local/testing defaults remain convenient; production requires an
    // explicit CITYPULSE_PORTAL_MODE and fails closed when it is absent.
    'portal_mode' => env(
        'CITYPULSE_PORTAL_MODE',
        in_array(env('APP_ENV', 'production'), ['local', 'testing'], true) ? 'admin' : null
    ),
    'portal_modes' => ['admin', 'ccpo'],
    'admin_database_connection' => env('ADMIN_DATABASE_CONNECTION', env('DB_CONNECTION', 'pgsql_runtime')),
    'ccpo_database_connection' => env('CCPO_DATABASE_CONNECTION', 'ccpo_runtime'),
    'ccpo_source_organization' => env('CCPO_SOURCE_ORGANIZATION', 'Cebu City Police Office'),
];
