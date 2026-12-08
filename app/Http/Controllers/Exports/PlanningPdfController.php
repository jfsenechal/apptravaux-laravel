<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlanningExportRequest;
use App\Services\Planning\PlanningExportService;
use Illuminate\Support\Str;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

final class PlanningPdfController extends Controller
{
    public function __invoke(PlanningExportRequest $request, PlanningExportService $exports): PdfBuilder
    {
        abort_unless(in_array($request->mode(), ['day', 'month'], true), 422, 'Le PDF est disponible par jour ou par mois.');

        $team = $request->team();
        [$from, $to] = $request->period();

        return Pdf::view('pdf.planning', [
            'team' => $team,
            'title' => $request->periodTitle(),
            'entries' => $exports->entriesFor($team, $from, $to),
        ])
            ->landscape()
            ->format('a4')
            ->name(sprintf('planning-%s-%s.pdf', Str::slug($team->name), $request->periodLabel()))
            ->download();
    }
}
