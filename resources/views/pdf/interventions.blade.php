<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 12px; }
        .intervention { border: 1px solid #d1d5db; border-radius: 4px; padding: 10px 12px; margin-bottom: 14px; page-break-inside: avoid; }
        .intervention h2 { font-size: 14px; margin: 0 0 6px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .meta td { padding: 2px 6px 2px 0; vertical-align: top; }
        .meta td.label { color: #6b7280; white-space: nowrap; width: 1%; }
        .block-title { font-weight: bold; margin: 8px 0 2px; }
        .text { white-space: pre-line; }
        .follow-up { border-left: 3px solid #e5e7eb; padding-left: 6px; margin: 4px 0; }
        .follow-up small { color: #6b7280; }
    </style>
</head>
<body>
    <h1>{{ $title }} — {{ now()->format('d/m/Y') }}</h1>

    @foreach ($interventions as $intervention)
        <div class="intervention">
            <h2>N° {{ $intervention->id }} — {{ $intervention->title }}</h2>

            <table class="meta">
                <tr>
                    <td class="label">État</td><td>{{ $intervention->status->name }}</td>
                    <td class="label">Priorité</td><td>{{ $intervention->priority->name }}</td>
                    <td class="label">Validation</td><td>{{ $intervention->workflow_state->getLabel() }}</td>
                </tr>
                <tr>
                    <td class="label">Type</td><td>{{ $intervention->domain?->name ?? '—' }}</td>
                    <td class="label">Bâtiment</td><td>{{ $intervention->building?->name ?? '—' }}</td>
                    <td class="label">Service</td><td>{{ $intervention->service?->name ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="label">Introduite le</td><td>{{ $intervention->introduced_on?->format('d/m/Y') ?? '—' }}</td>
                    <td class="label">À réaliser le</td><td>{{ $intervention->execution_on?->format('d/m/Y') ?? '—' }}</td>
                    <td class="label">Encodé par</td><td>{{ $intervention->creator?->name ?? '—' }}</td>
                </tr>
            </table>

            <div class="block-title">Description</div>
            <div class="text">{{ $intervention->description }}</div>

            @if (filled($intervention->assignment))
                <div class="block-title">Affectation</div>
                <div class="text">{{ $intervention->assignment }}</div>
            @endif

            @if (filled($intervention->solution))
                <div class="block-title">Solution</div>
                <div class="text">{{ $intervention->solution }}</div>
            @endif

            @if ($intervention->followUps->isNotEmpty())
                <div class="block-title">Derniers suivis</div>
                @foreach ($intervention->followUps as $followUp)
                    <div class="follow-up">
                        <small>{{ $followUp->created_at?->format('d/m/Y H:i') }} — {{ $followUp->author?->name }}</small>
                        <div class="text">{{ $followUp->content }}</div>
                    </div>
                @endforeach
            @endif
        </div>
    @endforeach
</body>
</html>
