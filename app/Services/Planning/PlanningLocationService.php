<?php

declare(strict_types=1);

namespace App\Services\Planning;

use App\Models\Building;
use App\Models\Place;
use App\Models\Street;
use App\Models\Village;
use Illuminate\Support\Str;

/**
 * Suggests the locations of planning entries. A location stays a free text: new ones are
 * added to the places so they are suggested next time.
 */
final readonly class PlanningLocationService
{
    /**
     * @return list<string>
     */
    public function suggestions(): array
    {
        return collect()
            ->concat(Village::query()->orderBy('name')->pluck('name'))
            ->concat(Building::query()->orderBy('name')->pluck('name'))
            ->concat(Place::query()->orderBy('name')->pluck('name'))
            ->concat(Street::query()->orderBy('name')->orderBy('village')->get()->map(fn (Street $street): string => $street->label))
            ->unique(fn (string $name): string => $this->key($name))
            ->values()
            ->all();
    }

    /**
     * Uses the known spelling of a location, whatever the case, accents and spaces typed.
     */
    public function canonicalize(?string $location): ?string
    {
        $location = Str::squish((string) $location);

        if ($location === '') {
            return null;
        }

        return $this->findKnown($location) ?? $location;
    }

    /**
     * Adds an unknown location to the places, except the house numbers of known streets.
     */
    public function remember(?string $location): void
    {
        if (blank($location) || $this->findKnown($location) !== null || $this->isNumberedStreet($location)) {
            return;
        }

        Place::query()->createOrFirst(['name' => $location]);
    }

    private function findKnown(string $location): ?string
    {
        $key = $this->key($location);

        return collect($this->suggestions())->first(fn (string $name): bool => $this->key($name) === $key)
            ?? $this->findStreet($key);
    }

    /**
     * Finds a street typed without its village. The village is only added when there is no doubt.
     */
    private function findStreet(string $key): ?string
    {
        $streets = Street::query()->get()->filter(fn (Street $street): bool => $this->key($street->name) === $key);

        return $streets->count() === 1 ? $streets->first()?->label : $streets->first()?->name;
    }

    /**
     * "Rue du Parc 12", "Rue du Parc, n°12 A", "Rue du Parc 12-14" or "Rue du Parc (Aye) 12".
     */
    private function isNumberedStreet(string $location): bool
    {
        if (preg_match('/^(.+?)[\s,]+(?:n[°ºo]?\.?\s*)?\d+\s?[a-z]?(?:\s?[-\/]\s?\d+\s?[a-z]?)*(?:\s*\([^)]*\))?$/iu', $location, $matches) !== 1) {
            return false;
        }

        $key = $this->key($matches[1]);

        return Street::query()->get()
            ->contains(fn (Street $street): bool => in_array($key, [$this->key($street->name), $this->key($street->label)], true));
    }

    private function key(string $name): string
    {
        return Str::lower(Str::ascii($name));
    }
}
