<?php

declare(strict_types=1);

namespace App\Notifications\Interventions;

final class InterventionCreated extends InterventionNotification
{
    public function subject(): string
    {
        return $this->intervention->title.' a été ajoutée';
    }

    protected function lines(): array
    {
        return [
            sprintf("L'intervention n°%d « %s » a été ajoutée par %s.", $this->intervention->id, $this->intervention->title, $this->actor->name),
            $this->intervention->description,
        ];
    }
}
