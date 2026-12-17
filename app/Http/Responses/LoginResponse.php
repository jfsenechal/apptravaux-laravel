<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Filament\Resources\Interventions\InterventionResource;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

final class LoginResponse implements LoginResponseContract
{
    /**
     * Land on the interventions list, unless the user asked for a specific page before logging in.
     * Users who may not list the interventions (planning role only) land on the dashboard.
     */
    public function toResponse($request): RedirectResponse|Redirector
    {
        $dashboardUrl = Filament::getUrl();
        $landingUrl = InterventionResource::canViewAny() ? InterventionResource::getUrl() : $dashboardUrl;
        $intendedUrl = session()->pull('url.intended', $dashboardUrl);

        return redirect()->to($intendedUrl === $dashboardUrl ? $landingUrl : $intendedUrl);
    }
}
