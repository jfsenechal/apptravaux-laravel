<?php

declare(strict_types=1);

namespace App\Notifications\Interventions;

final class InterventionArchived extends InterventionNotification
{
    public function subject(): string
    {
        return 'Archivage de : '.$this->intervention->title;
    }

    protected function lines(): array
    {
        return [sprintf("L'intervention n°%d « %s » a été archivée par %s.", $this->intervention->id, $this->intervention->title, $this->actor->name)];
    }
}
