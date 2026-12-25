<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Models\Building;
use App\Models\Place;
use App\Models\Street;
use App\Models\Task;
use App\Models\Village;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Suggests the locations of tasks. A location stays a free text: new ones are
 * added to the places so they are suggested next time.
 */
final readonly class TaskLocationService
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
     * Finds the locations containing every typed word, whatever the case and accents. The typed
     * text comes last, so a new location or a house number can be chosen too.
     *
     * @return list<string>
     */
    public function search(string $search, int $limit = 50): array
    {
        $search = Str::squish($search);

        if ($search === '') {
            return [];
        }

        $key = $this->key($search);
        $matches = collect($this->suggestions())
            ->filter(fn (string $name): bool => Str::containsAll($this->key($name), explode(' ', $key)))
            ->sortByDesc(fn (string $name): bool => $this->key($name) === $key)
            ->take($limit);

        return $matches
            ->when(
                ! $matches->contains(fn (string $name): bool => $this->key($name) === $key),
                fn (Collection $matches): Collection => $matches->push($search),
            )
            ->values()
            ->all();
    }

    /**
     * Joins the typed locations, with their known spelling whatever the case, accents and spaces.
     *
     * @param  array<array-key, string|null>  $locations
     */
    public function canonicalize(array $locations): ?string
    {
        $location = $this->split(implode(Task::LOCATION_SEPARATOR, $locations))
            ->map(fn (string $location): string => $this->findKnown($location) ?? $location)
            ->unique(fn (string $location): string => $this->key($location))
            ->implode(Task::LOCATION_SEPARATOR);

        return $location === '' ? null : $location;
    }

    /**
     * Adds the unknown locations to the places, except the house numbers of known streets and
     * the locations the entry already had.
     */
    public function remember(?string $locations, ?string $previousLocations = null): void
    {
        $this->split($locations)
            ->diff($this->split($previousLocations))
            ->reject(fn (string $location): bool => $this->findKnown($location) !== null || $this->isNumberedStreet($location))
            ->each(fn (string $location): Place => Place::query()->createOrFirst(['name' => $location]));
    }

    /**
     * @return Collection<int, non-empty-string>
     */
    public function split(?string $locations): Collection
    {
        return collect(explode(mb_trim(Task::LOCATION_SEPARATOR), (string) $locations))
            ->map(fn (string $location): string => Str::squish($location))
            ->reject(fn (string $location): bool => $location === '')
            ->values();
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
