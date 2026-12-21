<?php

declare(strict_types=1);

use function Pest\Laravel\get;

it('sends visitors from the root to the login page', function () {
    get('/')->assertRedirect(route('filament.admin.auth.login'));
});
