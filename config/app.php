<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default User Configuration
    |--------------------------------------------------------------------------
    |
    | This configuration defines the default user credentials that will be
    | used in local development environments. It is particularly useful
    | for quickly logging into the application without needing
    | to create a user manually.
    |
    */

    'default_user' => [
        'name' => env('DEFAULT_USER_NAME', 'Admin'),
        'email' => env('DEFAULT_USER_EMAIL', 'admin@example.com'),
        'password' => env('DEFAULT_USER_PASSWORD', 'password'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Worker Access Code
    |--------------------------------------------------------------------------
    |
    | One code shared by all the workers to sign in to the mobile app: after
    | it, each worker picks their own name. Left empty, the login is closed.
    |
    */

    'worker_access_code' => env('WORKER_ACCESS_CODE'),
];
