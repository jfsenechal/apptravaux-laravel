<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum Role: string implements HasColor, HasLabel
{
    case Admin = 'admin';
    case Redacteur = 'redacteur';
    case Auteur = 'auteur';
    case Contributeur = 'contributeur';
    case Lecteur = 'lecteur';
    case Planning = 'planning';

    /**
     * Roles allowed to create interventions (legacy ROLE_TRAVAUX_ADD).
     *
     * @return list<self>
     */
    public static function creatorRoles(): array
    {
        return [self::Admin, self::Redacteur, self::Auteur, self::Contributeur];
    }

    /**
     * Precedence used to pick the role driving workflow decisions.
     *
     * @return list<self>
     */
    public static function workflowPrecedence(): array
    {
        return [self::Admin, self::Redacteur, self::Auteur, self::Contributeur, self::Lecteur];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Redacteur => 'Rédacteur (sous-chef travaux)',
            self::Auteur => 'Auteur (chef)',
            self::Contributeur => 'Contributeur',
            self::Lecteur => 'Lecteur (lecture seule)',
            self::Planning => 'Planning',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Admin => 'danger',
            self::Redacteur => 'warning',
            self::Auteur => 'info',
            self::Contributeur => 'primary',
            self::Lecteur => 'gray',
            self::Planning => 'success',
        };
    }
}
