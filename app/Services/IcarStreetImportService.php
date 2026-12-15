<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Street;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Replaces the streets by those of ICAR, the Walloon address register.
 *
 * @see https://geoportail.wallonie.be/catalogue/041cabb9-0629-4b27-bd74-4b9936d64d05.html
 */
final class IcarStreetImportService
{
    private const string BASE_URL = 'https://geoservices.wallonie.be/arcgis/rest/services/DONNEES_BASE/ICAR_ADR_PT/MapServer';

    /** NIS code of Marche-en-Famenne. */
    private const string MUNICIPALITY = '83034';

    private const int ADDRESSES_LAYER = 1;

    /** Main roads and other streets are two separate layers. */
    private const array STREET_LAYERS = [3, 4];

    /**
     * Everything is fetched before the table is emptied, so a failure keeps the current streets.
     *
     * @return int number of rows written
     */
    public function run(): int
    {
        $streets = collect(self::STREET_LAYERS)
            ->flatMap(fn (int $layer): Collection => $this->query($layer, "COM_INS='".self::MUNICIPALITY."' AND RUE_FIN IS NULL", 'RUE_ID,RUE_NM'))
            ->unique('RUE_ID');

        // Only the addresses tell the village of a street.
        $villages = $this->query(self::ADDRESSES_LAYER, "COM_INS='".self::MUNICIPALITY."' AND ADR_FIN IS NULL", 'RUE_ID,ZONE_ADRES')
            ->whereNotNull('ZONE_ADRES')
            ->groupBy('RUE_ID')
            ->map(fn (Collection $addresses): array => $addresses->pluck('ZONE_ADRES')->unique()->sort()->values()->all());

        if ($streets->isEmpty() || $villages->isEmpty()) {
            throw new RuntimeException('ICAR n\'a renvoyé aucune rue : la table des rues n\'a pas été modifiée.');
        }

        $rows = $streets->flatMap(fn (array $street): array => array_map(fn (?string $village): array => [
            'icar_id' => $street['RUE_ID'],
            'name' => $street['RUE_NM'],
            'village' => $village,
            'created_at' => now(),
            'updated_at' => now(),
        ], $villages->get($street['RUE_ID'], [null])));

        DB::transaction(function () use ($rows): void {
            Street::query()->delete();
            Street::query()->insert($rows->all());
        });

        return $rows->count();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function query(int $layer, string $where, string $fields): Collection
    {
        $response = Http::connectTimeout(5)
            ->timeout(30)
            ->get(self::BASE_URL."/{$layer}/query", [
                'where' => $where,
                'outFields' => $fields,
                'returnDistinctValues' => 'true',
                'returnGeometry' => 'false',
                'f' => 'json',
            ])
            ->throw();

        // ArcGIS reports its errors with a 200 status.
        if (! is_array($response->json('features'))) {
            throw new RuntimeException('Réponse ICAR invalide : '.$response->json('error.message', 'format inattendu'));
        }

        if ($response->json('exceededTransferLimit') === true) {
            throw new RuntimeException('Réponse ICAR incomplète : trop de résultats.');
        }

        return collect($response->json('features'))->pluck('attributes');
    }
}
