<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Login — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.favicon')
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
    <x-csp-bootstrap />
    <x-turnstile-scripts />
</head>
<body class="auth-theme-gradient">
    @php
        use App\Support\Localization\PublicLocaleRoute;

        $loginLockout = session('login_lockout');
        $loginIdentifier = old('email', '');

        if (! is_array($loginLockout) && is_string($loginIdentifier) && $loginIdentifier !== '') {
            $lockStatus = \App\Core\Auth\Services\LoginAttemptService::isLocked($loginIdentifier);
            $loginLockout = \App\Core\Auth\Services\LoginAttemptService::flashDataForStatus($lockStatus);
        }

        $lockoutBlocked = is_array($loginLockout) && (bool) ($loginLockout['blocked'] ?? false);
        $lockoutSeconds = is_array($loginLockout) ? max(0, (int) ($loginLockout['seconds_remaining'] ?? 0)) : 0;
        $lockoutActive = $lockoutBlocked || $lockoutSeconds > 0;
    @endphp
    <div class="login-page login-page--fit-viewport">
        <a href="{{ PublicLocaleRoute::home() }}" class="login-page-home-btn">
            <svg class="login-page-home-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M3 10.5 12 3l9 7.5"/>
                <path d="M5 9.5V20a1 1 0 0 0 1 1h4v-5h4v5h4a1 1 0 0 0 1-1V9.5"/>
            </svg>
            <span>Back to home</span>
        </a>
        <div class="login-card">
            <header class="login-card__header">
                <div class="login-card__logo-wrap">
                    <img
                        src="{{ asset('Images/Logo-dashboards.webp') }}"
                        alt="TheraLink Logo"
                        class="login-card__logo"
                        width="703"
                        height="497"
                        loading="eager"
                        decoding="async"
                    >
                </div>
                <p class="login-card__tagline">Therapist Management System</p>
                <p class="login-card__context">Secure access for therapists and patients</p>
            </header>

            @if (session('error'))
                <div class="login-error">{{ session('error') }}</div>
            @endif

            @if (session('status'))
                <div class="login-success">{{ session('status') }}</div>
            @endif

            @if ($errors->any() && !$errors->has('email') && !$errors->has('password'))
                <div class="login-error">{{ $errors->first() }}</div>
            @endif

            <form
                class="login-form"
                id="loginForm"
                action="{{ route('login') }}"
                method="POST"
            >
                @csrf
                <input type="hidden" name="timezone" id="deviceTimezone">
                <input type="hidden" name="screen_resolution" id="deviceScreenResolution">

                <div class="form-group">
                    <label class="form-label" for="email">Email or Phone Number</label>
                    <div class="form-input-wrap form-input-wrap--icon">
                        <svg class="form-input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
                        </svg>
                        <input
                            type="text"
                            id="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-input @error('email') form-input--error @enderror"
                            placeholder="Email or phone number (+961...)"
                            autocomplete="username"
                            required
                            maxlength="255"
                        >
                    </div>
                    <span class="form-error" id="emailError" aria-live="polite">{{ $errors->first('email') }}</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="form-input-wrap form-input-wrap--password form-input-wrap--icon">
                        <svg class="form-input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                        </svg>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-input @error('password') form-input--error @enderror"
                            placeholder="••••••••"
                            autocomplete="current-password"
                            required
                            maxlength="255"
                        >
                        <button type="button" class="form-input-toggle" id="passwordToggle" aria-label="Show password" title="Show password">
                            <svg class="form-input-toggle__icon form-input-toggle__icon--show" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="form-input-toggle__icon form-input-toggle__icon--hide" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                    <div class="form-row form-row--forgot">
                        <span class="form-error" id="passwordError" aria-live="polite">{{ $errors->first('password') }}</span>
                        <a href="{{ route('password'.'.'.'request') }}" class="forgot-link">Forgot password?</a>
                    </div>
                </div>

                <x-turnstile-widget />

                <button
                    type="submit"
                    class="login-button"
                    id="loginBtn"
                    @if ($lockoutActive) disabled @endif
                    data-lockout-active="{{ $lockoutActive ? 'true' : 'false' }}"
                    data-lockout-blocked="{{ $lockoutBlocked ? 'true' : 'false' }}"
                    data-lockout-seconds="{{ $lockoutSeconds }}"
                    data-lockout-idle-label="Sign In"
                    data-lockout-blocked-label="Contact administrator"
                >
                    <span class="login-button__inner">
                        <span class="login-button__label" data-submit-label>
                            <span class="login-button__text">
                                @if ($lockoutBlocked)
                                    Contact administrator
                                @elseif ($lockoutSeconds > 0)
                                    Sign In disabled
                                @else
                                    Sign In
                                @endif
                            </span>
                        </span>
                        <span class="login-button__loader" data-submit-loader hidden>
                            <x-heartbeat-loader size="md" variant="on-primary" />
                        </span>
                    </span>
                </button>
            </form>

            <p class="login-footer">Accounts are created by clinic administrators. <a href="{{ PublicLocaleRoute::contact() }}" class="login-footer__link">Contact</a> your administrator for access.</p>
        </div>
    </div>

    <x-loading.css-gate />
    @php
        $pageLoaderCssPath = public_path('css/shared/page-loader.css');
        $pageLoaderCssVer = is_file($pageLoaderCssPath) ? (string) filemtime($pageLoaderCssPath) : (string) time();
        $loadingCssPath = public_path('css/shared/loading.css');
        $loadingCssVer = is_file($loadingCssPath) ? (string) filemtime($loadingCssPath) : (string) time();
        $loadingJsPath = public_path('js/shared/loading-actions.js');
        $loadingJsVer = is_file($loadingJsPath) ? (string) filemtime($loadingJsPath) : (string) time();
    @endphp
    <link href="{{ asset('css/shared/page-loader.css') }}?v={{ $pageLoaderCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/shared/loading.css') }}?v={{ $loadingCssVer }}" rel="stylesheet">
    <script src="{{ asset('js/shared/loading-actions.js') }}?v={{ $loadingJsVer }}" nonce="{{ $cspNonce }}"></script>
    <script src="{{ asset('js/login.js') }}" nonce="{{ $cspNonce }}"></script>
</body>
</html>
