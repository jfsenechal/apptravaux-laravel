<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Exports\PlanningMatrixXlsx;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlanningExportRequest;
use App\Services\Planning\PlanningExportService;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlanningXlsxController extends Controller
{
    public function __invoke(PlanningExportRequest $request, PlanningExportService $exports, PlanningMatrixXlsx $matrix): BinaryFileResponse
    {
        abort_unless(in_array($request->mode(), ['month', 'year'], true), 422, "L'export Excel est disponible par mois ou par année.");

        [$from, $to] = $request->period();

        $path = $matrix->build(
            $exports->entriesFor($request->category(), $request->team(), $from, $to),
            sprintf('Planning %s — %s', $request->subject(), $request->periodTitle()),
        );

        return response()
            ->download($path, sprintf('planning-%s-%s.xlsx', Str::slug($request->subject()), $request->periodLabel()))
            ->deleteFileAfterSend();
    }
}
