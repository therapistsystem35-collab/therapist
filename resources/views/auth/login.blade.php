<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — TheraLink</title>
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
    <x-turnstile-scripts />
</head>
<body>
    <div class="login-page">
        <div class="login-card">
            <header class="login-card__header">
                <div class="login-card__logo-wrap">
                    <img
                        src="{{ asset('Images/Logo.png') }}"
                        alt="TheraLink Logo"
                        class="login-card__logo"
                        loading="eager"
                    >
                </div>
                <p class="login-card__tagline">Therapist Management System</p>
                <p class="login-card__context">Secure access for therapists and administrators</p>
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
                data-locked-until="{{ session('locked_until') ?? '' }}"
            >
                @csrf
                <input type="hidden" name="timezone" id="deviceTimezone">
                <input type="hidden" name="screen_resolution" id="deviceScreenResolution">

                <div class="form-group">
                    <label class="form-label" for="email">Email or Phone Number</label>
                    <div class="form-input-wrap">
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
                    <div class="form-input-wrap form-input-wrap--password">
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

                <button type="submit" class="login-button" id="loginBtn">
                    <span class="login-button__text">Sign In</span>
                    <span class="login-button__loader" aria-hidden="true"></span>
                </button>
            </form>

            <p class="login-footer">Accounts are created by clinic administrators. Contact your administrator for access.</p>
        </div>
    </div>

    <script src="{{ asset('js/login.js') }}"></script>
</body>
</html>
