<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PasswordLoginRequest;
use App\Http\Requests\Api\PinLoginRequest;
use App\Http\Requests\Api\WorkerCodeRequest;
use App\Http\Requests\Api\WorkerLoginRequest;
use App\Http\Resources\AccountResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeePinService;
use App\Services\WorkerAccessCodeService;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    private const int TOKEN_LIFETIME_IN_DAYS = 180;

    /**
     * First step of the worker login: the shared code opens the list of workers.
     */
    public function workers(WorkerCodeRequest $request, WorkerAccessCodeService $accessCode): JsonResponse
    {
        $this->ensureAccessCodeIsValid($accessCode, $request->string('code')->toString());

        $workers = Employee::query()->orderBy('last_name')->orderBy('first_name')->get(['id', 'last_name', 'first_name']);

        return response()->json([
            'data' => $workers->map(fn (Employee $worker): array => ['id' => $worker->id, 'name' => $worker->full_name]),
        ]);
    }

    /**
     * Second step of the worker login: the shared code again, with the name the worker picked.
     */
    public function worker(WorkerLoginRequest $request, WorkerAccessCodeService $accessCode): JsonResponse
    {
        $this->ensureAccessCodeIsValid($accessCode, $request->string('code')->toString());

        $employee = Employee::query()->find($request->integer('employee_id'));

        if (! $employee instanceof Employee) {
            throw ValidationException::withMessages(['employee_id' => 'Ouvrier inconnu.']);
        }

        return $this->issueToken($employee, $request->string('device_name')->toString());
    }

    /**
     * Kept aside: a personal PIN per worker, in place of the shared code.
     */
    public function pin(PinLoginRequest $request, EmployeePinService $pins): JsonResponse
    {
        $employee = $pins->find($request->string('pin')->toString());

        if (! $employee instanceof Employee) {
            throw ValidationException::withMessages(['pin' => 'Code PIN incorrect.']);
        }

        return $this->issueToken($employee, $request->string('device_name')->toString());
    }

    public function password(PasswordLoginRequest $request): JsonResponse
    {
        $guard = Auth::guard('web');
        $user = $guard->validate($request->safe()->only(['username', 'password'])) ? $guard->getLastAttempted() : null;

        if (! $user instanceof User) {
            throw ValidationException::withMessages(['username' => 'Identifiants incorrects.']);
        }

        $this->ensureSecondFactorIsValid($user, $request->string('code')->toString());

        abort_unless(
            $user->canUseTasks() || $user->canViewInterventions(),
            403,
            "Votre compte n'a pas accès aux tâches ni aux interventions.",
        );

        return $this->issueToken($user, $request->string('device_name')->toString());
    }

    public function me(Request $request): AccountResource
    {
        return new AccountResource($request->user());
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function ensureAccessCodeIsValid(WorkerAccessCodeService $accessCode, string $code): void
    {
        if (! $accessCode->matches($code)) {
            throw ValidationException::withMessages(['code' => 'Code incorrect.']);
        }
    }

    /**
     * Users who enabled two-factor authentication on the panel need it here too.
     */
    private function ensureSecondFactorIsValid(User $user, string $code): void
    {
        $secret = $user->getAppAuthenticationSecret();

        if (blank($secret)) {
            return;
        }

        if ($code === '') {
            throw ValidationException::withMessages(['code' => "Le code de l'application d'authentification est requis."]);
        }

        if (! AppAuthentication::make()->verifyCode($code, $secret, shouldPreventCodeReuse: true)) {
            throw ValidationException::withMessages(['code' => "Code d'authentification incorrect."]);
        }
    }

    private function issueToken(User|Employee $account, string $deviceName): JsonResponse
    {
        $token = $account->createToken($deviceName, expiresAt: now()->addDays(self::TOKEN_LIFETIME_IN_DAYS));

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
            'account' => new AccountResource($account),
        ]);
    }
}
