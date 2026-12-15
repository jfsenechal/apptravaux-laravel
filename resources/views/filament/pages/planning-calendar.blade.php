@use('App\Filament\Resources\PlanningEntries\PlanningEntryResource')
@use('Filament\Support\Icons\Heroicon')

<x-filament-panels::page>
    <div class="overflow-hidden rounded-xl bg-gray-200 ring-1 ring-gray-200 dark:bg-white/10 dark:ring-white/10">
        <div class="hidden gap-px pb-px lg:grid lg:grid-cols-7" aria-hidden="true">
            @foreach (array_slice($days, 0, 7) as $day)
                <div class="bg-gray-50 px-2 py-2 text-center text-sm font-medium text-gray-700 dark:bg-gray-900 dark:text-gray-300">
                    {{ Str::ucfirst($day['date']->translatedFormat('l')) }}
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-px lg:grid-cols-7">
            @foreach ($days as $day)
                @php($dateLabel = $day['date']->translatedFormat('l j F Y'))

                <section
                    wire:key="day-{{ $day['date']->toDateString() }}"
                    aria-label="{{ $dateLabel }}"
                    @class([
                        'min-w-0 flex-col gap-2 p-2 lg:min-h-36',
                        'flex bg-white dark:bg-gray-900' => $day['isCurrentMonth'],
                        'hidden bg-gray-50 lg:flex dark:bg-gray-950' => ! $day['isCurrentMonth'],
                    ])
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            @class([
                                'text-sm font-semibold',
                                'rounded-md bg-primary-600 px-2 py-0.5 text-white' => $day['date']->isToday(),
                                'text-gray-950 dark:text-white' => ! $day['date']->isToday() && $day['isCurrentMonth'],
                                'text-gray-500 dark:text-gray-400' => ! $day['date']->isToday() && ! $day['isCurrentMonth'],
                            ])
                        >
                            <span class="lg:hidden">{{ Str::ucfirst($day['date']->translatedFormat('l')) }}</span>
                            {{ $day['date']->day }}
                        </span>

                        @if ($canCreate)
                            <x-filament::icon-button
                                :href="PlanningEntryResource::getUrl('create', ['date' => $day['date']->toDateString()])"
                                tag="a"
                                :icon="Heroicon::Plus"
                                size="sm"
                                :label="'Ajouter une tâche le '.$dateLabel"
                                tooltip="Ajouter une tâche"
                            />
                        @endif
                    </div>

                    @if ($day['entries'] !== [])
                        <ul class="flex flex-col gap-1">
                            @foreach ($day['entries'] as ['entry' => $entry, 'workers' => $workers])
                                <li wire:key="entry-{{ $entry->id }}">
                                    <a
                                        {{ \Filament\Support\generate_href_html(PlanningEntryResource::getUrl('view', ['record' => $entry])) }}
                                        title="{{ $entry->period->getLabel() }} : {{ $entry->description }}"
                                        class="block rounded-md bg-primary-50 px-2 py-1 text-xs font-medium break-words text-primary-800 hover:bg-primary-100 focus-visible:outline-2 focus-visible:outline-primary-600 dark:bg-primary-400/10 dark:text-primary-300 dark:hover:bg-primary-400/20"
                                    >
                                        {{ $workers !== '' ? $workers : 'Aucun ouvrier' }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($day['absentees'] !== [])
                        <p class="mt-auto border-t border-gray-200 pt-2 text-xs break-words text-gray-600 dark:border-white/10 dark:text-gray-400">
                            <span class="font-semibold text-danger-700 dark:text-danger-400">Absents :</span>
                            {{ implode(', ', $day['absentees']) }}
                        </p>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
