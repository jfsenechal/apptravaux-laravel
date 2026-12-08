<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlanningEntryDateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PlanningEntryDate extends Model
{
    /** @use HasFactory<PlanningEntryDateFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d';

    /**
     * @return BelongsTo<PlanningEntry, $this>
     */
    public function planningEntry(): BelongsTo
    {
        return $this->belongsTo(PlanningEntry::class);
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
