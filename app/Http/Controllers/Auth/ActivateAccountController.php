<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Auth\Support\AuthSpaResponse;
use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\PatientPortal\Actions\ActivateAccountAction;
use App\Domains\PatientPortal\DTO\ActivateAccountData;
use App\Domains\PatientPortal\Enums\ActivationTokenStatus;
use App\Domains\PatientPortal\Exceptions\ActivationTokenConsumedException;
use App\Domains\PatientPortal\Exceptions\ActivationTokenExpiredException;
use App\Domains\PatientPortal\Exceptions\ActivationTokenInvalidException;
use App\Domains\PatientPortal\Services\AccountActivationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ActivateAccountController extends Controller
{
    public function show(string $token, AccountActivationService $activationService): View
    {
        return $this->viewForStatus($activationService->inspectToken($token), $token);
    }

    public function store(
        string $token,
        Request $request,
        AccountActivationService $activationService,
        ActivateAccountAction $action,
    ): View|RedirectResponse|JsonResponse {
        $status = $activationService->inspectToken($token);

        if ($status !== ActivationTokenStatus::Valid) {
            return $request->expectsJson()
                ? $this->jsonStatus($status)
                : $this->viewForStatus($status, $token);
        }

        try {
            app(VerifyTurnstileTokenAction::class)->execute(
                (string) $request->input('cf-turnstile-response', ''),
                $request->ip(),
            );
        } catch (ValidationException) {
            if ($request->expectsJson()) {
                throw ValidationException::withMessages([
                    'password' => VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE,
                ]);
            }

            return view('auth.activate', [
                'token' => $token,
            ])->withErrors([
                'password' => VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE,
            ]);
        }

        try {
            $action->execute(new ActivateAccountData(
                token: $token,
                password: (string) $request->input('password'),
                passwordConfirmation: (string) $request->input('password_confirmation'),
            ));
        } catch (ActivationTokenExpiredException) {
            return $request->expectsJson()
                ? $this->jsonStatus(ActivationTokenStatus::Expired)
                : $this->viewForStatus(ActivationTokenStatus::Expired, $token);
        } catch (ActivationTokenConsumedException) {
            return $request->expectsJson()
                ? $this->jsonStatus(ActivationTokenStatus::Consumed)
                : $this->viewForStatus(ActivationTokenStatus::Consumed, $token);
        } catch (ActivationTokenInvalidException) {
            abort(404);
        }

        return AuthSpaResponse::fromRedirect(redirect('/login')
            ->with('status', 'Your account is set up — log in to continue'));
    }

    private function jsonStatus(ActivationTokenStatus $status): JsonResponse
    {
        return match ($status) {
            ActivationTokenStatus::Valid => response()->json(['activate' => 'valid']),
            ActivationTokenStatus::Expired => response()->json(['activate' => 'expired']),
            ActivationTokenStatus::Consumed => response()->json(['activate' => 'consumed']),
            ActivationTokenStatus::Invalid => abort(404),
        };
    }

    private function viewForStatus(ActivationTokenStatus $status, string $token): View
    {
        return match ($status) {
            ActivationTokenStatus::Valid => view('auth.activate', [
                'token' => $token,
            ]),
            ActivationTokenStatus::Expired => view('auth.activate-expired'),
            ActivationTokenStatus::Consumed => view('auth.activate-consumed'),
            ActivationTokenStatus::Invalid => abort(404),
        };
    }
}
