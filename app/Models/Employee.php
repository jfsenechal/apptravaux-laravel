<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

/**
 * Workers have no user account: they sign in to the mobile app with the shared code then pick
 * their name (see WorkerAccessCodeService), or with a personal PIN (see EmployeePinService).
 */
final class Employee extends Model implements AuthenticatableContract
{
    /** @use HasFactory<EmployeeFactory> */
    use Authenticatable, HasApiTokens, HasFactory;

    /**
     * @var list<string>
     */
    protected $hidden = [
        'pin_hash',
    ];

    /**
     * @return BelongsToMany<Team, $this>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class);
    }

    /**
     * @return HasMany<Absence, $this>
     */
    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class);
    }

    /**
     * @return BelongsToMany<PlanningEntry, $this>
     */
    public function planningEntries(): BelongsToMany
    {
        return $this->belongsToMany(PlanningEntry::class);
    }

    public function hasPin(): bool
    {
        return $this->pin_hash !== null;
    }

    public function isAbsentOn(CarbonInterface $date): bool
    {
        return $this->absences()->covering($date)->exists();
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => mb_trim("{$this->last_name} {$this->first_name}"));
    }
}
