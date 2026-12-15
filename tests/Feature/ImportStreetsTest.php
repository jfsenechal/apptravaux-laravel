<?php

declare(strict_types=1);

use App\Models\Street;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\artisan;

/**
 * @param  list<array<string, mixed>>  $rows
 */
function icarResponse(array $rows): mixed
{
    return Http::response(['features' => array_map(fn (array $row): array => ['attributes' => $row], $rows)]);
}

beforeEach(function () {
    $this->existing = Street::factory()->create(['name' => 'Ancienne rue']);
});

it('replaces the streets by those of ICAR with their villages', function () {
    Http::fake([
        '*/MapServer/3/query*' => icarResponse([['RUE_ID' => 1, 'RUE_NM' => 'Avenue de France']]),
        '*/MapServer/4/query*' => icarResponse([['RUE_ID' => 2, 'RUE_NM' => 'Rue de la Station'], ['RUE_ID' => 3, 'RUE_NM' => 'So Fagne']]),
        '*/MapServer/1/query*' => icarResponse([
            ['RUE_ID' => 1, 'ZONE_ADRES' => 'Marche-en-Famenne'],
            ['RUE_ID' => 2, 'ZONE_ADRES' => 'Waha'],
            ['RUE_ID' => 2, 'ZONE_ADRES' => 'Marloie'],
        ]),
    ]);

    artisan('app:import-streets')->expectsOutputToContain('4 rues importées')->assertSuccessful();

    expect(Street::query()->orderBy('icar_id')->orderBy('village')->get()->map->label->all())->toBe([
        'Avenue de France (Marche-en-Famenne)',
        'Rue de la Station (Marloie)',
        'Rue de la Station (Waha)',
        'So Fagne',
    ]);
});

it('keeps the current streets when ICAR fails', function (Closure $response) {
    Http::fake(['geoservices.wallonie.be/*' => $response()]);

    artisan('app:import-streets')->assertFailed();

    expect(Street::query()->sole()->is($this->existing))->toBeTrue();
})->with([
    'server error' => [fn () => Http::response(status: 503)],
    'connection failure' => [fn () => Http::failedConnection()],
    'error with a 200 status' => [fn () => Http::response(['error' => ['message' => 'Invalid query']])],
    'no street' => [fn () => icarResponse([])],
    'truncated response' => [fn () => Http::response(['features' => [], 'exceededTransferLimit' => true])],
]);
