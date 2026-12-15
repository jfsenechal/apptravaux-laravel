<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Enums\WorkflowState;
use App\Filament\Exports\InterventionExporter;
use App\Filament\Resources\Interventions\Pages\ListInterventions;
use App\Models\Employee;
use App\Models\Intervention;
use App\Models\PlanningCategory;
use App\Models\PlanningEntry;
use App\Models\Team;
use App\Models\User;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Testing\TestAction;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    Pdf::fake();
});

/**
 * The PDF fake does not render responded PDFs: render the recorded view to inspect its content.
 */
function renderedPdf(PdfBuilder $pdf): string
{
    return view($pdf->viewName, $pdf->viewData)->render();
}

describe('intervention PDF', function () {
    beforeEach(function () {
        $this->c1 = User::factory()->contributeur()->create();
        $this->redacteur = User::factory()->redacteur()->create();
        $this->i1 = Intervention::factory()->create(['title' => 'Remplacer la vitre du hall']);
        $this->i2 = Intervention::factory()->inState(WorkflowState::AuteurChecking)->create([
            'title' => 'Réparer la clôture du parc',
            'user_id' => $this->c1->id,
        ]);
        $this->i3 = Intervention::factory()->inState(WorkflowState::AdminChecking)->create(['title' => 'Peindre le préau']);
    });

    it('returns 404 when none of the requested items is visible', function () {
        actingAs($this->c1);

        $this->get(route('exports.interventions.pdf', ['ids' => "{$this->i1->id},{$this->i3->id}"]))->assertNotFound();
    });

    it('rejects an invalid id list', function () {
        $this->get(route('exports.interventions.pdf', ['ids' => 'abc']))->assertUnprocessable();
    });

    it('renders the requested interventions for an admin', function () {
        $this->get(route('exports.interventions.pdf', ['ids' => "{$this->i1->id},{$this->i3->id}"]))->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => $pdf->viewName === 'pdf.interventions'
            && $pdf->isDownload()
            && str_contains(renderedPdf($pdf), $this->i1->title)
            && str_contains(renderedPdf($pdf), $this->i3->title));
    });

    it('silently drops items the user cannot view', function () {
        actingAs($this->redacteur);

        $this->get(route('exports.interventions.pdf', ['ids' => "{$this->i1->id},{$this->i2->id}"]))->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => $pdf->isDownload()
            && $pdf->viewData['interventions']->modelKeys() === [$this->i1->id]);
    });
});

describe('planning exports', function () {
    beforeEach(function () {
        $this->category = PlanningCategory::factory()->create(['name' => 'Espaces verts']);
        $this->otherCategory = PlanningCategory::factory()->create(['name' => 'Voirie']);
        $this->crew = Team::factory()->create(['name' => 'Equipe Leroy - Rob']);
        $this->e1 = Employee::factory()->create(['last_name' => 'Dupont', 'first_name' => 'Alain']);
        $this->e2 = Employee::factory()->create(['last_name' => 'Martin', 'first_name' => 'Bruno']);
        $this->planner = User::factory()->planning()->create();

        $entry = function (PlanningCategory $category, ?Team $team, string $date, array $employees, DayPeriod $period, ?int $durationMinutes, string $description): PlanningEntry {
            $entry = PlanningEntry::factory()->create([
                'planning_category_id' => $category->id,
                'team_id' => $team?->id,
                'date' => $date,
                'period' => $period,
                'duration_minutes' => $durationMinutes,
                'description' => $description,
            ]);

            $entry->employees()->attach(collect($employees)->pluck('id'));

            return $entry;
        };

        // E1: 9h expected for the full day without feedback + 3.5h reported = 12.5h.
        $this->hedges = $entry($this->category, $this->crew, '2026-04-20', [$this->e1, $this->e2], DayPeriod::Afternoon, 210, 'Taille des haies');
        $this->mowing = $entry($this->category, null, '2026-04-14', [$this->e1], DayPeriod::FullDay, null, 'Tonte du stade');
        $this->march = $entry($this->category, null, '2026-03-31', [$this->e2], DayPeriod::Morning, null, 'Ramassage des feuilles');
        $this->otherCategoryEntry = $entry($this->otherCategory, $this->crew, '2026-04-15', [$this->e2], DayPeriod::Morning, null, 'Rebouchage des nids');
    });

    it('validates the planning PDF request', function (array $query, int $status) {
        actingAs($this->planner);

        $this->getJson(route('exports.planning.pdf', $query))->assertStatus($status);
    })->with([
        'year mode is not available' => fn () => [['category_id' => $this->category->id, 'mode' => 'year', 'year' => 2026], 422],
        'category is required' => [['mode' => 'month', 'month' => '2026-04'], 422],
        'month format' => fn () => [['category_id' => $this->category->id, 'mode' => 'month', 'month' => '04/2026'], 422],
    ]);

    it('forbids users without the planning role', function () {
        actingAs(User::factory()->contributeur()->create());

        $this->get(route('exports.planning.pdf', ['category_id' => $this->category->id, 'mode' => 'month', 'month' => '2026-04']))
            ->assertForbidden();
    });

    it('renders the monthly planning of a category', function () {
        actingAs($this->planner);

        $this->get(route('exports.planning.pdf', ['category_id' => $this->category->id, 'mode' => 'month', 'month' => '2026-04']))
            ->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => $pdf->viewName === 'pdf.planning'
            && $pdf->downloadName === 'planning-espaces-verts-2026-04.pdf'
            && $pdf->viewData['entries']->modelKeys() === [$this->mowing->id, $this->hedges->id]
            && str_contains(renderedPdf($pdf), 'Tonte du stade'));
    });

    it('renders the daily planning of a category', function () {
        actingAs($this->planner);

        $this->get(route('exports.planning.pdf', ['category_id' => $this->category->id, 'mode' => 'day', 'date' => '2026-04-20']))
            ->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => $pdf->viewData['entries']->modelKeys() === [$this->hedges->id]);
    });

    it('limits the planning of a category to a team', function () {
        actingAs($this->planner);

        $this->get(route('exports.planning.pdf', ['category_id' => $this->category->id, 'team_id' => $this->crew->id, 'mode' => 'month', 'month' => '2026-04']))
            ->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => $pdf->downloadName === 'planning-espaces-verts-equipe-leroy-rob-2026-04.pdf'
            && $pdf->viewData['entries']->modelKeys() === [$this->hedges->id]);
    });

    it('rejects the daily mode for the spreadsheet', function () {
        actingAs($this->planner);

        $this->getJson(route('exports.planning.xlsx', ['category_id' => $this->category->id, 'mode' => 'day', 'date' => '2026-04-20']))
            ->assertUnprocessable();
    });

    it('builds the monthly planning matrix', function () {
        actingAs($this->planner);

        $response = $this->get(route('exports.planning.xlsx', ['category_id' => $this->category->id, 'mode' => 'month', 'month' => '2026-04']))
            ->assertOk()
            ->assertDownload('planning-espaces-verts-2026-04.xlsx');

        $baseResponse = $response->baseResponse;
        expect($baseResponse)->toBeInstanceOf(BinaryFileResponse::class);

        $reader = new Reader;
        $reader->open($baseResponse->getFile()->getPathname());

        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            break;
        }
        $reader->close();

        // The reader skips the empty spacer row: locate the header by content.
        $titleRow = $rows[0];
        $headerIndex = array_search('Date', array_column($rows, 0), true);
        $header = $rows[$headerIndex];
        $dataRows = array_slice($rows, $headerIndex + 1, -1);
        $totalRow = end($rows);

        $e1Column = array_search('Dupont Alain', $header, true);
        $e2Column = array_search('Martin Bruno', $header, true);

        expect($titleRow[0])->toBe('Planning Espaces verts — 04/2026')
            ->and($e1Column)->toBe(6)
            ->and($e2Column)->toBe(7)
            ->and($dataRows)->toHaveCount(2)
            ->and($dataRows[0][0])->toBe('14/04/2026')
            ->and($dataRows[0][1])->toBe('Toute la journée')
            ->and($dataRows[0][2])->toBe('Tonte du stade')
            ->and($dataRows[0][3])->toBe('Rue du Parc 12')
            ->and($dataRows[0][$e1Column])->toEqual(1)
            ->and($dataRows[0][$e2Column])->toBe('')
            ->and($dataRows[1][2])->toBe('Taille des haies')
            ->and($totalRow[0])->toBe('Total heures')
            ->and((float) $totalRow[$e1Column])->toBe(12.5)
            ->and((float) $totalRow[$e2Column])->toBe(3.5);
    });
});

it('offers the spreadsheet export of interventions', function () {
    livewire(ListInterventions::class)
        ->assertActionExists(TestAction::make(ExportAction::class)->table());

    $labels = collect(InterventionExporter::getColumns())
        ->map(fn (ExportColumn $column): string => $column->getLabel())
        ->all();

    expect($labels)->toContain('Numéro', 'Intitulé', 'Bâtiment');
});
