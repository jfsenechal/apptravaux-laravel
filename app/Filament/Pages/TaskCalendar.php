<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use App\Services\Tasks\TaskCalendarService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use UnitEnum;

final class TaskCalendar extends Page
{
    /**
     * Displayed month (Y-m); the current month when empty or invalid.
     */
    #[Url(as: 'mois')]
    public ?string $month = null;

    protected static ?string $slug = 'calendrier-taches';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Calendrier';

    protected static ?string $title = 'Calendrier des tâches';

    protected string $view = 'filament.pages.task-calendar';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Task::class);
    }

    public function getSubheading(): string
    {
        return Str::ucfirst($this->displayedMonth()->translatedFormat('F Y'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previousMonth')
                ->label('Mois précédent')
                ->icon(Heroicon::ChevronLeft)
                ->color('gray')
                ->action(fn (): string => $this->month = $this->displayedMonth()->subMonth()->format('Y-m')),
            Action::make('currentMonth')
                ->label('Aujourd’hui')
                ->color('gray')
                ->action(fn (): null => $this->month = null),
            Action::make('nextMonth')
                ->label('Mois suivant')
                ->icon(Heroicon::ChevronRight)
                ->color('gray')
                ->action(fn (): string => $this->month = $this->displayedMonth()->addMonth()->format('Y-m')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'days' => app(TaskCalendarService::class)->daysFor($this->displayedMonth()),
            'canCreate' => TaskResource::canCreate(),
        ];
    }

    private function displayedMonth(): CarbonImmutable
    {
        if ($this->month !== null && CarbonImmutable::hasFormat($this->month, 'Y-m')) {
            return CarbonImmutable::parse($this->month.'-01');
        }

        return CarbonImmutable::today()->startOfMonth();
    }
}
