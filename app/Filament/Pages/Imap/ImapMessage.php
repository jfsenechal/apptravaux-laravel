<?php

declare(strict_types=1);

namespace App\Filament\Pages\Imap;

use App\Exceptions\ImapNotLoggedIn;
use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\Category;
use App\Models\Document;
use App\Models\Intervention;
use App\Models\Priority;
use App\Models\Status;
use App\Models\User;
use App\Services\Imap\ImapMailboxService;
use App\Services\InterventionWorkflowService;
use DirectoryTree\ImapEngine\Attachment;
use DirectoryTree\ImapEngine\Exceptions\Exception as ImapException;
use DirectoryTree\ImapEngine\MessageInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * One message of the user's inbox, turned into a new intervention with the attachments they pick.
 *
 * @property-read Schema $form
 */
final class ImapMessage extends Page
{
    public int $uid;

    public string $sender = '';

    /**
     * Labels of the attachments that can be imported, keyed by their position in the message.
     *
     * @var array<int, string>
     */
    public array $attachmentOptions = [];

    public int $ignoredAttachments = 0;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    protected static ?string $slug = 'imap/messages';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Ajouter une intervention depuis un message';

    public static function getRoutePath(Panel $panel): string
    {
        return '/imap/messages/{uid}';
    }

    public static function canAccess(): bool
    {
        return Gate::allows('create', Intervention::class);
    }

    public function mount(int $uid): void
    {
        $this->uid = $uid;

        $message = $this->fetchMessage();

        if (! $message instanceof MessageInterface) {
            return;
        }

        $importable = $this->importableAttachments($message);

        $this->sender = mb_trim(sprintf('%s %s', $message->from()?->email() ?? '', $message->date()?->format('d/m/Y H:i') ?? ''));
        $this->attachmentOptions = array_map(
            fn (Attachment $attachment): string => sprintf(
                '%s (%s)',
                $attachment->filename() ?? 'sans nom',
                Number::fileSize(mb_strlen($attachment->contents(), '8bit')),
            ),
            $importable,
        );
        $this->ignoredAttachments = $message->attachmentCount() - count($importable);

        $this->form->fill([
            'title' => Str::limit(Str::squish((string) $message->subject()), 255, ''),
            'description' => self::bodyText($message),
            'category_id' => Category::query()->where('name', Category::DEFAULT_NAME)->value('id'),
            'priority_id' => Priority::query()->where('name', 'Normal')->value('id'),
            'attachments' => [],
        ]);
    }

    public function getSubheading(): string
    {
        return 'Message de '.$this->sender;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Demande')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Intitulé')
                            ->required()
                            ->minLength(5)
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('description')
                            ->label('Description')
                            ->required()
                            ->rows(8)
                            ->columnSpanFull(),
                        Select::make('category_id')
                            ->label('Catégorie')
                            ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->required()
                            ->native(false),
                        Select::make('priority_id')
                            ->label('Priorité')
                            ->options(fn (): array => Priority::query()->orderBy('level')->pluck('name', 'id')->all())
                            ->required()
                            ->native(false),
                    ]),
                Section::make('Pièces jointes')
                    ->description('Cochez les pièces jointes à ajouter comme documents.')
                    ->schema([
                        CheckboxList::make('attachments')
                            ->hiddenLabel()
                            ->options(fn (): array => $this->attachmentOptions)
                            ->in(fn (): array => array_keys($this->attachmentOptions))
                            ->bulkToggleable()
                            ->visible(fn (): bool => $this->attachmentOptions !== []),
                        Text::make('Aucune pièce jointe.')
                            ->visible(fn (): bool => $this->attachmentOptions === [] && $this->ignoredAttachments === 0),
                        Text::make(fn (): string => sprintf(
                            '%d pièce(s) jointe(s) ignorée(s) : type non accepté ou plus de %s.',
                            $this->ignoredAttachments,
                            Number::fileSize(Document::MAX_KILOBYTES * 1024),
                        ))
                            ->color('warning')
                            ->visible(fn (): bool => $this->ignoredAttachments > 0),
                    ]),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('create')
                    ->footer([
                        Actions::make([
                            Action::make('create')
                                ->label("Ajouter l'intervention")
                                ->submit('create'),
                            Action::make('back')
                                ->label('Retour à la liste')
                                ->icon(Heroicon::ArrowLeft)
                                ->color('gray')
                                ->url(ImapMessages::getUrl()),
                        ]),
                    ]),
            ]);
    }

    public function create(InterventionWorkflowService $workflow): void
    {
        /** @var array{title: string, description: string, category_id: int|string, priority_id: int|string, attachments?: list<int|string>} $data */
        $data = $this->form->getState();

        $message = $this->fetchMessage();

        if (! $message instanceof MessageInterface) {
            return;
        }

        $user = $this->currentUser();
        $importable = $this->importableAttachments($message);
        $selected = array_intersect_key($importable, array_flip(array_map(intval(...), $data['attachments'] ?? [])));

        $intervention = DB::transaction(function () use ($data, $user, $workflow, $selected): Intervention {
            $intervention = Intervention::query()->create([
                'title' => $data['title'],
                'description' => $data['description'],
                'category_id' => $data['category_id'],
                'priority_id' => $data['priority_id'],
                'status_id' => Status::query()->where('is_initial', true)->orderBy('position')->value('id'),
                'introduced_on' => today(),
                'user_id' => $user->id,
                'workflow_state' => $workflow->initialStateFor($user),
            ]);

            foreach ($selected as $attachment) {
                $intervention->documents()->create($this->storeAttachment($intervention, $attachment, $user));
            }

            return $intervention;
        });

        $workflow->afterCreated($intervention, $user);

        Notification::make()->title("L'intervention a été créée.")->success()->send();

        $this->redirect(InterventionResource::getUrl('view', ['record' => $intervention]), navigate: true);
    }

    /**
     * The plain text of the message, or its HTML without the tags when it has no text part.
     */
    private static function bodyText(MessageInterface $message): string
    {
        $text = $message->text();

        if (blank($text) && filled($html = $message->html())) {
            $text = html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p|\/div)[^>]*>/i', "\n", $html)));
        }

        return mb_trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", (string) $text)));
    }

    /**
     * @return array{file_path: string, original_name: string, user_id: int, mime_type: string, size: int}
     */
    private function storeAttachment(Intervention $intervention, Attachment $attachment, User $uploader): array
    {
        $extension = $attachment->extension() ?? pathinfo((string) $attachment->filename(), PATHINFO_EXTENSION);
        $path = sprintf('interventions/%d/%s%s', $intervention->id, Str::random(40), filled($extension) ? '.'.$extension : '');

        Storage::disk('local')->put($path, $attachment->contents());

        return Document::attributesForStoredFile($path, $attachment->filename() ?? basename($path), $uploader);
    }

    /**
     * @return array<int, Attachment>
     */
    private function importableAttachments(MessageInterface $message): array
    {
        return app(ImapMailboxService::class)->importableAttachments(
            $message,
            Document::ACCEPTED_TYPES,
            Document::MAX_KILOBYTES * 1024,
        );
    }

    /**
     * Reads the message again from the server, or sends the user back with the reason.
     */
    private function fetchMessage(): ?MessageInterface
    {
        try {
            $message = app(ImapMailboxService::class)->message($this->currentUser(), $this->uid);
        } catch (ImapNotLoggedIn $exception) {
            Notification::make()->title($exception->getMessage())->warning()->send();
            $this->redirect(ImapLogin::getUrl(), navigate: true);

            return null;
        } catch (ImapException $exception) {
            Notification::make()->title('Lecture du message impossible')->body($exception->getMessage())->danger()->send();
            $this->redirect(ImapMessages::getUrl(), navigate: true);

            return null;
        }

        if (! $message instanceof MessageInterface) {
            Notification::make()->title('Message introuvable')->danger()->send();
            $this->redirect(ImapMessages::getUrl(), navigate: true);
        }

        return $message;
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
