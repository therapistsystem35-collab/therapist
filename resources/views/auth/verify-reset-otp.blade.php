<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Code — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.favicon')
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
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
                <h1 class="login-card__title">Enter Verification Code</h1>
                <p class="login-card__context">We sent a 6-digit code to your phone or email.</p>
            </header>

            @if (session('status'))
                <div class="login-success">{{ session('status') }}</div>
            @endif

            @if (session('error'))
                <div class="login-error">{{ session('error') }}</div>
            @endif

            @if ($errors->any() && ! $errors->has('otp'))
                <div class="login-error">{{ $errors->first() }}</div>
            @endif

            <form
                class="login-form"
                action="{{ route('password.otp.verify') }}"
                method="POST"
                data-auth-submit
                data-auth-submit-key="verifyOtpSubmitting"
            >
                @csrf

                <div class="form-group">
                    <label class="form-label" for="otp">Verification Code</label>
                    <div class="form-input-wrap">
                        <input
                            type="text"
                            id="otp"
                            name="otp"
                            value="{{ old('otp') }}"
                            class="form-input form-input--otp @error('otp') form-input--error @enderror"
                            inputmode="numeric"
                            maxlength="6"
                            autocomplete="one-time-code"
                            placeholder="000000"
                            required
                            autofocus
                        >
                    </div>
                    <span class="form-error" aria-live="polite">{{ $errors->first('otp') }}</span>
                </div>

                <button type="submit" class="login-button">
                    <span class="login-button__inner">
                        <span class="login-button__label" data-submit-label>
                            <span class="login-button__text">Verify Code</span>
                        </span>
                        <span class="login-button__loader" data-submit-loader hidden>
                            <x-heartbeat-loader size="md" variant="on-primary" />
                        </span>
                    </span>
                </button>
            </form>

            <div class="login-footer login-footer--stacked">
                <a href="{{ route('password.request') }}" class="forgot-link">&larr; Back to forgot password</a>
                <span>Didn't receive a code?</span>
                <form
                    action="{{ route('password.otp.resend') }}"
                    method="POST"
                    class="login-footer__resend-form"
                    data-auth-submit
                    data-auth-submit-key="resendOtpSubmitting"
                >
                    @csrf
                    <button type="submit" class="forgot-link forgot-link--button login-button login-button--text">
                        <span class="login-button__inner">
                            <span class="login-button__label" data-submit-label>
                                <span class="login-button__text">Resend</span>
                            </span>
                            <span class="login-button__loader" data-submit-loader hidden>
                                <x-heartbeat-loader size="sm" />
                            </span>
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
    <script src="{{ asset('js/auth-submit.js') }}?v={{ @filemtime(public_path('js/auth-submit.js')) ?: time() }}"></script>
</body>
</html>
