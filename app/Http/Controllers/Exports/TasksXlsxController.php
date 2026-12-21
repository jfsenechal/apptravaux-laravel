<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Exports\TaskMatrixXlsx;
use App\Http\Controllers\Controller;
use App\Http\Requests\TaskExportRequest;
use App\Services\Tasks\TaskExportService;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class TasksXlsxController extends Controller
{
    public function __invoke(TaskExportRequest $request, TaskExportService $exports, TaskMatrixXlsx $matrix): BinaryFileResponse
    {
        abort_unless(in_array($request->mode(), ['month', 'year'], true), 422, "L'export Excel est disponible par mois ou par année.");

        [$from, $to] = $request->period();

        $path = $matrix->build(
            $exports->entriesFor($request->team(), $from, $to),
            sprintf('Tâches %s — %s', $request->subject(), $request->periodTitle()),
        );

        return response()
            ->download($path, sprintf('taches-%s-%s.xlsx', Str::slug($request->subject()), $request->periodLabel()))
            ->deleteFileAfterSend();
    }
}
