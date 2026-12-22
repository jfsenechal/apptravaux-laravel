<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DayPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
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
     * @return BelongsTo<TaskCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class, 'task_category_id');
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

    /**
     * The worker who sent the feedback from the mobile app, null when a planner entered it.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function feedbackEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'feedback_employee_id');
    }

    public function label(): string
    {
        return sprintf('%s (%s) — %s', $this->date->format('d/m/Y'), $this->period->getLabel(), $this->description);
    }

    public function hasFeedback(): bool
    {
        return $this->duration_minutes !== null;
    }

    /**
     * Workers only see the tasks they are assigned to; planners see every task.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User|Employee $viewer): void
    {
        if ($viewer instanceof Employee) {
            $query->whereHas('employees', fn (Builder $employees): Builder => $employees->whereKey($viewer->id));

            return;
        }

        if (! $viewer->canUseTasks()) {
            $query->whereRaw('1 = 0');
        }
    }

    /**
     * Eligible tasks whose day has come and whose real duration is still unknown.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function awaitingFeedback(Builder $query): void
    {
        $query->where('is_eligible', true)
            ->whereNull('duration_minutes')
            ->where('date', '<=', today()->toDateString());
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
