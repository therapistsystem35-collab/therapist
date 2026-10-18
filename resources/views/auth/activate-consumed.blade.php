<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Already activated — TheraLink</title>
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
                <p class="login-card__tagline">Account already activated</p>
            </header>

            <p class="login-card__context text-center mb-6">
                You have already activated your account. Log in to continue.
            </p>

            <a href="{{ url('/login') }}" class="login-btn block text-center no-underline">
                Go to login
            </a>
        </div>
    </div>
</body>
</html>
