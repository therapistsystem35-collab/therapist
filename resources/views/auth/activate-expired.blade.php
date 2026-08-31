<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Link expired — TheraLink</title>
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
                        src="{{ asset('Images/Logo-dashboards.png') }}"
                        alt="TheraLink Logo"
                        class="login-card__logo"
                        loading="eager"
                    >
                </div>
                <p class="login-card__tagline">Activation link expired</p>
            </header>

            <p class="login-card__context" style="text-align: center; margin-bottom: 1.5rem;">
                This link has expired. Ask your therapist or administrator to resend a new activation link.
            </p>

            <a href="{{ url('/login') }}" class="login-btn" style="display: block; text-align: center; text-decoration: none;">
                Back to login
            </a>
        </div>
    </div>
</body>
</html>
