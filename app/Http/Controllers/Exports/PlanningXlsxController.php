<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Exports\PlanningMatrixXlsx;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlanningExportRequest;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlanningXlsxController extends Controller
{
    public function __invoke(PlanningExportRequest $request, PlanningMatrixXlsx $matrix): BinaryFileResponse
    {
        abort_unless(in_array($request->mode(), ['month', 'year'], true), 422, "L'export Excel est disponible par mois ou par année.");

        $team = $request->team();
        [$from, $to] = $request->period();

        $path = $matrix->build($team, $from, $to, $request->periodTitle());

        return response()
            ->download($path, sprintf('planning-%s-%s.xlsx', Str::slug($team->name), $request->periodLabel()))
            ->deleteFileAfterSend();
    }
}
