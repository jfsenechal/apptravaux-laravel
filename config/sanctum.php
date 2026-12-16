<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Sanctum Guards
    |--------------------------------------------------------------------------
    |
    | The API only serves the mobile app, which always sends a token. Without
    | any guard here, Sanctum never falls back to the session of the panel.
    | The other options keep the defaults of the package.
    |
    */

    'guard' => [],

];
