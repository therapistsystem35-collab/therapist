<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — TheraLink</title>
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
                <h1 class="login-card__title">Forgot Password</h1>
                <p class="login-card__context">Enter your phone number or email address</p>
            </header>

            @if (session('status'))
                <div class="login-success">{{ session('status') }}</div>
            @endif

            @if (session('error'))
                <div class="login-error">{{ session('error') }}</div>
            @endif

            @if ($errors->any() && ! $errors->has('input'))
                <div class="login-error">{{ $errors->first() }}</div>
            @endif

            <form
                class="login-form"
                action="{{ route('password.email') }}"
                method="POST"
                data-auth-submit
                data-auth-submit-key="forgotPasswordSubmitting"
            >
                @csrf

                <div class="form-group">
                    <label class="form-label" for="input">Phone or Email</label>
                    <div class="form-input-wrap form-input-wrap--icon">
                        <svg class="form-input-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
                        </svg>
                        <input
                            type="text"
                            id="input"
                            name="input"
                            value="{{ old('input') }}"
                            class="form-input @error('input') form-input--error @enderror"
                            placeholder="+961 71 234 567 or name@email.com"
                            autocomplete="username"
                            required
                            autofocus
                            maxlength="80"
                        >
                    </div>
                    <span class="form-error" aria-live="polite">{{ $errors->first('input') }}</span>
                </div>

                <x-turnstile-widget />

                <button type="submit" class="login-button">
                    <span class="login-button__inner">
                        <span class="login-button__label" data-submit-label>
                            <span class="login-button__text">Send Code</span>
                        </span>
                        <span class="login-button__loader" data-submit-loader hidden>
                            <x-heartbeat-loader size="md" variant="on-primary" />
                        </span>
                    </span>
                </button>
            </form>

            <p class="login-footer">
                <a href="{{ route('login') }}" class="forgot-link">← Back to login</a>
            </p>
        </div>
    </div>
    <script src="{{ asset('js/auth-submit.js') }}?v={{ @filemtime(public_path('js/auth-submit.js')) ?: time() }}"></script>
</body>
</html>
