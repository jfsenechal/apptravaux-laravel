<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Filament\Resources\Interventions\Pages\ViewIntervention;
use App\Filament\Resources\Interventions\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Interventions\RelationManagers\FollowUpsRelationManager;
use App\Models\Document;
use App\Models\FollowUp;
use App\Models\Intervention;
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
