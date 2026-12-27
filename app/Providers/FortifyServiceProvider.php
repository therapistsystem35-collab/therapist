<?php

namespace App\Providers;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Responses\TwoFactorLoginResponse;
use App\Core\Auth\Services\CreateNewUser;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Auth\Services\ResetUserPassword;
use App\Core\Auth\Support\AuthSpaResponse;
use App\Core\Auth\Support\LoginSpaResponse;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest;

class FortifyServiceProvider extends ServiceProvider
{
    /** Max failed login POSTs per source IP per minute (credential-spray guard). */
    private const int LOGIN_IP_ATTEMPTS_PER_MINUTE = 10;

    /** Per IP limits of the unauthenticated recovery and activation forms. Offices share one IP, so not too tight. */
    private const int RECOVERY_SENDS_PER_IP_PER_MINUTE = 15;

    private const int RECOVERY_SENDS_PER_IP_PER_HOUR = 60;

    private const int OTP_CHECKS_PER_IP_PER_MINUTE = 20;

    private const int ACTIVATIONS_PER_IP_PER_MINUTE = 20;

    private const string THROTTLED_MESSAGE = 'Too many attempts from this network. Please wait a few minutes and try again.';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        $this->app->bind(
            LoginRequest::class,
            \App\Core\Auth\Http\Requests\LoginRequest::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureFailedLoginListener();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $input = trim((string) $request->input('email'));

            // Phone detection: starts with + or consists of digits / spaces / dashes.
            // Admins and therapists always use email; patients log in with phone.
            $isPhone = (bool) preg_match('/^\+?[\d\s\-]{7,20}$/', $input);

            $user = $isPhone
                ? UserCredentialGuard::findAuthenticatableByPhone($input)
                : UserCredentialGuard::findAuthenticatableByEmail($input);

            $password = (string) $request->input('password');
            $passwordHash = ($user !== null && ! $user->trashed())
                ? (string) $user->password
                : self::timingSafeDummyPasswordHash();

            // Soft-deleted accounts are excluded from authenticatable queries and cannot log in.
            if ($user === null || $user->trashed() || ! Hash::check($password, $passwordHash)) {
                return null;
            }

            // Before any session or 2FA challenge: during maintenance only admins get past here.
            $maintenance = app(MaintenanceModeService::class);

            if (! $maintenance->allowsUser($user)) {
                throw ValidationException::withMessages([
                    Fortify::username() => [$maintenance->blockedMessage()],
                ]);
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => app(SpaController::class)->login(request()));
        Fortify::verifyEmailView(fn () => app(SpaController::class)->signedInAuth(request()));
        Fortify::twoFactorChallengeView(fn () => app(SpaController::class)->guestAuth(request()));
        Fortify::confirmPasswordView(fn () => app(SpaController::class)->signedInAuth(request()));
        // Register view removed: registration is disabled (auth-first, admins create users).
        Fortify::resetPasswordView(fn () => app(SpaController::class)->guestAuth(request()));
        Fortify::requestPasswordResetLinkView(fn () => app(SpaController::class)->guestAuth(request()));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $limits = [
                Limit::perMinute(self::LOGIN_IP_ATTEMPTS_PER_MINUTE)
                    ->by('login-ip:'.$request->ip())
                    ->response(function (Request $request, array $headers) {
                        $retryAfter = (int) ($headers['Retry-After'] ?? 60);
                        $message = trans('auth.throttle', [
                            'seconds' => $retryAfter,
                            'minutes' => (int) ceil($retryAfter / 60),
                        ]);

                        if ($request->expectsJson()) {
                            return LoginSpaResponse::banner($message);
                        }

                        return redirect('/login')
                            ->withInput($request->only(Fortify::username()))
                            ->with('error', $message);
                    }),
            ];

            $throttleKey = Str::transliterate(
                Str::lower($request->input(Fortify::username())).'|'.$request->ip()
            );

            // Check if account is locked or blocked BEFORE attempting login
            $email = (string) $request->input(Fortify::username(), '');
            if ($email !== '') {
                $lockStatus = LoginAttemptService::isLocked($email);
                if ($lockStatus['locked']) {
                    $flash = LoginAttemptService::flashDataForStatus($lockStatus);
                    $message = $lockStatus['message'] ?? LoginAttemptService::genericFailureMessage();

                    $request->session()->flash('login_lockout', $flash);

                    if ($request->expectsJson()) {
                        throw new HttpResponseException(
                            LoginSpaResponse::field(
                                Fortify::username(),
                                $message,
                                LoginSpaResponse::lockoutFromFlash($flash, $message),
                            ),
                        );
                    }

                    throw ValidationException::withMessages([
                        Fortify::username() => [$message],
                    ]);
                }
            }

            $limits[] = Limit::perMinute(60)->by('persecond:'.$throttleKey);

            return $limits;
        });

        // Password recovery sends (forgot password, resend code). PasswordRecoveryService already caps sends per
        // account; this caps one network spraying many phones or emails (message cost, account probing).
        RateLimiter::for('password-recovery', fn (Request $request): array => [
            Limit::perMinute(self::RECOVERY_SENDS_PER_IP_PER_MINUTE)->by('recovery-ip-min:'.$request->ip())
                ->response(fn (Request $request) => self::authThrottled()),
            Limit::perHour(self::RECOVERY_SENDS_PER_IP_PER_HOUR)->by('recovery-ip-hour:'.$request->ip())
                ->response(fn (Request $request) => self::authThrottled()),
        ]);

        // Reset code checks. Each code already dies after OTP_MAX_ATTEMPTS wrong tries; this bounds one network.
        RateLimiter::for('password-otp-verify', fn (Request $request): Limit => Limit::perMinute(self::OTP_CHECKS_PER_IP_PER_MINUTE)
            ->by('otp-verify-ip:'.$request->ip())
            ->response(fn (Request $request) => self::authThrottled()));

        // Account activation submits: each one hashes a password and may call Turnstile.
        RateLimiter::for('account-activation', fn (Request $request): Limit => Limit::perMinute(self::ACTIVATIONS_PER_IP_PER_MINUTE)
            ->by('activation-ip:'.$request->ip())
            ->response(function (Request $request) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => self::THROTTLED_MESSAGE,
                        'errors' => ['password' => [self::THROTTLED_MESSAGE]],
                    ], 422);
                }

                return back()->withErrors(['password' => self::THROTTLED_MESSAGE]);
            }));
    }

    /** The banner the recovery forms already show for "please wait", as a redirect or the SPA's JSON. */
    private static function authThrottled(): JsonResponse|RedirectResponse
    {
        return AuthSpaResponse::fromRedirect(back()->with('error', self::THROTTLED_MESSAGE));
    }

    private function configureFailedLoginListener(): void
    {
        Event::listen(
            Failed::class,
            function (Failed $event): void {
                $email = $event->credentials['email'] ?? '';
                if ($email) {
                    LoginAttemptService::recordFailedAttempt($email);
                }
            }
        );
    }

    /**
     * Valid bcrypt-shaped hash used when no user exists so Hash::check() cost matches real accounts.
     */
    private static function timingSafeDummyPasswordHash(): string
    {
        static $hash = null;

        if ($hash === null) {
            $rounds = max(4, min(31, (int) env('BCRYPT_ROUNDS', 12)));
            $hash = sprintf('$2y$%02d$', $rounds).str_repeat('a', 53);
        }

        return $hash;
    }
}
