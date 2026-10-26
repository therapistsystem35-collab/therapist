@props([
    // false: never disable the submit button. The page shows its own reason on submit instead (booking).
    'gate' => true,
])

@php
    use Illuminate\Support\Facades\Vite;

    $cspNonce = Vite::cspNonce() ?? Vite::useCspNonce();
@endphp
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="{{ $cspNonce }}"></script>
<script nonce="{{ $cspNonce }}">
/**
 * Turnstile state machine — shared across login, forgot-password, and activate.
 *
 * Locates the submit button by traversing from .cf-turnstile → closest form →
 * button[type="submit"], so it works without requiring an id on the button.
 *
 * Security note: this is UX gating only. The server-side TurnstileService check
 * (VerifyTurnstileTokenAction) is the real security boundary and remains independent.
 */
(function () {
    'use strict';

    var gate = @js((bool) $gate);

    function getTurnstileForm() {
        var widget = document.querySelector('.cf-turnstile');
        return widget ? widget.closest('form') : null;
    }

    function getSubmitButton() {
        var form = getTurnstileForm();
        return form ? form.querySelector('button[type="submit"]') : null;
    }

    function setStatus(text) {
        var el = document.getElementById('turnstile-status');
        if (el) {
            el.textContent = text;
        }
    }

    function disableSubmitOnly() {
        if (!gate) {
            return;
        }
        var btn = getSubmitButton();
        if (btn) {
            btn.disabled = true;
        }
    }

    function disableSubmit(statusText) {
        disableSubmitOnly();
        setStatus(statusText || '');
    }

    function enableSubmit() {
        var btn = getSubmitButton();
        if (btn) {
            btn.disabled = false;
        }
        setStatus('');
    }

    // Disable submit until the widget resolves; no status text until interaction.
    document.addEventListener('DOMContentLoaded', function () {
        disableSubmitOnly();
    });

    // Named global callbacks referenced by data-* attributes on the widget.
    window.theralink_turnstileAfterInteractive = function () {
        setStatus('Checking you\u2019re not a robot\u2026');
    };

    window.theralink_turnstileOnSuccess = function () {
        enableSubmit();
    };

    window.theralink_turnstileOnExpired = function () {
        disableSubmit('Verification expired, refreshing\u2026');
    };

    window.theralink_turnstileOnError = function () {
        disableSubmit('Unable to verify. Please try again.');
    };

    window.theralink_turnstileOnTimeout = function () {
        disableSubmit('Unable to verify. Please try again.');
    };
})();
</script>
