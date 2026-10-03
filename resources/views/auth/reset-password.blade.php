<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.favicon')
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
    <x-csp-bootstrap />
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
                <h1 class="login-card__title">Reset Password</h1>
                <p class="login-card__context">Choose a new password for your account.</p>
            </header>

            @if (session('status'))
                <div class="login-success">{{ session('status') }}</div>
            @endif

            @if ($errors->any() && ! $errors->has('password') && ! $errors->has('password_confirmation'))
                <div class="login-error">{{ $errors->first() }}</div>
            @endif

            <form
                class="login-form"
                action="{{ route('password.update') }}"
                method="POST"
                data-auth-submit
                data-auth-submit-key="resetPasswordSubmitting"
            >
                @csrf

                <input type="hidden" name="token" value="{{ request()->route('token') }}">
                <input type="hidden" name="email" value="{{ $email ?? old('email', request('email')) }}">

                <div class="form-group">
                    <label class="form-label" for="password">New Password</label>
                    <div class="form-input-wrap form-input-wrap--password">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-input @error('password') form-input--error @enderror"
                            placeholder="••••••••"
                            autocomplete="new-password"
                            required
                            maxlength="255"
                            autofocus
                        >
                        <button type="button" class="form-input-toggle" aria-label="Show password" title="Show password">
                            <svg class="form-input-toggle__icon form-input-toggle__icon--show" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="form-input-toggle__icon form-input-toggle__icon--hide" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                    <span class="form-error" aria-live="polite">{{ $errors->first('password') }}</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password_confirmation">Confirm Password</label>
                    <div class="form-input-wrap form-input-wrap--password">
                        <input
                            type="password"
                            id="password_confirmation"
                            name="password_confirmation"
                            class="form-input @error('password_confirmation') form-input--error @enderror"
                            placeholder="••••••••"
                            autocomplete="new-password"
                            required
                            maxlength="255"
                        >
                        <button type="button" class="form-input-toggle" aria-label="Show password" title="Show password">
                            <svg class="form-input-toggle__icon form-input-toggle__icon--show" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="form-input-toggle__icon form-input-toggle__icon--hide" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                    <span class="form-error" aria-live="polite">{{ $errors->first('password_confirmation') }}</span>
                </div>

                <button type="submit" class="login-button">
                    <span class="login-button__inner">
                        <span class="login-button__label" data-submit-label>
                            <span class="login-button__text">Reset Password</span>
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
    <script nonce="{{ $cspNonce }}">
        document.querySelectorAll('.form-input-toggle').forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                var input = toggle.closest('.form-input-wrap').querySelector('.form-input');
                var isPassword = input.type === 'password';
                input.type = isPassword ? 'text' : 'password';
                toggle.classList.toggle('is-visible', isPassword);
                toggle.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
                toggle.setAttribute('title', isPassword ? 'Hide password' : 'Show password');
            });
        });
    </script>
</body>
</html>
