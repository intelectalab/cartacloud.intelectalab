<?php

$conexion = [
    'driver' => 'pgsql',
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '5442'),
    'database' => env('DB_DATABASE', 'cartacloud'),
    'charset' => 'utf8',
    'prefix' => '',
    'prefix_indexes' => true,
    'search_path' => 'public',
    'sslmode' => env('DB_SSLMODE', 'prefer'),
    'mask_bindings_in_exception_messages' => true,
];

return [
    'default' => env('DB_CONNECTION', 'pgsql'),
    'connections' => [
        'pgsql' => [
            ...$conexion,
            'username' => env('DB_USERNAME', 'cartacloud_app'),
            'password' => env('DB_PASSWORD', ''),
        ],
        'dueno' => [
            ...$conexion,
            'username' => env('DB_DUENO_USERNAME', 'cartacloud_dueno'),
            'password' => env('DB_DUENO_PASSWORD', ''),
        ],
    ],
    'redis' => [
        'client' => 'predis',
        'options' => ['prefix' => 'cartacloud:'],
        'default' => [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'port' => env('REDIS_PORT', '6381'),
            'password' => env('REDIS_PASSWORD'),
            'database' => 0,
        ],
    ],
];
