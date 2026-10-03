<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Set your password — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.favicon')
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
    <x-csp-bootstrap />
    <x-turnstile-scripts />
</head>
<body class="auth-theme-gradient">
    <div class="login-page">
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
                <p class="login-card__tagline">Patient Portal</p>
                <p class="login-card__context">Create a password to activate your account</p>
            </header>

            @if ($errors->any())
                <div class="login-error">{{ $errors->first() }}</div>
            @endif

            <form
                class="login-form"
                action="{{ url('/activate/'.$token) }}"
                method="POST"
                data-auth-submit
                data-auth-submit-key="activateSubmitting"
            >
                @csrf

                <div class="form-group">
                    <label class="form-label" for="password">New password</label>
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
                            autocomplete="new-password"
                            required
                            maxlength="255"
                        >
                    </div>
                    @error('password')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="form-label" for="password_confirmation">Confirm password</label>
                    <div class="form-input-wrap form-input-wrap--password form-input-wrap--icon">
                        <svg class="form-input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                        </svg>
                        <input
                            type="password"
                            id="password_confirmation"
                            name="password_confirmation"
                            class="form-input"
                            placeholder="••••••••"
                            autocomplete="new-password"
                            required
                            maxlength="255"
                        >
                    </div>
                </div>

                <x-turnstile-widget />

                <button type="submit" class="login-button">
                    <span class="login-button__inner">
                        <span class="login-button__label" data-submit-label>
                            <span class="login-button__text">Set password &amp; continue</span>
                        </span>
                        <span class="login-button__loader" data-submit-loader hidden>
                            <x-heartbeat-loader size="md" variant="on-primary" />
                        </span>
                    </span>
                </button>
            </form>
        </div>
    </div>
    <script src="{{ asset('js/auth-submit.js') }}?v={{ @filemtime(public_path('js/auth-submit.js')) ?: time() }}"></script>
</body>
</html>
