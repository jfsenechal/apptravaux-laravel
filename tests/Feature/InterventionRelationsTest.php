<?php

declare(strict_types=1);

use App\Enums\DayPeriod;
use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Filament\Resources\Interventions\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Interventions\RelationManagers\FollowUpsRelationManager;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Document;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\Task;
use App\Models\User;
use App\Notifications\Interventions\FollowUpAdded;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelTo;
use function Pest\Livewire\livewire;

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');

    $this->admin = User::factory()->admin()->create();
    $this->redacteur = User::factory()->redacteur()->create();
    $this->contributeur = User::factory()->contributeur()->create();
    $this->intervention = Intervention::factory()->create(['user_id' => $this->contributeur->id]);
});

function relationManager(string $class, Intervention $intervention): Livewire\Features\SupportTesting\Testable
{
    return livewire($class, [
        'ownerRecord' => $intervention,
        'pageClass' => ViewIntervention::class,
    ]);
}

function fakePdf(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
}

function uploadDocument(Intervention $intervention, UploadedFile $file): Livewire\Features\SupportTesting\Testable
{
    return relationManager(DocumentsRelationManager::class, $intervention)
        ->callAction(TestAction::make(CreateAction::class)->table(), data: ['file_path' => $file]);
}

it('adds a follow-up, touches the intervention and informs admins and redacteurs', function () {
    travelTo('2026-03-10 09:00:00');
    $this->intervention->touch();
    travelTo('2026-03-10 10:30:00');

    actingAs($this->contributeur);

    relationManager(FollowUpsRelationManager::class, $this->intervention)
        ->assertOk()
        ->callAction(TestAction::make(CreateAction::class)->table(), data: ['content' => 'Matériel commandé'])
        ->assertHasNoFormErrors();

    expect(FollowUp::query()->sole())
        ->user_id->toBe($this->contributeur->id)
        ->content->toBe('Matériel commandé')
        ->and($this->intervention->refresh()->updated_at->format('H:i'))->toBe('10:30');

    Notification::assertSentTo([$this->admin, $this->redacteur], FollowUpAdded::class);
    Notification::assertNotSentTo($this->contributeur, FollowUpAdded::class);
});

it('hides the follow-up creation for lecteurs', function () {
    actingAs(User::factory()->lecteur()->create());

    relationManager(FollowUpsRelationManager::class, $this->intervention)
        ->assertActionHidden(TestAction::make(CreateAction::class)->table());
});

it('lets authors edit only their own follow-ups', function () {
    $own = FollowUp::factory()->for($this->intervention)->create(['user_id' => $this->contributeur->id]);
    $foreign = FollowUp::factory()->for($this->intervention)->create(['user_id' => $this->admin->id]);

    actingAs($this->contributeur);

    relationManager(FollowUpsRelationManager::class, $this->intervention)
        ->loadTable()
        ->assertActionVisible(TestAction::make(EditAction::class)->table($own))
        ->assertActionHidden(TestAction::make(EditAction::class)->table($foreign));
});

it('stores an uploaded document under the intervention folder', function () {
    actingAs($this->contributeur);

    uploadDocument($this->intervention, fakePdf('plan.pdf'))
        ->assertHasNoFormErrors();

    $document = Document::query()->sole();

    expect($document)
        ->original_name->toBe('plan.pdf')
        ->mime_type->toBe('application/pdf')
        ->user_id->toBe($this->contributeur->id)
        ->and($document->size)->toBeGreaterThan(0)
        ->and($document->file_path)->toStartWith('interventions/'.$this->intervention->id.'/');

    Storage::disk('local')->assertExists($document->file_path);
});

it('rejects documents larger than 7 MB', function () {
    actingAs($this->contributeur);

    uploadDocument($this->intervention, UploadedFile::fake()->create('big.pdf', 8 * 1024, 'application/pdf'))
        ->assertHasFormErrors(['file_path']);

    expect(Document::query()->count())->toBe(0);
});

it('removes the file when a document is deleted', function () {
    actingAs($this->contributeur);
    uploadDocument($this->intervention, fakePdf('plan.pdf'));
    $document = Document::query()->sole();

    relationManager(DocumentsRelationManager::class, $this->intervention)
        ->loadTable()
        ->callAction(TestAction::make(DeleteAction::class)->table($document));

    $this->assertModelMissing($document);
    Storage::disk('local')->assertMissing($document->file_path);
});

it('removes all files when the intervention is deleted', function () {
    actingAs($this->contributeur);
    uploadDocument($this->intervention, fakePdf('plan.pdf'));
    uploadDocument($this->intervention, fakePdf('devis.pdf'));
    $paths = Document::query()->pluck('file_path');

    $this->intervention->delete();

    expect(Document::query()->count())->toBe(0);
    $paths->each(fn (string $path) => Storage::disk('local')->assertMissing($path));
});

it('downloads documents only for users who can view the intervention', function () {
    $document = Document::factory()->for($this->intervention)->create([
        'user_id' => $this->contributeur->id,
        'file_path' => 'interventions/'.$this->intervention->id.'/abc.pdf',
        'original_name' => 'plan.pdf',
    ]);
    Storage::disk('local')->put($document->file_path, 'pdf-content');

    actingAs(User::factory()->contributeur()->create());
    $this->get(route('documents.download', $document))->assertForbidden();

    actingAs($this->contributeur);
    $response = $this->get(route('documents.download', $document))->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('plan.pdf');
});

it('hides documents of pending items from lecteurs', function () {
    $pending = Intervention::factory()->inState(WorkflowState::AdminChecking)->create();
    $document = Document::factory()->for($pending)->create();

    actingAs(User::factory()->lecteur()->create());

    $this->get(route('documents.download', $document))->assertForbidden();
});

it('shows images and PDFs inline only to users who can view the intervention', function (string $mimeType) {
    $document = Document::factory()->for($this->intervention)->create(['mime_type' => $mimeType]);
    Storage::disk('local')->put($document->file_path, 'content');

    actingAs(User::factory()->contributeur()->create());
    $this->get(route('documents.preview', $document))->assertForbidden();

    actingAs($this->contributeur);
    $response = $this->get(route('documents.preview', $document))
        ->assertOk()
        ->assertHeader('Content-Type', $mimeType)
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toStartWith('inline');
})->with(['image/png', 'application/pdf']);

it('only offers other files as a download', function () {
    $document = Document::factory()->for($this->intervention)->create([
        'file_path' => 'interventions/'.$this->intervention->id.'/devis.docx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ]);
    Storage::disk('local')->put($document->file_path, 'content');
    actingAs($this->admin);

    $this->get(route('documents.preview', $document))->assertNotFound();
});

it('answers not found when the stored file is missing', function (string $route) {
    $document = Document::factory()->for($this->intervention)->create(['mime_type' => 'image/jpeg']);
    actingAs($this->admin);

    $this->get(route($route, $document))->assertNotFound();
})->with(['documents.preview', 'documents.download']);

it('shows the documents of an intervention on its page', function () {
    $photo = Document::factory()->for($this->intervention)->create(['original_name' => 'fuite.jpg', 'mime_type' => 'image/jpeg']);
    $plan = Document::factory()->for($this->intervention)->create(['original_name' => 'plan.pdf']);
    $quote = Document::factory()->for($this->intervention)->create(['original_name' => 'devis.xlsx', 'mime_type' => 'application/vnd.ms-excel']);
    actingAs($this->admin);

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->assertSchemaComponentVisible('documents')
        ->assertSeeHtml('src="'.e(route('documents.preview', $photo)).'"')
        ->assertSeeHtml('src="'.e(route('documents.preview', $plan)).'"')
        ->assertDontSeeHtml(e(route('documents.preview', $quote)))
        ->assertSeeHtml(e(route('documents.download', $quote)));
});

it('hides the documents section when there is none', function () {
    actingAs($this->admin);

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->assertDontSee('fuite.jpg')
        ->assertSchemaComponentHidden('documents');
});

it('links to the tasks of an intervention on its page', function () {
    $task = Task::factory()->create(['description' => 'Suite plantation', 'date' => '2026-12-21', 'period' => DayPeriod::FullDay]);
    $task->interventions()->attach($this->intervention);
    actingAs($this->admin);

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->assertSchemaComponentVisible('tasks')
        ->assertSee('21/12/2026 (Toute la journée) — Suite plantation')
        ->assertSeeHtml(e(TaskResource::getUrl('view', ['record' => $task])));
});

it('hides the tasks section from users without access to the tasks', function () {
    Task::factory()->create(['description' => 'Suite plantation'])->interventions()->attach($this->intervention);
    actingAs($this->redacteur);

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->assertSchemaComponentHidden('tasks')
        ->assertDontSee('Suite plantation');
});

it('adds a follow-up from the header of the page and reloads the tabs', function () {
    actingAs($this->contributeur);

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->callAction('addFollowUp', data: ['content' => 'Matériel commandé'])
        ->assertHasNoFormErrors()
        ->assertDispatched(ViewIntervention::RELATIONS_UPDATED);

    expect(FollowUp::query()->sole())
        ->user_id->toBe($this->contributeur->id)
        ->content->toBe('Matériel commandé');
    Notification::assertSentTo($this->admin, FollowUpAdded::class);
});

it('adds a document from the header of the page and shows it at once', function () {
    actingAs($this->contributeur);

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->callAction('addDocument', data: ['file_path' => fakePdf('plan.pdf')])
        ->assertHasNoFormErrors()
        ->assertDispatched(ViewIntervention::RELATIONS_UPDATED)
        ->assertSchemaComponentVisible('documents')
        ->assertSee('plan.pdf');

    $document = Document::query()->sole();
    expect($document)
        ->user_id->toBe($this->contributeur->id)
        ->original_name->toBe('plan.pdf')
        ->mime_type->toBe('application/pdf')
        ->and($document->file_path)->toStartWith('interventions/'.$this->intervention->id.'/');
    Storage::disk('local')->assertExists($document->file_path);
});

it('hides the header shortcuts from lecteurs', function () {
    actingAs(User::factory()->lecteur()->create());

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->assertActionHidden('addFollowUp')
        ->assertActionHidden('addDocument');
});

it('reloads the tabs when a header shortcut adds a record', function (string $relationManager, Closure $create) {
    actingAs($this->admin);
    $component = relationManager($relationManager, $this->intervention)->loadTable();
    $record = $create($this->intervention);

    $component->dispatch(ViewIntervention::RELATIONS_UPDATED)->assertCanSeeTableRecords([$record]);
})->with([
    'documents' => [DocumentsRelationManager::class, fn (Intervention $intervention): Document => Document::factory()->for($intervention)->create()],
    'follow-ups' => [FollowUpsRelationManager::class, fn (Intervention $intervention): FollowUp => FollowUp::factory()->for($intervention)->create()],
]);

it('keeps the line breaks of the description without rendering its HTML', function () {
    $this->intervention->update(['description' => "Fuite au toit\nSalle <b>B</b>", 'assignment' => null]);
    actingAs($this->admin);

    livewire(ViewIntervention::class, ['record' => $this->intervention->getRouteKey()])
        ->assertSeeHtml('Fuite au toit<br />')
        ->assertSeeHtml('Salle &lt;b&gt;B&lt;/b&gt;');
});
