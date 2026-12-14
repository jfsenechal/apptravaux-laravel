<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Part of the day a planning entry is scheduled for. The exact time is only known
 * from the workers' feedback (duration in minutes).
 */
enum DayPeriod: string implements HasLabel
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case FullDay = 'full_day';

    /**
     * Maps a legacy time range ("07:00:00", "12:00:00") to the period it covers.
     */
    public static function fromTimeRange(string $startsAt, string $endsAt): self
    {
        return match (true) {
            $endsAt <= '13:00:00' => self::Morning,
            $startsAt >= '12:00:00' => self::Afternoon,
            default => self::FullDay,
        };
    }

    /**
     * Two periods of the same day overlap unless one is the morning and the other the afternoon.
     *
     * @return list<self>
     */
    public function overlappingPeriods(): array
    {
        return match ($this) {
            self::Morning => [self::Morning, self::FullDay],
            self::Afternoon => [self::Afternoon, self::FullDay],
            self::FullDay => self::cases(),
        };
    }

    /**
     * Expected duration used until the workers report the real one.
     */
    public function plannedMinutes(): int
    {
        return match ($this) {
            self::Morning => 5 * 60,
            self::Afternoon => 4 * 60,
            self::FullDay => 9 * 60,
        };
    }

    public function sortOrder(): int
    {
        return match ($this) {
            self::Morning, self::FullDay => 1,
            self::Afternoon => 2,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Morning => 'Matin',
            self::Afternoon => 'Après-midi',
            self::FullDay => 'Toute la journée',
        };
    }
}
