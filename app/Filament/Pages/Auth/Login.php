<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BasePage;
use Filament\Forms\Components\TextInput;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class Login extends BasePage
{
    public function mount(): void
    {
        parent::mount();

        if (app()->isLocal()) {
            $this->form->fill([
                'username' => 'admin',
                'password' => config('app.default_user.password'),
                'remember' => true,
            ]);
        }
    }

    protected function getEmailFormComponent(): TextInput
    {
        return TextInput::make('username')
            ->label("Nom d'utilisateur")
            ->required()
            ->autocomplete('username')
            ->stateBindingModifiers(['fill'])
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'username' => $data['username'],
            'password' => $data['password'],
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.username' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }
}
