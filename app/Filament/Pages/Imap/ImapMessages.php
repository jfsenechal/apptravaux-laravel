<?php

declare(strict_types=1);

namespace App\Filament\Pages\Imap;

use App\Exceptions\ImapNotLoggedIn;
use App\Models\Intervention;
use App\Models\User;
use App\Services\Imap\ImapMailboxService;
use BackedEnum;
use DirectoryTree\ImapEngine\Exceptions\Exception as ImapException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * The recent messages of the user's inbox; each one can become an intervention.
 */
final class ImapMessages extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'imap';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Interventions';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Depuis ma boîte mail';

    protected static ?string $title = 'Mes messages';

    public static function canAccess(): bool
    {
        return Gate::allows('create', Intervention::class);
    }

    public function mount(ImapMailboxService $imap): void
    {
        if (! $imap->isLoggedIn()) {
            $this->redirect(ImapLogin::getUrl(), navigate: true);
        }
    }

    public function getSubheading(): string
    {
        return sprintf('Messages de %s reçus ces %d derniers jours.', $this->currentUser()->email, (int) config('imap.days'));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->messageRows())
            ->columns([
                TextColumn::make('date')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i'),
                TextColumn::make('from')
                    ->label('De'),
                TextColumn::make('subject')
                    ->label('Sujet')
                    ->limit(120)
                    ->weight('medium'),
            ])
            ->recordUrl(fn (array $record): string => ImapMessage::getUrl(['uid' => $record['uid']]))
            ->emptyStateHeading('Aucun message')
            ->emptyStateIcon(Heroicon::OutlinedEnvelope)
            ->paginated(false);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('logout')
                ->label('Me déconnecter')
                ->icon(Heroicon::ArrowRightStartOnRectangle)
                ->color('gray')
                ->action(function (ImapMailboxService $imap): void {
                    $imap->logout();

                    $this->redirect(ImapLogin::getUrl(), navigate: true);
                }),
        ];
    }

    /**
     * @return array<int, array{uid: int, date: ?string, from: ?string, subject: string}>
     */
    private function messageRows(): array
    {
        $imap = app(ImapMailboxService::class);

        try {
            $messages = $imap->recentMessages($this->currentUser());
        } catch (ImapNotLoggedIn) {
            $this->redirect(ImapLogin::getUrl(), navigate: true);

            return [];
        } catch (ImapException $exception) {
            Notification::make()
                ->title('Lecture de la boîte mail impossible')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return [];
        }

        $rows = [];

        foreach ($messages as $message) {
            $rows[$message->uid()] = [
                'uid' => $message->uid(),
                'date' => $message->date()?->toDateTimeString(),
                'from' => $message->from()?->email(),
                'subject' => filled($message->subject()) ? Str::squish((string) $message->subject()) : 'Pas de sujet',
            ];
        }

        return $rows;
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
