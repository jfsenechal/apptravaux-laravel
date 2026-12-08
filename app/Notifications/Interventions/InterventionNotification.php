<?php

declare(strict_types=1);

namespace App\Notifications\Interventions;

use App\Filament\Resources\Interventions\InterventionResource;
use App\Models\Intervention;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Shared mail layout for intervention workflow notifications.
 */
abstract class InterventionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Intervention $intervention,
        public readonly User $actor,
    ) {}

    abstract public function subject(): string;

    /**
     * @return list<string>
     */
    abstract protected function lines(): array;

    /**
     * @return list<string>
     */
    final public function via(object $notifiable): array
    {
        return ['mail'];
    }

    final public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject())
            ->replyTo($this->actor->email, $this->actor->name);

        foreach ($this->lines() as $line) {
            $message->line($line);
        }

        if ($this->showsLink()) {
            $message->action("Voir l'intervention", InterventionResource::getUrl('view', ['record' => $this->intervention]));
        }

        return $message;
    }

    protected function showsLink(): bool
    {
        return true;
    }
}
