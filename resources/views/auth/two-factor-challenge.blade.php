<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Two-Factor Authentication — TheraLink</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.favicon')
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
    <x-csp-bootstrap />
</head>
<body class="auth-theme-gradient">
    @php
        $useRecovery = old('recovery_code') !== null || $errors->has('recovery_code');
    @endphp
    <div class="login-page" data-two-factor-challenge data-mode="{{ $useRecovery ? 'recovery' : 'code' }}">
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
                <h1 class="login-card__title" data-2fa-title-code @if ($useRecovery) hidden @endif>Authentication Code</h1>
                <h1 class="login-card__title" data-2fa-title-recovery @if (! $useRecovery) hidden @endif>Recovery Code</h1>
                <p class="login-card__context" data-2fa-desc-code @if ($useRecovery) hidden @endif>
                    Enter the code from your authenticator app.
                </p>
                <p class="login-card__context" data-2fa-desc-recovery @if (! $useRecovery) hidden @endif>
                    Enter one of your emergency recovery codes.
                </p>
            </header>

            @if (session('status'))
                <div class="login-success">{{ session('status') }}</div>
            @endif

            @if ($errors->any() && ! $errors->has('code') && ! $errors->has('recovery_code'))
                <div class="login-error">{{ $errors->first() }}</div>
            @endif

            <form
                class="login-form"
                action="{{ route('two-factor.login.store') }}"
                method="POST"
                data-auth-submit
                data-auth-submit-key="twoFactorSubmitting"
            >
                @csrf

                <div class="form-group" data-2fa-panel="code" @if ($useRecovery) hidden @endif>
                    <label class="form-label" for="code">Authentication Code</label>
                    <div class="form-input-wrap">
                        <input
                            type="text"
                            id="code"
                            name="code"
                            value="{{ old('code') }}"
                            class="form-input form-input--otp @error('code') form-input--error @enderror"
                            inputmode="numeric"
                            maxlength="6"
                            autocomplete="one-time-code"
                            placeholder="000000"
                            @if (! $useRecovery) required autofocus @endif
                        >
                    </div>
                    <span class="form-error" aria-live="polite">{{ $errors->first('code') }}</span>
                </div>

                <div class="form-group" data-2fa-panel="recovery" @if (! $useRecovery) hidden @endif>
                    <label class="form-label" for="recovery_code">Recovery Code</label>
                    <div class="form-input-wrap">
                        <input
                            type="text"
                            id="recovery_code"
                            name="recovery_code"
                            value="{{ old('recovery_code') }}"
                            class="form-input @error('recovery_code') form-input--error @enderror"
                            autocomplete="one-time-code"
                            placeholder="xxxxxxxx-xxxxxxxx"
                            @if ($useRecovery) required autofocus @endif
                        >
                    </div>
                    <span class="form-error" aria-live="polite">{{ $errors->first('recovery_code') }}</span>
                </div>

                <button type="submit" class="login-button">
                    <span class="login-button__inner">
                        <span class="login-button__label" data-submit-label>
                            <span class="login-button__text">Continue</span>
                        </span>
                        <span class="login-button__loader" data-submit-loader hidden>
                            <x-heartbeat-loader size="md" variant="on-primary" />
                        </span>
                    </span>
                </button>
            </form>

            <p class="login-footer">
                <button type="button" class="forgot-link forgot-link--button" data-2fa-toggle>
                    <span data-2fa-toggle-to-recovery @if ($useRecovery) hidden @endif>Use a recovery code instead</span>
                    <span data-2fa-toggle-to-code @if (! $useRecovery) hidden @endif>Use an authentication code instead</span>
                </button>
            </p>
        </div>
    </div>

    <script src="{{ asset('js/auth-submit.js') }}?v={{ @filemtime(public_path('js/auth-submit.js')) ?: time() }}"></script>
    <script nonce="{{ $cspNonce }}">
        (function () {
            var root = document.querySelector('[data-two-factor-challenge]');
            if (!root) return;

            var codeInput = document.getElementById('code');
            var recoveryInput = document.getElementById('recovery_code');
            var toggle = root.querySelector('[data-2fa-toggle]');

            function setMode(mode) {
                var isRecovery = mode === 'recovery';
                root.setAttribute('data-mode', mode);

                root.querySelectorAll('[data-2fa-panel="code"]').forEach(function (el) {
                    el.hidden = isRecovery;
                });
                root.querySelectorAll('[data-2fa-panel="recovery"]').forEach(function (el) {
                    el.hidden = !isRecovery;
                });
                root.querySelectorAll('[data-2fa-title-code], [data-2fa-desc-code], [data-2fa-toggle-to-recovery]').forEach(function (el) {
                    el.hidden = isRecovery;
                });
                root.querySelectorAll('[data-2fa-title-recovery], [data-2fa-desc-recovery], [data-2fa-toggle-to-code]').forEach(function (el) {
                    el.hidden = !isRecovery;
                });

                if (codeInput) {
                    codeInput.required = !isRecovery;
                    codeInput.value = '';
                    if (!isRecovery) codeInput.focus();
                }
                if (recoveryInput) {
                    recoveryInput.required = isRecovery;
                    recoveryInput.value = '';
                    if (isRecovery) recoveryInput.focus();
                }
            }

            if (toggle) {
                toggle.addEventListener('click', function () {
                    setMode(root.getAttribute('data-mode') === 'recovery' ? 'code' : 'recovery');
                });
            }
        })();
    </script>
</body>
</html>
