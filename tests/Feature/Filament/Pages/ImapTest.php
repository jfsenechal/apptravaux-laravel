<?php

declare(strict_types=1);

use App\Enums\WorkflowState;
use App\Filament\Pages\Imap\ImapLogin;
use App\Filament\Pages\Imap\ImapMessage;
use App\Filament\Pages\Imap\ImapMessages;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\Category;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use App\Notifications\Interventions\InterventionValidationRequested;
use App\Services\Imap\ImapMailboxService;
use DirectoryTree\ImapEngine\Connection\ConnectionInterface;
use DirectoryTree\ImapEngine\Exceptions\ImapConnectionFailedException;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMailbox;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

const PDF_CONTENTS = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

function rawMessage(string $subject, string $body, bool $withAttachments = false): string
{
    $headers = "From: Jean Dupont <jean@example.com>\r\nTo: travaux@example.com\r\nSubject: {$subject}\r\nDate: Mon, 21 Dec 2026 10:00:00 +0100\r\nMIME-Version: 1.0\r\n";

    if (! $withAttachments) {
        return $headers."Content-Type: text/plain; charset=utf-8\r\n\r\n{$body}\r\n";
    }

    return $headers."Content-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n"
        ."--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$body}\r\n"
        ."--b1\r\nContent-Type: application/pdf; name=\"devis.pdf\"\r\nContent-Disposition: attachment; filename=\"devis.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        .chunk_split(base64_encode(PDF_CONTENTS))
        ."--b1\r\nContent-Type: application/zip; name=\"archive.zip\"\r\nContent-Disposition: attachment; filename=\"archive.zip\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        .chunk_split(base64_encode('PK fake zip'))
        ."--b1--\r\n";
}

/**
 * @param  list<FakeMessage>  $messages
 */
function fakeInbox(array $messages = [], ?FakeMailbox $mailbox = null): void
{
    $mailbox ??= new FakeMailbox(folders: [new FakeFolder('inbox', messages: $messages)]);

    app()->instance(ImapMailboxService::class, new ImapMailboxService(fn (array $config): FakeMailbox => $mailbox));
}

function loggedInToMailbox(User $user): void
{
    app(ImapMailboxService::class)->login($user, 'secret');
}

it('refuses the mailbox pages to users who cannot create interventions', function () {
    actingAs(User::factory()->lecteur()->create());

    get(ImapMessages::getUrl())->assertForbidden();
});

it('sends the user to the login page until the mailbox password is typed', function () {
    actingAs(User::factory()->contributeur()->create());
    fakeInbox();

    livewire(ImapMessages::class)->assertRedirect(ImapLogin::getUrl());
});

it('connects with the username of the user and opens the inbox', function () {
    $user = User::factory()->contributeur()->create(['username' => 'jdupont']);
    $usedConfig = null;
    $mailbox = new FakeMailbox(folders: [new FakeFolder('inbox')]);
    app()->instance(ImapMailboxService::class, new ImapMailboxService(function (array $config) use ($mailbox, &$usedConfig): FakeMailbox {
        $usedConfig = $config;

        return $mailbox;
    }));
    actingAs($user);

    livewire(ImapLogin::class)
        ->fillForm(['password' => 'secret'])
        ->call('login')
        ->assertHasNoFormErrors()
        ->assertRedirect(ImapMessages::getUrl());

    expect($usedConfig)->toMatchArray(['username' => 'jdupont', 'password' => 'secret'])
        ->and(app(ImapMailboxService::class)->isLoggedIn())->toBeTrue();
});

it('stays on the login page when the server refuses the password', function () {
    $mailbox = new class extends FakeMailbox
    {
        public function connect(?ConnectionInterface $connection = null): void
        {
            throw new ImapConnectionFailedException('Authentication failed');
        }
    };
    fakeInbox(mailbox: $mailbox);
    actingAs(User::factory()->contributeur()->create());

    livewire(ImapLogin::class)
        ->fillForm(['password' => 'wrong'])
        ->call('login')
        ->assertNotified('Connexion à la boîte mail impossible')
        ->assertNoRedirect();

    expect(app(ImapMailboxService::class)->isLoggedIn())->toBeFalse();
});

it('requires the mailbox password', function () {
    fakeInbox();
    actingAs(User::factory()->contributeur()->create());

    livewire(ImapLogin::class)
        ->fillForm(['password' => ''])
        ->call('login')
        ->assertHasFormErrors(['password' => 'required']);
});

it('lists the messages of the inbox', function () {
    $user = User::factory()->contributeur()->create();
    fakeInbox([
        new FakeMessage(12, contents: rawMessage('Fuite au toit de la salle', 'Il pleut dedans.')),
    ]);
    actingAs($user);
    loggedInToMailbox($user);

    livewire(ImapMessages::class)
        ->loadTable()
        ->assertCanSeeTableRecords([12])
        ->assertSee('Fuite au toit de la salle')
        ->assertSee('jean@example.com');
});

it('creates an intervention from a message with the attachments the user picks', function () {
    Notification::fake();
    Storage::fake('local');
    $status = Status::factory()->initial()->create();
    $category = Category::factory()->create(['name' => Category::DEFAULT_NAME]);
    $priority = Priority::factory()->create(['name' => 'Normal']);
    $auteur = User::factory()->auteur()->create();
    $user = User::factory()->contributeur()->create();
    fakeInbox([
        new FakeMessage(12, contents: rawMessage('Fuite au toit de la salle', 'Il pleut dans la salle de réunion.', withAttachments: true)),
    ]);
    actingAs($user);
    loggedInToMailbox($user);

    livewire(ImapMessage::class, ['uid' => 12])
        ->assertSchemaStateSet([
            'title' => 'Fuite au toit de la salle',
            'description' => 'Il pleut dans la salle de réunion.',
            'category_id' => $category->id,
            'priority_id' => $priority->id,
        ], 'form')
        ->assertSet('attachmentOptions', [0 => 'devis.pdf ('.Number::fileSize(mb_strlen(PDF_CONTENTS)).')'])
        ->assertSet('ignoredAttachments', 1)
        ->fillForm(['attachments' => [0]])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(InterventionResource::getUrl('view', ['record' => Intervention::query()->sole()]));

    $intervention = Intervention::query()->sole();
    $document = $intervention->documents()->sole();

    expect($intervention)
        ->title->toBe('Fuite au toit de la salle')
        ->user_id->toBe($user->id)
        ->status_id->toBe($status->id)
        ->workflow_state->toBe(WorkflowState::AuteurChecking)
        ->and($document)
        ->original_name->toBe('devis.pdf')
        ->mime_type->toBe('application/pdf')
        ->user_id->toBe($user->id);
    Storage::disk('local')->assertExists($document->file_path);
    expect(Storage::disk('local')->get($document->file_path))->toBe(PDF_CONTENTS);
    Notification::assertSentTo($auteur, InterventionValidationRequested::class);
});

it('refuses an attachment that is not offered', function () {
    Status::factory()->initial()->create();
    Category::factory()->create(['name' => Category::DEFAULT_NAME]);
    Priority::factory()->create(['name' => 'Normal']);
    $user = User::factory()->contributeur()->create();
    fakeInbox([
        new FakeMessage(12, contents: rawMessage('Fuite au toit de la salle', 'Il pleut dedans.', withAttachments: true)),
    ]);
    actingAs($user);
    loggedInToMailbox($user);

    livewire(ImapMessage::class, ['uid' => 12])
        ->fillForm(['attachments' => [1]])
        ->call('create')
        ->assertHasFormErrors(['attachments.0']);

    expect(Intervention::query()->count())->toBe(0);
});

it('goes back to the list when the message does not exist', function () {
    $user = User::factory()->contributeur()->create();
    fakeInbox();
    actingAs($user);
    loggedInToMailbox($user);

    livewire(ImapMessage::class, ['uid' => 99])
        ->assertNotified('Message introuvable')
        ->assertRedirect(ImapMessages::getUrl());
});
