<?php

declare(strict_types=1);

namespace App\Notifications\Interventions;

use App\Models\FollowUp;

final class FollowUpAdded extends InterventionNotification
{
    public function subject(): string
    {
        return "Ajout d'un suivi pour : ".$this->intervention->title;
    }

    protected function lines(): array
    {
        /** @var FollowUp|null $followUp */
        $followUp = $this->intervention->followUps()->latest('id')->first();

        return array_values(array_filter([
            sprintf('%s a ajouté un suivi.', $this->actor->name),
            $followUp?->content,
        ], filled(...)));
    }
}
