<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlanningCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PlanningCategory extends Model
{
    /** @use HasFactory<PlanningCategoryFactory> */
    use HasFactory;

    /**
     * @return HasMany<PlanningEntry, $this>
     */
    public function planningEntries(): HasMany
    {
        return $this->hasMany(PlanningEntry::class);
    }
}
