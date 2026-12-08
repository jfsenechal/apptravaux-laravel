<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PriorityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Priority extends Model
{
    /** @use HasFactory<PriorityFactory> */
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
            'level' => 'integer',
        ];
    }
}
