<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Role;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

final class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('username')
                    ->label("Nom d'utilisateur (annuaire)")
                    ->helperText('Identifiant Active Directory (sAMAccountName)')
                    ->required()
                    ->maxLength(180)
                    ->regex('/^[A-Za-z0-9._-]+$/')
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->label('Nom complet')
                    ->maxLength(255)
                    ->required(),
                TextInput::make('email')
                    ->label('E-mail')
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->email()
                    ->required(),
                TextInput::make('password')
                    ->label('Mot de passe local (secours)')
                    ->helperText('Laisser vide pour une connexion via l’annuaire uniquement')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->rule(Password::defaults())
                    ->autocomplete('new-password')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->dehydrateStateUsing(fn (string $state): string => Hash::make($state)),
                CheckboxList::make('roles')
                    ->label('Rôles')
                    ->options(Role::class)
                    ->required()
                    ->minItems(1)
                    ->columns(2),
                Toggle::make('notify_by_email')
                    ->label('Recevoir les e-mails')
                    ->default(true),
            ]);
    }
}
