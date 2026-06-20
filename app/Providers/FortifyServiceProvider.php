<?php

namespace App\Providers;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Responses\TwoFactorLoginResponse;
use App\Core\Auth\Services\CreateNewUser;
use App\Core\Auth\Services\MaintenanceModeLoginService;
use App\Core\Auth\Services\ResetUserPassword;
use App\Domains\Users\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /** Max failed login POSTs per source IP per minute (credential-spray guard). */
    private const int LOGIN_IP_ATTEMPTS_PER_MINUTE = 10;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        $this->app->bind(
            \Laravel\Fortify\Http\Requests\LoginRequest::class,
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

            if ($isPhone) {
                $user = $this->findUserByPhone($input);
            } else {
                $user = User::query()->where('email', $input)->first();
            }

            if ($user === null || ! Hash::check((string) $request->input('password'), (string) $user->password)) {
                return null;
            }

            $maintenanceLogin = app(MaintenanceModeLoginService::class);

            if (! $maintenanceLogin->canLogin((string) $user->email)) {
                throw ValidationException::withMessages([
                    Fortify::username() => [$maintenanceLogin->maintenanceBlockedMessage()],
                ]);
            }

            return $user;
        });
    }

    /**
     * Look up a user by phone number.  Both the stored value and the input are
     * stripped to digits-only before comparison so formatting differences
     * (+961 71 234 567 vs +96171234567 vs 96171234567) never block a valid login.
     */
    private function findUserByPhone(string $input): ?User
    {
        $normalized = (string) preg_replace('/\D+/', '', $input);

        if ($normalized === '') {
            return null;
        }

        // Try the three most common storage formats before falling back to
        // a full-table normalised scan (which is acceptable at clinic scale).
        $user = User::query()
            ->where(function ($q) use ($input, $normalized): void {
                $q->where('phone', $input)            // stored exactly as typed
                  ->orWhere('phone', $normalized)     // stored digits-only
                  ->orWhere('phone', '+'.$normalized); // stored with leading +
            })
            ->first();

        if ($user !== null) {
            return $user;
        }

        // Normalised fallback: strip non-digits from every stored number and
        // compare.  Covers edge cases like stored "(961) 71-234-567".
        return User::query()
            ->whereNotNull('phone')
            ->get()
            ->first(fn (User $u) => preg_replace('/\D+/', '', (string) $u->phone) === $normalized);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::verifyEmailView(fn () => view('livewire.auth.verify-email'));
        Fortify::twoFactorChallengeView(fn () => view('livewire.auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('livewire.auth.confirm-password'));
        // Register view removed: registration is disabled (auth-first, admins create users).
        Fortify::resetPasswordView(fn () => view('livewire.auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('livewire.auth.forgot-password'));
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

                        return redirect('/login')
                            ->withInput($request->only(Fortify::username()))
                            ->with('error', trans('auth.throttle', [
                                'seconds' => $retryAfter,
                                'minutes' => (int) ceil($retryAfter / 60),
                            ]));
                    }),
            ];

            $throttleKey = Str::transliterate(
                Str::lower($request->input(Fortify::username())).'|'.$request->ip()
            );

            // Check if account is locked or blocked BEFORE attempting login
            $email = (string) $request->input(Fortify::username(), '');
            if ($email !== '') {
                $lockStatus = \App\Core\Auth\Services\LoginAttemptService::isLocked($email);
                if ($lockStatus['locked']) {
                    throw new HttpResponseException(
                        redirect('/login')
                            ->withInput($request->only(Fortify::username()))
                            ->with('error', $lockStatus['message'])
                            ->with('locked_until', $lockStatus['locked_until']?->timestamp)
                    );
                }
            }

            $limits[] = Limit::perMinute(60)->by('persecond:'.$throttleKey);

            return $limits;
        });
    }

    private function configureFailedLoginListener(): void
    {
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Auth\Events\Failed::class,
            function (\Illuminate\Auth\Events\Failed $event): void {
                $email = $event->credentials['email'] ?? '';
                if ($email) {
                    $result = \App\Core\Auth\Services\LoginAttemptService::recordFailedAttempt($email);
                    // Store message in session for display
                    session()->flash('error', $result['message']);
                    session()->flash('locked_until', $result['locked_until']?->timestamp);
                }
            }
        );
    }
}
