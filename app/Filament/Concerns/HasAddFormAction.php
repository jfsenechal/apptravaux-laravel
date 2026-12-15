<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Filament\Actions\Action;

/**
 * Labels the submit buttons of create pages like the create actions ("Ajouter").
 */
trait HasAddFormAction
{
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Ajouter');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Ajouter et ajouter un autre');
    }
}
