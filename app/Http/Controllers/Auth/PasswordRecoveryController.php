<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Auth\Actions\InitiatePasswordRecoveryAction;
use App\Core\Auth\Actions\VerifyPasswordResetOtpAction;
use App\Core\Auth\Exceptions\PasswordResetNoEmailException;
use App\Core\Auth\Exceptions\PasswordResetOtpException;
use App\Core\Auth\Exceptions\PasswordResetRateLimitException;
use App\Core\Auth\Responses\LoginResponse;
use App\Domains\Users\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PasswordRecoveryController extends Controller
{
    private const string PHONE_PATTERN = '/^\+?[\d\s\-]{7,20}$/';

    public function showForgotForm(Request $request): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            $path = LoginResponse::redirectPathForUser($request->user());

            return redirect($path ?? '/login');
        }

        return view('livewire.auth.forgot-password');
    }

    public function sendRecovery(Request $request, InitiatePasswordRecoveryAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'input' => ['required', 'string', 'min:3', 'max:80'],
        ]);

        $input = trim((string) $validated['input']);
        $isPhone = (bool) preg_match(self::PHONE_PATTERN, $input);

        try {
            $action->execute($input);
        } catch (PasswordResetNoEmailException) {
            return back()
                ->withInput(['input' => $input])
                ->withErrors(['input' => 'No account linked to this email. Try your phone number.']);
        } catch (PasswordResetRateLimitException) {
            return back()
                ->withInput(['input' => $input])
                ->withErrors(['input' => 'Please wait before requesting another code.']);
        }

        if ($isPhone && $request->session()->has('password_reset_user_id')) {
            return redirect()->route('password.otp.show');
        }

        return back()
            ->withInput(['input' => $input])
            ->with('status', __('If an account exists, recovery instructions will be sent shortly.'));
    }

    public function showOtpForm(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('password_reset_user_id')) {
            return redirect()->route('password'.'.'.'request');
        }

        return view('livewire.auth.verify-reset-otp');
    }

    public function verifyOtp(Request $request, VerifyPasswordResetOtpAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $userId = $request->session()->get('password_reset_user_id');

        if ($userId === null) {
            return redirect()->route('password'.'.'.'request');
        }

        try {
            $token = $action->execute((int) $userId, (string) $validated['otp']);
        } catch (PasswordResetOtpException $exception) {
            return back()->withErrors(['otp' => $exception->getMessage()]);
        }

        $request->session()->forget('password_reset_user_id');

        $email = (string) (User::query()->find((int) $userId)->email ?? '');

        return redirect('/reset-password/'.$token.'?email='.urlencode($email));
    }
}
