<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PlanningEntryFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PlanningEntry extends Model
{
    /** @use HasFactory<PlanningEntryFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Village, $this>
     */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<PlanningEntryDate, $this>
     */
    public function dates(): HasMany
    {
        return $this->hasMany(PlanningEntryDate::class)->orderBy('date');
    }

    /**
     * @return BelongsToMany<Employee, $this>
     */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class);
    }

    /**
     * @return Attribute<int, never>
     */
    protected function durationMinutes(): Attribute
    {
        return Attribute::get(function (): int {
            $start = CarbonImmutable::parse($this->starts_at);
            $end = CarbonImmutable::parse($this->ends_at);

            return (int) $start->diffInMinutes($end);
        });
    }

    /**
     * @return Attribute<non-falsy-string, never>
     */
    protected function timeRange(): Attribute
    {
        return Attribute::get(fn (): string => mb_substr((string) $this->starts_at, 0, 5).'–'.mb_substr((string) $this->ends_at, 0, 5));
    }

    protected function casts(): array
    {
        return [
            'is_eligible' => 'boolean',
        ];
    }
}
