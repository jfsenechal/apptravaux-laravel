<?php

declare(strict_types=1);

namespace App\Filament\Pages\Imap;

use App\Models\Intervention;
use App\Models\User;
use App\Services\Imap\ImapMailboxService;
use DirectoryTree\ImapEngine\Exceptions\Exception as ImapException;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * First step of adding interventions from e-mails: the user types the password of their mailbox.
 *
 * @property-read Schema $form
 */
final class ImapLogin extends Page
{
    /**
     * @var array{username?: string, password?: string}|null
     */
    public ?array $data = [];

    protected static ?string $slug = 'imap/login';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Connexion à ma boîte mail';

    protected Width|string|null $maxContentWidth = Width::TwoExtraLarge;

    public static function canAccess(): bool
    {
        return Gate::allows('create', Intervention::class);
    }

    public function mount(ImapMailboxService $imap): void
    {
        $imap->logout();

        $this->form->fill(['username' => $this->currentUser()->username]);
    }

    public function getSubheading(): string
    {
        return sprintf('Connectez-vous à votre boîte mail %s pour ajouter des interventions.', $this->currentUser()->email);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        TextInput::make('username')
                            ->label("Nom d'utilisateur")
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('password')
                            ->label('Mot de passe')
                            ->password()
                            ->revealable()
                            ->required()
                            ->autocomplete('current-password')
                            ->autofocus(),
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
                    ->livewireSubmitHandler('login')
                    ->footer([
                        Actions::make([
                            Action::make('login')
                                ->label('Me connecter')
                                ->submit('login'),
                        ]),
                    ]),
            ]);
    }

    public function login(ImapMailboxService $imap): void
    {
        /** @var array{password: string} $data */
        $data = $this->form->getState();

        try {
            $imap->login($this->currentUser(), $data['password']);
        } catch (ImapException $exception) {
            Log::warning('IMAP login failed', ['user' => $this->currentUser()->username, 'error' => $exception->getMessage()]);

            Notification::make()
                ->title('Connexion à la boîte mail impossible')
                ->body('Vérifiez votre mot de passe.')
                ->danger()
                ->send();

            return;
        }

        $this->redirect(ImapMessages::getUrl(), navigate: true);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
