<?php

declare(strict_types=1);

namespace App\Notifications\Interventions;

use App\Models\Intervention;
use App\Models\User;

final class InterventionInformationRequested extends InterventionNotification
{
    public function __construct(Intervention $intervention, User $actor, public readonly string $message)
    {
        parent::__construct($intervention, $actor);
    }

    public function subject(): string
    {
        return "Besoin d'informations pour une intervention";
    }

    protected function lines(): array
    {
        return [
            sprintf("Des informations complémentaires sont demandées pour l'intervention n°%d « %s ».", $this->intervention->id, $this->intervention->title),
            $this->message,
        ];
    }
}
