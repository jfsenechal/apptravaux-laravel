<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Tâches {{ $subject }} — {{ $title }}</title>
    <style>
        @include('pdf.partials.styles')

        .summary { display: flex; gap: 8px; margin-bottom: 16px; }
        .summary div {
            flex: 1;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 6px 10px;
        }
        .summary .label {
            display: block;
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #6b7280;
        }
        .summary strong { font-size: 13px; color: #111827; }

        .day { margin-bottom: 14px; }
        .day-head {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            padding: 5px 10px;
            background: #fdf2f8;
            border-left: 3px solid #db2777;
            border-radius: 0 4px 4px 0;
            break-after: avoid;
        }
        .day-head h2 { font-size: 11px; margin: 0; color: #111827; }
        .day-head h2::first-letter { text-transform: uppercase; }
        .day-head span { font-size: 8.5px; color: #6b7280; }

        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        th {
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: .06em;
            font-weight: normal;
            color: #6b7280;
            text-align: left;
            padding: 6px 8px 4px;
            border-bottom: 1px solid #e5e7eb;
        }
        td {
            padding: 6px 8px;
            vertical-align: top;
            border-bottom: 1px solid #f3f4f6;
        }
        tr { break-inside: avoid; }
        tbody tr:nth-child(even) td { background: #fafafa; }
        .col-period { width: 11%; }
        .col-duration { width: 8%; }
        .col-location { width: 18%; }
        .col-eligible { width: 9%; }
        .col-employees { width: 20%; }
        .nowrap { white-space: nowrap; }
        .muted { color: #9ca3af; }
        .description { white-space: pre-line; overflow-wrap: anywhere; }
        .employee { display: block; }
        .employee.absent { color: #b91c1c; }
        .employee.absent small { font-size: 7.5px; text-transform: uppercase; letter-spacing: .04em; }

        .empty {
            text-align: center;
            color: #6b7280;
            border: 1px dashed #d1d5db;
            border-radius: 6px;
            padding: 24px;
        }
    </style>
</head>
<body>
    @php
        $heading = $subject === 'complet' ? 'Toutes les équipes' : 'Équipe '.$subject;
        $minutes = (int) $entries->filter->hasFeedback()->sum('duration_minutes');
        $days = $entries->groupBy(fn (\App\Models\Task $entry): string => $entry->date->toDateString());
    @endphp

    @include('pdf.partials.header', [
        'title' => 'Tâches — '.$title,
        'subtitle' => $heading,
        'count' => $entries->count(),
        'countLabel' => $entries->count() > 1 ? 'tâches' : 'tâche',
    ])

    @if ($entries->isEmpty())
        <p class="empty">Aucune tâche pour cette période.</p>
    @else
        <div class="summary">
            <div><span class="label">Jours</span><strong>{{ $days->count() }}</strong></div>
            <div><span class="label">Tâches</span><strong>{{ $entries->count() }}</strong></div>
            <div><span class="label">Durée encodée</span><strong>{{ \App\Models\Task::formatMinutes($minutes) }}</strong></div>
            <div><span class="label">Éligibles</span><strong>{{ $entries->where('is_eligible', true)->count() }}</strong></div>
        </div>

        @foreach ($days as $dayEntries)
            @php($dayMinutes = (int) $dayEntries->filter->hasFeedback()->sum('duration_minutes'))
            <section class="day">
                <div class="day-head">
                    <h2>{{ $dayEntries->first()->date->locale('fr')->isoFormat('dddd D MMMM YYYY') }}</h2>
                    <span>
                        {{ $dayEntries->count() }} {{ $dayEntries->count() > 1 ? 'tâches' : 'tâche' }}
                        @if ($dayMinutes > 0) · {{ \App\Models\Task::formatMinutes($dayMinutes) }}@endif
                    </span>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th class="col-period">Période</th>
                            <th class="col-duration">Durée</th>
                            <th class="col-location">Lieux</th>
                            <th class="col-eligible">Éligible</th>
                            <th class="col-employees">Ouvriers</th>
                            <th>Description</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($dayEntries as $entry)
                            <tr>
                                <td class="nowrap">{{ $entry->period->getLabel() }}</td>
                                <td class="nowrap">
                                    @if ($entry->hasFeedback())
                                        {{ \App\Models\Task::formatMinutes($entry->duration_minutes) }}
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if (filled($entry->location))
                                        {{ $entry->location }}
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span @class(['badge', 'tone-green' => $entry->is_eligible, 'tone-gray' => ! $entry->is_eligible])>{{ $entry->is_eligible ? 'Oui' : 'Non' }}</span>
                                </td>
                                <td>
                                    @forelse ($entry->employees as $employee)
                                        @php($absent = $employee->isAbsentOn($entry->date))
                                        <span @class(['employee', 'absent' => $absent])>{{ $employee->full_name }}@if ($absent) <small>absent</small>@endif</span>
                                    @empty
                                        <span class="muted">—</span>
                                    @endforelse
                                </td>
                                <td class="description">{{ $entry->description }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach
    @endif
</body>
</html>
