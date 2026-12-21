<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\DirectoryAuthenticator;
use App\Auth\DirectoryUserProvider;
use App\Auth\LdapDirectoryAuthenticator;
use App\Http\Responses\LoginResponse;
use App\Models\Building;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Place;
use App\Models\PlanningCategory;
use App\Models\Priority;
use App\Models\Service;
use App\Models\Status;
use App\Policies\ReferenceDataPolicy;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Filament\Infolists\Components\Entry;
use Filament\Support\Components\Component;
use Filament\Support\Concerns\Configurable;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DirectoryAuthenticator::class, LdapDirectoryAuthenticator::class);
        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
    }

    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configurePolicies();
        $this->configurePasswords();
        $this->configureRateLimiting();
        $this->configureCreateAction();
        $this->configureTable();
        $this->configureRichEditor();
        $this->translatableComponents();
        if (! app()->environment('production') && config('mail.redirect_to')) {
            Mail::alwaysTo(config('mail.redirect_to'));
        }
    }

    private function configureAuthentication(): void
    {
        Auth::provider('directory', fn (Application $app, array $config): DirectoryUserProvider => new DirectoryUserProvider(
            $app->make('hash'),
            $config['model'],
            $app->make(DirectoryAuthenticator::class),
        ));
    }

    /**
     * Local fallback passwords: at least 12 characters everywhere, full strength in production.
     */
    private function configurePasswords(): void
    {
        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(12)->letters()->mixedCase()->numbers()->symbols()->max(255)->uncompromised()
            : Password::min(12)->max(255));
    }

    /**
     * Only the failed logins count: the workers of a depot share the same IP address.
     */
    private function configureRateLimiting(): void
    {
        $failed = fn (Response $response): bool => $response->getStatusCode() === Response::HTTP_UNPROCESSABLE_ENTITY;

        RateLimiter::for('worker-login', fn (Request $request): array => [
            Limit::perMinute(5)->by('minute:'.$request->ip())->after($failed),
            Limit::perHour(30)->by('hour:'.$request->ip())->after($failed),
        ]);

        RateLimiter::for('pin-login', fn (Request $request): array => [
            Limit::perMinute(5)->by('minute:'.$request->ip())->after($failed),
            Limit::perHour(30)->by('hour:'.$request->ip())->after($failed),
        ]);

        RateLimiter::for('password-login', fn (Request $request): array => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('username')).'|'.$request->ip())->after($failed),
            Limit::perMinute(30)->by($request->ip())->after($failed),
        ]);
    }

    private function configurePolicies(): void
    {
        foreach ([Status::class, Priority::class, Category::class, PlanningCategory::class, Domain::class, Service::class, Building::class, Place::class] as $model) {
            Gate::policy($model, ReferenceDataPolicy::class);
        }
    }

    private function translatableComponents(): void
    {
        foreach ([Field::class, BaseFilter::class, Column::class, Entry::class] as $component) {
            /* @var Configurable $component */
            $component::configureUsing(function (Component $translatable): void {
                /** @phpstan-ignore method.notFound */
                $translatable->translateLabel();
            });
        }
    }

    private function configureCreateAction(): void
    {
        CreateAction::configureUsing(function (CreateAction $action): void {
            $action->label('Ajouter')
                ->modalSubmitActionLabel('Ajouter')
                ->createAnotherAction(fn (Action $action): Action => $action->label('Ajouter et ajouter un autre'))
                ->icon(Heroicon::Plus);
        });
    }

    private function configureTable(): void
    {
        Table::configureUsing(function (Table $table): void {
            $table->striped()
                ->deferLoading()
                ->defaultPaginationPageOption(50);
        });
    }

    private function configureRichEditor(): void
    {
        RichEditor::configureUsing(function (RichEditor $richEditor): void {
            $richEditor->toolbarButtons([
                ['bold', 'italic', 'underline', 'strike', 'textColor', 'link', 'h2', 'h3'],
                ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify'],
                ['bulletList', 'orderedList', 'blockquote', 'horizontalRule'],
                ['table', 'grid'],
                ['clearFormatting', 'undo', 'redo'],
            ]);
        });
    }
}
