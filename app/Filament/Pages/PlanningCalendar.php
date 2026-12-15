<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Resources\PlanningEntries\PlanningEntryResource;
use App\Models\PlanningEntry;
use App\Services\Planning\PlanningCalendarService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use UnitEnum;

final class PlanningCalendar extends Page
{
    /**
     * Displayed month (Y-m); the current month when empty or invalid.
     */
    #[Url(as: 'mois')]
    public ?string $month = null;

    protected static ?string $slug = 'calendrier-planning';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Calendrier';

    protected static ?string $title = 'Calendrier du planning';

    protected string $view = 'filament.pages.planning-calendar';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', PlanningEntry::class);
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
            'days' => app(PlanningCalendarService::class)->daysFor($this->displayedMonth()),
            'canCreate' => PlanningEntryResource::canCreate(),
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
