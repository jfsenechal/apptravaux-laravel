<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Planning {{ $team->name }} — {{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #1f2937; margin: 0; }
        h1 { font-size: 16px; margin: 0 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 4px 5px; vertical-align: top; text-align: left; }
        th { background: #f3f4f6; }
        tr { page-break-inside: avoid; }
        .absent { color: #b91c1c; }
        .muted { color: #6b7280; }
        .nowrap { white-space: nowrap; }
    </style>
</head>
<body>
    <h1>Planning {{ $team->name }} — {{ $title }}</h1>

    @if ($entries->isEmpty())
        <p class="muted">Aucune tâche planifiée pour cette période.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Date(s)</th>
                    <th>Horaire</th>
                    <th>Durée</th>
                    <th>Lieu</th>
                    <th>Éligible</th>
                    <th>Ouvriers</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td class="nowrap">
                            @foreach ($entry->dates as $entryDate)
                                {{ $entryDate->date->format('d/m/Y') }}@if (! $loop->last)<br>@endif
                            @endforeach
                        </td>
                        <td class="nowrap">{{ $entry->time_range }}</td>
                        <td class="nowrap">{{ sprintf('%dh%02d', intdiv($entry->duration_minutes, 60), $entry->duration_minutes % 60) }}</td>
                        <td>
                            <strong>{{ $entry->village->name }}</strong><br>
                            {{ $entry->location_detail }}
                            @if ($entry->building)
                                <br><span class="muted">{{ $entry->building->name }}</span>
                            @endif
                        </td>
                        <td>{{ $entry->is_eligible ? 'Oui' : 'Non' }}</td>
                        <td>
                            @foreach ($entry->employees as $employee)
                                @php($absent = $entry->dates->contains(fn ($entryDate) => $employee->isAbsentOn($entryDate->date)))
                                <span @class(['absent' => $absent])>{{ $employee->full_name }}@if ($absent) (abs)@endif</span>@if (! $loop->last), @endif
                            @endforeach
                        </td>
                        <td>{{ $entry->description }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
