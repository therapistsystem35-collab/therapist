<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Email — TheraLink</title>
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
                <h1 class="login-card__title">Verify Email</h1>
                <p class="login-card__context">
                    Please verify your email address by clicking the link we just emailed you.
                </p>
            </header>

            @if (session('status') == 'verification-link-sent')
                <div class="login-success">
                    A new verification link has been sent to your email address.
                </div>
            @endif

            <form
                class="login-form"
                method="POST"
                action="{{ route('verification.send') }}"
                data-auth-submit
                data-auth-submit-key="resendVerificationSubmitting"
            >
                @csrf
                <button type="submit" class="login-button">
                    <span class="login-button__inner">
                        <span class="login-button__label" data-submit-label>
                            <span class="login-button__text">Resend verification email</span>
                        </span>
                        <span class="login-button__loader" data-submit-loader hidden>
                            <x-heartbeat-loader size="md" variant="on-primary" />
                        </span>
                    </span>
                </button>
            </form>

            <div class="login-footer login-footer--stacked">
                <form
                    method="POST"
                    action="{{ route('logout') }}"
                    data-auth-submit
                    data-auth-submit-key="logoutSubmitting"
                >
                    @csrf
                    <button type="submit" class="forgot-link forgot-link--button login-button login-button--text" data-test="logout-button">
                        <span class="login-button__inner">
                            <span class="login-button__label" data-submit-label>
                                <span class="login-button__text">Log out</span>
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
