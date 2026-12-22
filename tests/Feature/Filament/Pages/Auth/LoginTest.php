<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\Interventions\InterventionResource;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

test('an unauthenticated user can access the login page', function () {
    auth()->logout();

    $this->get(Filament::getLoginUrl())
        ->assertOk();
});

test('an unauthenticated user can not access the admin panel', function () {
    auth()->logout();

    $this->get('admin')
        ->assertRedirect(Filament::getLoginUrl());
});

test('an unauthenticated user can login', function () {
    auth()->logout();

    livewire(Login::class)
        ->fillForm([
            'username' => 'admin',
            'password' => config('app.default_user.password'),
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();
});

test('an authenticated user is sent to the interventions when opening the admin panel', function () {
    $this->get('admin')
        ->assertRedirect(InterventionResource::getUrl('index'));

    $this->get(InterventionResource::getUrl('index'))
        ->assertOk();
});

test('an authenticated user can logout', function () {
    $this->assertAuthenticated();

    $this->post(Filament::getLogoutUrl())
        ->assertRedirect(Filament::getLoginUrl());
});
