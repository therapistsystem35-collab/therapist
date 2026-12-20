<?php

declare(strict_types=1);

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\Exceptions\PasswordResetSubmitRateLimitException;
use App\Core\Auth\Support\PasswordResetSubmitGuard;
use App\Core\Logging\LogRedactor;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Actions\CompletePasswordReset;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\PasswordResetResponse;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Fortify;

final class ResetPasswordController extends Controller
{
    public function __construct(
        private readonly StatefulGuard $guard,
    ) {}

    public function store(Request $request): Responsable|RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            Fortify::email() => 'required|email',
            'password' => 'required',
        ]);

        $email = strtolower(trim((string) $request->input(Fortify::email(), '')));
        $ip = (string) $request->ip();

        try {
            PasswordResetSubmitGuard::check($email, $ip);
        } catch (PasswordResetSubmitRateLimitException $exception) {
            Log::warning('PasswordReset: submit rate limit exceeded', [
                'masked_contact' => LogRedactor::maskContact($email),
                'ip' => $ip,
            ]);

            return back()
                ->withInput($request->only(Fortify::email()))
                ->withErrors([Fortify::email() => $exception->getMessage()]);
        }

        $status = $this->broker()->reset(
            $request->only(Fortify::email(), 'password', 'password_confirmation', 'token'),
            function ($user) use ($request, $email, $ip): void {
                app(ResetsUserPasswords::class)->reset($user, $request->all());

                app(CompletePasswordReset::class)($this->guard, $user);

                PasswordResetSubmitGuard::clear($email, $ip);
            }
        );

        return $status === Password::PASSWORD_RESET
            ? app(PasswordResetResponse::class, ['status' => $status])
            : app(FailedPasswordResetResponse::class, ['status' => $status]);
    }

    protected function broker(): PasswordBroker
    {
        return Password::broker(config('fortify.passwords'));
    }
}
