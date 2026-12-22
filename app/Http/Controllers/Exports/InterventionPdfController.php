<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Http\Controllers\Controller;
use App\Models\Intervention;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

final class InterventionPdfController extends Controller
{
    private const int MAX_IDS = 500;

    public function __invoke(Request $request): PdfBuilder
    {
        /** @var User $user */
        $user = $request->user();

        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn (string $id): string => mb_trim($id))
            ->filter(fn (string $id): bool => ctype_digit($id))
            ->map(fn (string $id): int => (int) $id)
            ->unique()
            ->values();

        abort_if($ids->isEmpty() || $ids->count() > self::MAX_IDS, 422, 'Identifiants invalides.');

        $interventions = Intervention::query()
            ->visibleTo($user)
            ->whereKey($ids->all())
            ->with([
                'status',
                'priority',
                'category',
                'domain',
                'building',
                'service',
                'creator',
                'followUps' => fn ($query) => $query->with('author')->latest('id')->limit(10),
            ])
            ->orderBy('id')
            ->get();

        abort_if($interventions->isEmpty(), 404);

        return Pdf::view('pdf.interventions', [
            'interventions' => $interventions,
            'title' => 'Interventions',
        ])
            ->format('a4')
            ->margins(top: 12, right: 12, bottom: 16, left: 12, unit: 'mm')
            ->footerView('pdf.footer', ['title' => 'Interventions'])
            ->name('interventions-'.now()->format('Y-m-d').'.pdf')
            ->download();
    }
}
