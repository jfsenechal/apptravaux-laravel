<?php

declare(strict_types=1);

namespace App\Services\Imap;

use App\Exceptions\ImapNotLoggedIn;
use App\Models\User;
use Closure;
use DirectoryTree\ImapEngine\Attachment;
use DirectoryTree\ImapEngine\Collections\MessageCollection;
use DirectoryTree\ImapEngine\Exceptions\Exception as ImapException;
use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use SensitiveParameter;

/**
 * Reads the inbox of the signed-in user, with the mailbox password they typed once (legacy /imap).
 * The password is kept encrypted in the session, never in the database.
 */
final readonly class ImapMailboxService
{
    private const string SESSION_KEY = 'imap.password';

    /**
     * @param  (Closure(array<string, mixed>): MailboxInterface)|null  $mailboxFactory  builds the mailbox from its configuration; tests pass a fake one
     */
    public function __construct(private ?Closure $mailboxFactory = null) {}

    /**
     * Connects to the mailbox, then keeps the password for the next pages.
     *
     * @throws ImapException when the server refuses the credentials or cannot be reached
     */
    public function login(User $user, #[SensitiveParameter] string $password): void
    {
        $mailbox = $this->mailbox($user->username, $password);
        $mailbox->connect();
        $mailbox->disconnect();

        session()->put(self::SESSION_KEY, Crypt::encryptString($password));
    }

    public function logout(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function isLoggedIn(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    /**
     * Messages of the inbox received in the last days, newest first.
     *
     * @throws ImapNotLoggedIn
     * @throws ImapException
     */
    public function recentMessages(User $user): MessageCollection
    {
        $query = $this->inbox($user)->messages()->withHeaders();
        $query->since(now()->subDays((int) config('imap.days'))->startOfDay());

        return $query->get()
            ->sortByDesc(fn (MessageInterface $message): int => $message->date()?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * @throws ImapNotLoggedIn
     * @throws ImapException
     */
    public function message(User $user, int $uid): ?MessageInterface
    {
        return $this->inbox($user)->messages()
            ->withHeaders()
            ->withBody()
            ->find($uid);
    }

    /**
     * The attachments of the message that can become documents of an intervention, keyed by their position in the message.
     *
     * @param  list<string>  $acceptedTypes
     * @return array<int, Attachment>
     */
    public function importableAttachments(MessageInterface $message, array $acceptedTypes, int $maxBytes): array
    {
        return array_filter(
            $message->attachments(),
            fn (Attachment $attachment): bool => in_array(mb_strtolower($attachment->contentType()), $acceptedTypes, true)
                && mb_strlen($attachment->contents(), '8bit') <= $maxBytes,
        );
    }

    /**
     * @throws ImapNotLoggedIn
     */
    private function inbox(User $user): FolderInterface
    {
        $encrypted = session()->get(self::SESSION_KEY);

        if (! is_string($encrypted)) {
            throw new ImapNotLoggedIn('Entrez le mot de passe de votre boîte mail.');
        }

        try {
            $password = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            $this->logout();

            throw new ImapNotLoggedIn('Entrez le mot de passe de votre boîte mail.');
        }

        return $this->mailbox($user->username, $password)->inbox();
    }

    private function mailbox(string $username, #[SensitiveParameter] string $password): MailboxInterface
    {
        $config = [
            'host' => config('imap.host'),
            'port' => config('imap.port'),
            'encryption' => config('imap.encryption'),
            'timeout' => config('imap.timeout'),
            'username' => $username,
            'password' => $password,
        ];

        return $this->mailboxFactory instanceof Closure
            ? ($this->mailboxFactory)($config)
            : new Mailbox($config);
    }
}
