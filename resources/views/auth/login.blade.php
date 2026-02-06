<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Thera-Link</title>
    <link rel="stylesheet" href="{{ asset('css/login.css') }}">
</head>
<body>
    <div class="login-page">
        <div class="login-bg-decor" aria-hidden="true">
            <div class="login-bg-icon login-bg-icon--1"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M24 4v40M20 8h8M20 12h8M20 16h8M20 20h8M20 24h8M20 28h8M20 32h8M20 36h8"/></svg></div>
            <div class="login-bg-icon login-bg-icon--2"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="24" cy="24" r="20"/><path d="M12 32c2-4 4-8 8-12 4 4 6 8 8 12M24 8v8M24 36v4"/></svg></div>
            <div class="login-bg-icon login-bg-icon--3"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M24 4v16M24 28v16M4 24h16M28 24h16M24 4l-8 8M24 4l8 8M24 44l-8-8M24 44l8-8"/></svg></div>
            <div class="login-bg-icon login-bg-icon--4"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 32 Q16 24 24 32 Q32 40 40 32"/></svg></div>
            <div class="login-bg-icon login-bg-icon--5"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M16 36 L20 28 L24 32 L28 24 L32 28 L36 20"/></svg></div>
            <div class="login-bg-icon login-bg-icon--6"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="14" y="18" width="20" height="16" rx="2"/><path d="M18 18V14a6 6 0 0 1 12 0v4"/></svg></div>
            <div class="login-bg-icon login-bg-icon--7"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 8l8 16 8-16M12 40h24M18 32c0-4 4-8 12-8s12 4 12 8"/></svg></div>
            <div class="login-bg-icon login-bg-icon--8"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="24" cy="28" r="8"/><path d="M24 20v-12M24 8l-4 4M24 8l4 4"/></svg></div>
            <div class="login-bg-icon login-bg-icon--9"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M28 36c-2 0-4-2-4-4v-8h8v8c0 2-2 4-4 4M20 24v8c0 2-2 4-4 4s-4-2-4-4v-8M24 12v4M24 4v4"/><ellipse cx="24" cy="20" rx="8" ry="6"/></svg></div>
            <div class="login-bg-icon login-bg-icon--10"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 16 Q16 20 24 16 Q32 12 40 16M8 24 Q16 28 24 24 Q32 20 40 24M8 32 Q16 36 24 32 Q32 28 40 32"/></svg></div>
            <div class="login-bg-icon login-bg-icon--11"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M24 4L8 12v12c0 10 6 16 16 20 10-4 16-10 16-20V12L24 4z"/></svg></div>
            <div class="login-bg-icon login-bg-icon--12"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 36l12-24 12 24M16 28h16"/></svg></div>
            <div class="login-bg-icon login-bg-icon--13"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M24 4v40M18 14h12M18 24h12M18 34h12"/><circle cx="24" cy="24" r="4"/></svg></div>
            <div class="login-bg-icon login-bg-icon--14"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M24 4 Q18 16 24 24 Q30 32 24 44"/></svg></div>
        </div>

        <div class="login-card">
            <header class="login-card__header">
                <h1 class="login-card__title">Thera-Link</h1>
                <p class="login-card__tagline">Therapist Management System</p>
                <p class="login-card__context">Secure clinical access for therapists and administrators</p>
                <div class="login-card__divider"></div>
            </header>

            @if (session('error'))
                <div class="login-error">{{ session('error') }}</div>
            @endif

            <form class="login-form" id="loginForm" action="{{ route('login') }}" method="POST">
                @csrf

                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <div class="form-input-wrap">
                        <span class="form-input-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        </span>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-input @error('email') form-input--error @enderror"
                            placeholder="you@example.com"
                            autocomplete="email"
                            required
                        >
                    </div>
                    <span class="form-error" id="emailError" aria-live="polite">{{ $errors->first('email') }}</span>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="form-input-wrap">
                        <span class="form-input-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-input @error('password') form-input--error @enderror"
                            placeholder="••••••••"
                            autocomplete="current-password"
                            required
                        >
                    </div>
                    <div class="form-row">
                        <span class="form-error" id="passwordError" aria-live="polite">{{ $errors->first('password') }}</span>
                        <a href="#" class="forgot-link">Forgot password?</a>
                    </div>
                </div>

                <button type="submit" class="login-button" id="loginBtn">
                    <span class="login-button__text">Sign in securely</span>
                    <span class="login-button__loader" aria-hidden="true"></span>
                </button>
            </form>

            <div class="login-info">
                <span class="login-info__icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/></svg>
                </span>
                <p class="login-info__title">Account Access</p>
                <p class="login-info__text">Accounts are created by system administrators only. Please contact your clinic administrator for access.</p>
                <p class="login-info__contact">
                    <span class="login-info__label">Support:</span>
                    <a href="tel:+961XXXXXXXXX" class="login-info__phone">+961 XX XXX XXX</a>
                </p>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/login.js') }}"></script>
</body>
</html>
