<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum WorkflowState: string implements HasColor, HasIcon, HasLabel
{
    case AuteurChecking = 'auteur_checking';
    case AdminChecking = 'admin_checking';
    case Published = 'published';
    case Refused = 'refused';

    public function isPending(): bool
    {
        return in_array($this, [self::AuteurChecking, self::AdminChecking], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::AuteurChecking => 'En attente de validation par un auteur',
            self::AdminChecking => 'En attente de validation par un administrateur',
            self::Published => 'Validé',
            self::Refused => 'Refusé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AuteurChecking => 'warning',
            self::AdminChecking => 'info',
            self::Published => 'success',
            self::Refused => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::AuteurChecking => Heroicon::OutlinedClock,
            self::AdminChecking => Heroicon::OutlinedShieldCheck,
            self::Published => Heroicon::OutlinedCheckCircle,
            self::Refused => Heroicon::OutlinedXCircle,
        };
    }
}
