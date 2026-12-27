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
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

final class ActivateAccountController extends Controller
{
    public function show(string $token, AccountActivationService $activationService): Response
    {
        return $this->activationScreen($token);
    }

    public function store(
        string $token,
        Request $request,
        AccountActivationService $activationService,
        ActivateAccountAction $action,
    ): Response|RedirectResponse|JsonResponse {
        $status = $activationService->inspectToken($token);

        if ($status !== ActivationTokenStatus::Valid) {
            return $request->expectsJson()
                ? $this->jsonStatus($status)
                : $this->activationScreen($token);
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

            return back()->withErrors([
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
                : $this->activationScreen($token);
        } catch (ActivationTokenConsumedException) {
            return $request->expectsJson()
                ? $this->jsonStatus(ActivationTokenStatus::Consumed)
                : $this->activationScreen($token);
        } catch (ActivationTokenInvalidException) {
            abort(404);
        }

        return AuthSpaResponse::fromRedirect(redirect('/login')
            ->with('status', __('account.messages.account_set_up')));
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

    private function activationScreen(string $token): Response
    {
        return app(SpaController::class)->activate(
            $token,
            app(AccountActivationService::class),
        );
    }
}
