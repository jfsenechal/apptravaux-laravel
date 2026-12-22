<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @include('pdf.partials.styles')

        .intervention {
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            margin-bottom: 16px;
            overflow: hidden;
        }
        .intervention + .intervention { break-before: auto; }

        .card-head {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 10px 14px;
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
            break-inside: avoid;
        }
        .card-head .number {
            flex: none;
            font-size: 9px;
            font-weight: bold;
            color: #db2777;
            background: #fdf2f8;
            border: 1px solid #fbcfe8;
            border-radius: 4px;
            padding: 2px 7px;
            margin-top: 2px;
        }
        .card-head h2 { flex: 1; font-size: 13px; line-height: 1.3; margin: 0; color: #111827; }

        .badges { display: flex; flex-wrap: wrap; gap: 5px; padding: 10px 14px 0; }
        .card-body { padding: 0 14px 12px; }

        .details {
            margin: 10px 14px 0;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px 16px;
            padding-bottom: 10px;
            margin-bottom: 4px;
            border-bottom: 1px dashed #e5e7eb;
            break-inside: avoid;
        }
        .label {
            display: block;
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #6b7280;
        }
        .value { color: #111827; }
        .card-top { break-inside: avoid; }

        .section { margin-top: 10px; }
        .section h3 {
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #db2777;
            margin: 0 0 3px;
        }
        .text { white-space: pre-line; overflow-wrap: anywhere; }

        .timeline { margin: 4px 0 0; padding: 0; list-style: none; }
        .timeline li {
            position: relative;
            padding: 0 0 8px 14px;
            border-left: 1px solid #e5e7eb;
            margin-left: 4px;
            break-inside: avoid;
        }
        .timeline li:last-child { padding-bottom: 0; }
        .timeline li::before {
            content: "";
            position: absolute;
            left: -4px;
            top: 4px;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #db2777;
        }
        .timeline .meta { font-size: 8.5px; color: #6b7280; }
        .timeline .meta strong { color: #374151; }
    </style>
</head>
<body>
    @php
        $priorityTone = fn (\App\Models\Priority $priority): string => match (true) {
            $priority->level >= 3 => 'tone-red',
            $priority->level === 2 => 'tone-amber',
            default => 'tone-gray',
        };
        $workflowTone = fn (\App\Enums\WorkflowState $state): string => match ($state->getColor()) {
            'success' => 'tone-green',
            'warning' => 'tone-amber',
            'danger' => 'tone-red',
            default => 'tone-blue',
        };
        $money = fn ($amount): string => number_format((float) $amount, 2, ',', ' ').' €';
        $tidy = fn (?string $text): string => mb_trim((string) preg_replace("/\n[ \t]*(\n[ \t]*)+/", "\n\n", str_replace("\r", '', (string) $text)));
    @endphp

    @include('pdf.partials.header', [
        'title' => $title,
        'count' => $interventions->count(),
        'countLabel' => $interventions->count() > 1 ? 'interventions' : 'intervention',
    ])

    @foreach ($interventions as $intervention)
        @php
            $details = [
                'Catégorie' => $intervention->category?->name,
                'Type' => $intervention->domain?->name,
                'Bâtiment' => $intervention->building?->name,
                'Service' => $intervention->service?->name,
                'Encodée par' => $intervention->creator?->name,
                'Introduite le' => $intervention->introduced_on?->format('d/m/Y'),
                'À réaliser le' => $intervention->execution_on?->format('d/m/Y'),
                'Résolue le' => $intervention->solved_on?->format('d/m/Y'),
                'Main d’œuvre' => (float) $intervention->labour_cost > 0 ? $money($intervention->labour_cost) : null,
                'Matériel' => (float) $intervention->material_cost > 0 ? $money($intervention->material_cost) : null,
            ];
        @endphp

        <article class="intervention">
            <div class="card-top">
                <div class="card-head">
                    <span class="number">N° {{ $intervention->id }}</span>
                    <h2>{{ $intervention->title }}</h2>
                </div>

                <div class="badges">
                    <span class="badge tone-blue"><span class="badge-label">État :</span> {{ $intervention->status->name }}</span>
                    <span class="badge {{ $priorityTone($intervention->priority) }}"><span class="badge-label">Priorité :</span> {{ $intervention->priority->name }}</span>
                    <span class="badge {{ $workflowTone($intervention->workflow_state) }}">{{ $intervention->workflow_state->getLabel() }}</span>
                    @if ($intervention->needs_visit)
                        <span class="badge tone-amber">Visite nécessaire</span>
                    @endif
                    @if ($intervention->is_assigned_to_private)
                        <span class="badge tone-gray">Confiée au privé</span>
                    @endif
                    @if ($intervention->is_archived)
                        <span class="badge tone-gray">Archivée</span>
                    @endif
                </div>

                <div class="details">
                    @foreach (array_filter($details, filled(...)) as $label => $value)
                        <div>
                            <span class="label">{{ $label }}</span>
                            <span class="value">{{ $value }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card-body">
                <section class="section">
                    <h3>Description</h3>
                    <div class="text">{{ $tidy($intervention->description) }}</div>
                </section>

                @if (filled($intervention->assignment))
                    <section class="section">
                        <h3>Affectation</h3>
                        <div class="text">{{ $tidy($intervention->assignment) }}</div>
                    </section>
                @endif

                @if (filled($intervention->solution))
                    <section class="section">
                        <h3>Solution</h3>
                        <div class="text">{{ $tidy($intervention->solution) }}</div>
                    </section>
                @endif

                @if ($intervention->followUps->isNotEmpty())
                    <section class="section">
                        <h3>Derniers suivis</h3>
                        <ul class="timeline">
                            @foreach ($intervention->followUps as $followUp)
                                <li>
                                    <div class="meta">
                                        {{ $followUp->created_at?->format('d/m/Y à H:i') }}
                                        @if ($followUp->author) — <strong>{{ $followUp->author->name }}</strong>@endif
                                    </div>
                                    <div class="text">{{ $tidy($followUp->content) }}</div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </article>
    @endforeach
</body>
</html>
