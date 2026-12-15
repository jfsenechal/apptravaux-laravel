<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\StreetFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Street of the municipality, copied from ICAR by `app:import-streets`. A street crossing two
 * villages has one row per village.
 */
final class Street extends Model
{
    /** @use HasFactory<StreetFactory> */
    use HasFactory;

    /**
     * "Rue du Parc (Aye)".
     *
     * @return Attribute<string, never>
     */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => $this->village === null ? $this->name : "{$this->name} ({$this->village})");
    }
}
