<?php

declare(strict_types=1);

namespace App\Notifications\Interventions;

final class InterventionValidationRequested extends InterventionNotification
{
    public function subject(): string
    {
        return "Une demande d'intervention à valider";
    }

    protected function lines(): array
    {
        return [
            sprintf("L'intervention n°%d « %s » attend votre validation.", $this->intervention->id, $this->intervention->title),
            $this->intervention->description,
        ];
    }
}
