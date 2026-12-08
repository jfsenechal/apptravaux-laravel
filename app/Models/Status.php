<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\StatusFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Status extends Model
{
    /** @use HasFactory<StatusFactory> */
    use HasFactory;

    /**
     * @return HasMany<Intervention, $this>
     */
    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_initial' => 'boolean',
        ];
    }
}
