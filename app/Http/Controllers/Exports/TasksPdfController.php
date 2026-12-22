<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaskExportRequest;
use App\Services\Tasks\TaskExportService;
use Illuminate\Support\Str;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

final class TasksPdfController extends Controller
{
    public function __invoke(TaskExportRequest $request, TaskExportService $exports): PdfBuilder
    {
        abort_unless(in_array($request->mode(), ['day', 'month'], true), 422, 'Le PDF est disponible par jour ou par mois.');

        [$from, $to] = $request->period();

        return Pdf::view('pdf.tasks', [
            'subject' => $request->subject(),
            'title' => $request->periodTitle(),
            'entries' => $exports->entriesFor($request->team(), $from, $to),
        ])
            ->landscape()
            ->format('a4')
            ->margins(top: 12, right: 12, bottom: 16, left: 12, unit: 'mm')
            ->footerView('pdf.footer', ['title' => 'Tâches — '.$request->periodTitle()])
            ->name(sprintf('taches-%s-%s.pdf', Str::slug($request->subject()), $request->periodLabel()))
            ->download();
    }
}
