<?php

declare(strict_types=1);

use function Pest\Laravel\getJson;

it('describes the API at its root without authentication', function () {
    config(['app.name' => 'Travaux']);

    getJson('/api/v1')
        ->assertOk()
        ->assertExactJson(['data' => ['name' => 'Travaux API', 'version' => 'v1']]);
});
