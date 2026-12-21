<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;

it('renders the custom page for unknown urls', function () {
    get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('Page introuvable')
        ->assertSee('Retour au tableau de bord');
});

it('renders the custom page for aborted requests', function (int $status, string $title) {
    Route::get('/_test/abort', fn () => abort($status));

    get('/_test/abort')
        ->assertStatus($status)
        ->assertSee($title);
})->with([
    'forbidden' => [403, 'Accès refusé'],
    'session expired' => [419, 'Session expirée'],
    'maintenance' => [503, 'Maintenance en cours'],
]);

it('renders the custom page for server errors without leaking details', function () {
    config(['app.debug' => false]);

    Route::get('/_test/boom', fn () => throw new RuntimeException('secret failure detail'));

    get('/_test/boom')
        ->assertInternalServerError()
        ->assertSee('Une erreur est survenue')
        ->assertDontSee('secret failure detail');
});
