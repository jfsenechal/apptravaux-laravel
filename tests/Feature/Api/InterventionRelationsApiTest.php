<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Models\Document;
use App\Models\Employee;
use App\Models\FollowUp;
use App\Models\Intervention;
use App\Models\User;
use App\Notifications\Interventions\FollowUpAdded;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    $this->contributeur = User::factory()->contributeur()->create();
    $this->intervention = Intervention::factory()->create(['user_id' => $this->contributeur->id]);
});

it('refuses the workers and the users who cannot see the intervention', function (Closure $account) {
    $pending = Intervention::factory()->inState(WorkflowState::AdminChecking)->create();
    Sanctum::actingAs($account());

    getJson("/api/v1/interventions/{$pending->id}/follow-ups")->assertForbidden();
    getJson("/api/v1/interventions/{$pending->id}/documents")->assertForbidden();
})->with([
    'worker' => fn (): Employee => Employee::factory()->create(),
    'lecteur' => fn (): User => User::factory()->lecteur()->create(),
]);

it('lists the follow-ups newest first, with what the user may do', function () {
    $old = FollowUp::factory()->for($this->intervention)->create(['user_id' => $this->contributeur->id, 'created_at' => '2026-03-01 08:00']);
    $recent = FollowUp::factory()->for($this->intervention)->create(['created_at' => '2026-03-02 08:00']);
    FollowUp::factory()->create();
    Sanctum::actingAs($this->contributeur);

    getJson("/api/v1/interventions/{$this->intervention->id}/follow-ups")
        ->assertOk()
        ->assertJsonPath('data.*.id', [$recent->id, $old->id])
        ->assertJsonPath('data.1.author', ['id' => $this->contributeur->id, 'name' => $this->contributeur->name])
        ->assertJsonPath('data.0.can_update', false)
        ->assertJsonPath('data.1.can_update', true);
});

it('adds a follow-up and informs admins and redacteurs', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($this->contributeur);

    postJson("/api/v1/interventions/{$this->intervention->id}/follow-ups", ['content' => 'Matériel commandé'])
        ->assertCreated()
        ->assertJsonPath('data.content', 'Matériel commandé')
        ->assertJsonPath('data.author.id', $this->contributeur->id);

    expect(FollowUp::query()->sole())
        ->intervention_id->toBe($this->intervention->id)
        ->user_id->toBe($this->contributeur->id);
    Notification::assertSentTo($admin, FollowUpAdded::class);
});

it('requires the text of a follow-up', function () {
    Sanctum::actingAs($this->contributeur);

    postJson("/api/v1/interventions/{$this->intervention->id}/follow-ups", ['content' => ''])->assertJsonValidationErrors('content');
});

it('does not let a lecteur add a follow-up or a document', function () {
    Sanctum::actingAs(User::factory()->lecteur()->create());

    postJson("/api/v1/interventions/{$this->intervention->id}/follow-ups", ['content' => 'Vu'])->assertForbidden();
    post("/api/v1/interventions/{$this->intervention->id}/documents", ['file' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertForbidden();
});

it('lets authors change and delete only their own follow-ups', function () {
    $own = FollowUp::factory()->for($this->intervention)->create(['user_id' => $this->contributeur->id]);
    $foreign = FollowUp::factory()->for($this->intervention)->create(['content' => 'Devis demandé']);
    Sanctum::actingAs($this->contributeur);

    putJson("/api/v1/interventions/{$this->intervention->id}/follow-ups/{$own->id}", ['content' => 'Matériel livré'])
        ->assertOk()
        ->assertJsonPath('data.content', 'Matériel livré');
    putJson("/api/v1/interventions/{$this->intervention->id}/follow-ups/{$foreign->id}", ['content' => 'Changé'])->assertForbidden();
    deleteJson("/api/v1/interventions/{$this->intervention->id}/follow-ups/{$foreign->id}")->assertForbidden();
    deleteJson("/api/v1/interventions/{$this->intervention->id}/follow-ups/{$own->id}")->assertNoContent();

    assertModelMissing($own);
    expect($foreign->refresh()->content)->toBe('Devis demandé');
});

it('does not reach a follow-up or a document through another intervention', function () {
    $other = Intervention::factory()->create(['user_id' => $this->contributeur->id]);
    $followUp = FollowUp::factory()->for($other)->create(['user_id' => $this->contributeur->id]);
    $document = Document::factory()->for($other)->create(['user_id' => $this->contributeur->id]);
    Sanctum::actingAs($this->contributeur);

    deleteJson("/api/v1/interventions/{$this->intervention->id}/follow-ups/{$followUp->id}")->assertNotFound();
    deleteJson("/api/v1/interventions/{$this->intervention->id}/documents/{$document->id}")->assertNotFound();
    getJson("/api/v1/interventions/{$this->intervention->id}/documents/{$document->id}/file")->assertNotFound();
});

it('lists the documents newest first, with a link to the file', function () {
    $old = Document::factory()->for($this->intervention)->create(['original_name' => 'plan.pdf', 'created_at' => '2026-03-01 08:00']);
    $recent = Document::factory()->for($this->intervention)->create(['original_name' => 'fuite.jpg', 'mime_type' => 'image/jpeg', 'created_at' => '2026-03-02 08:00']);
    Sanctum::actingAs($this->contributeur);

    getJson("/api/v1/interventions/{$this->intervention->id}/documents")
        ->assertOk()
        ->assertJsonPath('data.*.id', [$recent->id, $old->id])
        ->assertJsonPath('data.0.is_image', true)
        ->assertJsonPath('data.1.is_pdf', true)
        ->assertJsonPath('data.1.file_url', url("/api/v1/interventions/{$this->intervention->id}/documents/{$old->id}/file"));
});

it('stores an uploaded document under the intervention folder', function () {
    Storage::fake('local');
    Sanctum::actingAs($this->contributeur);
    $pdf = UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    post("/api/v1/interventions/{$this->intervention->id}/documents", ['file' => $pdf], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.original_name', 'plan.pdf')
        ->assertJsonPath('data.is_pdf', true)
        ->assertJsonPath('data.can_delete', true);

    $document = Document::query()->sole();
    expect($document)
        ->user_id->toBe($this->contributeur->id)
        ->mime_type->toBe('application/pdf')
        ->and($document->file_path)->toStartWith("interventions/{$this->intervention->id}/");
    Storage::disk('local')->assertExists($document->file_path);
});

it('rejects a file of another type than the panel accepts', function () {
    Storage::fake('local');
    Sanctum::actingAs($this->contributeur);

    post("/api/v1/interventions/{$this->intervention->id}/documents", ['file' => UploadedFile::fake()->createWithContent('script.html', '<html><script>alert(1)</script></html>')], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('file');

    expect(Document::query()->count())->toBe(0);
});

it('sends images and PDFs inline and the other files as a download', function (string $mimeType, string $disposition) {
    Storage::fake('local');
    $document = Document::factory()->for($this->intervention)->create(['mime_type' => $mimeType, 'original_name' => 'fichier']);
    Storage::disk('local')->put($document->file_path, 'content');
    Sanctum::actingAs($this->contributeur);

    $response = get("/api/v1/interventions/{$this->intervention->id}/documents/{$document->id}/file")
        ->assertOk()
        ->assertHeader('Content-Type', $mimeType)
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toStartWith($disposition);
})->with([
    'image' => ['image/png', 'inline'],
    'pdf' => ['application/pdf', 'inline'],
    'spreadsheet' => ['application/vnd.ms-excel', 'attachment'],
]);

it('deletes a document with its file', function () {
    Storage::fake('local');
    $document = Document::factory()->for($this->intervention)->create(['user_id' => $this->contributeur->id]);
    Storage::disk('local')->put($document->file_path, 'content');
    Sanctum::actingAs($this->contributeur);

    deleteJson("/api/v1/interventions/{$this->intervention->id}/documents/{$document->id}")->assertNoContent();

    assertModelMissing($document);
    Storage::disk('local')->assertMissing($document->file_path);
});
