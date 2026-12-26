<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Auth\Actions\InitiatePasswordRecoveryAction;
use App\Core\Auth\Actions\VerifyPasswordResetOtpAction;
use App\Core\Auth\Exceptions\PasswordResetDeliveryException;
use App\Core\Auth\Exceptions\PasswordResetOtpException;
use App\Core\Auth\Exceptions\PasswordResetRateLimitException;
use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Support\AuthSpaResponse;
use App\Core\Security\Actions\VerifyTurnstileTokenAction;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class PasswordRecoveryController extends Controller
{
    private const string GENERIC_STATUS = 'If an account exists, a code has been sent.';

    private const string GENERIC_OTP_ERROR = 'Invalid code.';

    public function showForgotForm(Request $request): Response|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            $path = LoginResponse::redirectPathForUser($request->user());

            return redirect($path ?? '/login');
        }

        return app(\App\Http\Controllers\Spa\SpaController::class)->guestAuth($request);
    }

    public function sendRecovery(Request $request, InitiatePasswordRecoveryAction $action): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'input' => ['required', 'string', 'min:3', 'max:80'],
        ]);

        $input = trim((string) $validated['input']);

        try {
            app(VerifyTurnstileTokenAction::class)->execute(
                (string) $request->input('cf-turnstile-response', ''),
                $request->ip(),
            );
        } catch (ValidationException) {
            return AuthSpaResponse::fromRedirect(back()
                ->withInput(['input' => $input])
                ->with('error', VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE));
        }

        try {
            $action->execute($input);
        } catch (PasswordResetRateLimitException) {
            return AuthSpaResponse::fromRedirect(back()
                ->withInput(['input' => $input])
                ->with('error', 'Please wait before requesting another code.'));
        } catch (PasswordResetOtpException $exception) {
            return AuthSpaResponse::fromRedirect(back()
                ->withInput(['input' => $input])
                ->with('error', $exception->getMessage()));
        } catch (PasswordResetDeliveryException $exception) {
            return AuthSpaResponse::fromRedirect(back()
                ->withInput(['input' => $input])
                ->withErrors(['input' => $exception->getMessage()]));
        }

        return AuthSpaResponse::fromRedirect(redirect()
            ->route('password.otp.show')
            ->with('status', self::GENERIC_STATUS));
    }

    public function showOtpForm(Request $request): Response|RedirectResponse
    {
        return app(\App\Http\Controllers\Spa\SpaController::class)->guestAuth($request);
    }

    public function resendOtp(Request $request, InitiatePasswordRecoveryAction $action): RedirectResponse|JsonResponse
    {
        $input = trim((string) $request->session()->get('password_reset_input', ''));

        if ($input === '' || ! $request->session()->has('password_reset_user_id')) {
            return AuthSpaResponse::fromRedirect(redirect()->route('password'.'.'.'request'));
        }

        try {
            $action->execute($input);
        } catch (PasswordResetRateLimitException) {
            return AuthSpaResponse::fromRedirect(back()->with('error', 'Please wait before requesting another code.'));
        } catch (PasswordResetOtpException $exception) {
            return AuthSpaResponse::fromRedirect(back()->with('error', $exception->getMessage()));
        } catch (PasswordResetDeliveryException $exception) {
            return AuthSpaResponse::fromRedirect(back()->withErrors(['otp' => $exception->getMessage()]));
        }

        if ($request->session()->has('password_reset_user_id')) {
            return AuthSpaResponse::fromRedirect(back()->with('status', self::GENERIC_STATUS));
        }

        return AuthSpaResponse::fromRedirect(back());
    }

    public function verifyOtp(Request $request, VerifyPasswordResetOtpAction $action): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'string', 'digits:6'],
        ]);

        $userId = $request->session()->get('password_reset_user_id');

        if ($userId === null) {
            return AuthSpaResponse::fromRedirect(redirect()
                ->route('password.otp.show')
                ->with('error', self::GENERIC_OTP_ERROR));
        }

        try {
            $token = $action->execute((int) $userId, (string) $validated['otp']);
        } catch (PasswordResetOtpException) {
            return AuthSpaResponse::fromRedirect(back()->with('error', self::GENERIC_OTP_ERROR));
        }

        $request->session()->forget(['password_reset_user_id', 'password_reset_input']);

        $email = (string) (User::query()->find((int) $userId)?->email ?? '');

        return AuthSpaResponse::fromRedirect(redirect()->route('password'.'.'.'reset', [
            'token' => $token,
            'email' => $email,
        ]));
    }
}
