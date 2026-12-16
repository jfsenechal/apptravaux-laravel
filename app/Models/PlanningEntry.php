<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DayPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PlanningEntryFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class PlanningEntry extends Model
{
    /** @use HasFactory<PlanningEntryFactory> */
    use HasFactory;

    /** Separates the places within the free-text location. */
    public const string LOCATION_SEPARATOR = ' ; ';

    public static function formatMinutes(int $minutes): string
    {
        return sprintf('%dh%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<PlanningCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PlanningCategory::class, 'planning_category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsToMany<Employee, $this>
     */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class);
    }

    /**
     * @return BelongsToMany<Intervention, $this>
     */
    public function interventions(): BelongsToMany
    {
        return $this->belongsToMany(Intervention::class);
    }

    public function hasFeedback(): bool
    {
        return $this->duration_minutes !== null;
    }

    /**
     * Stores the day only, so range filters match on every driver.
     * Reads still go through the `date` cast.
     *
     * @return Attribute<CarbonInterface, string>
     */
    protected function date(): Attribute
    {
        return Attribute::set(fn (mixed $value): string => CarbonImmutable::parse($value)->toDateString());
    }

    /**
     * Duration reported by the workers, or the period's expected duration until they report it.
     *
     * @return Attribute<int, never>
     */
    protected function effectiveMinutes(): Attribute
    {
        return Attribute::get(fn (): int => $this->duration_minutes ?? $this->period->plannedMinutes());
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'period' => DayPeriod::class,
            'duration_minutes' => 'integer',
            'is_eligible' => 'boolean',
        ];
    }
}
