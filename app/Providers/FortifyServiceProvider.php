<?php

namespace App\Providers;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Responses\TwoFactorLoginResponse;
use App\Core\Auth\Services\CreateNewUser;
use App\Core\Auth\Services\MaintenanceModeLoginService;
use App\Core\Auth\Services\ResetUserPassword;
use App\Domains\Users\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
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
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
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
            $username = Fortify::username();
            $user = User::query()->where($username, $request->input($username))->first();

            if ($user === null || ! Hash::check((string) $request->input('password'), (string) $user->password)) {
                return null;
            }

            $maintenanceLogin = app(MaintenanceModeLoginService::class);

            if (! $maintenanceLogin->canLogin((string) $user->email)) {
                throw ValidationException::withMessages([
                    $username => [$maintenanceLogin->maintenanceBlockedMessage()],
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
            $throttleKey = Str::transliterate(
                Str::lower($request->input(Fortify::username())) . '|' . $request->ip()
            );

            // Check if account is locked or blocked BEFORE attempting login
            $email = (string) $request->input(Fortify::username(), '');
            if ($email) {
                $lockStatus = \App\Core\Auth\Services\LoginAttemptService::isLocked($email);
                if ($lockStatus['locked']) {
                    return Limit::perMinute(0)->by($throttleKey)->response(function () use ($lockStatus) {
                        return redirect('/login')
                            ->withInput(request()->only('email'))
                            ->with('error', $lockStatus['message'])
                            ->with('locked_until', $lockStatus['locked_until']?->timestamp);
                    });
                }
            }

            return Limit::perMinute(60)->by('persecond:' . $throttleKey);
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
