@props([
    // true: the submit button is disabled until the check passes (sign in, password reset, activate).
    // false (booking): the button reads "Checking…" until the token arrives; a press made before that is
    // held and sent by itself once the token is there, and a real failure offers Try again.
    'gate' => true,
    // Hold mode only: seconds to wait for a token before the failure and Try again are shown. Null or 0
    // waits for Cloudflare's own error and timeout callbacks only.
    'timeout' => null,
])

@if (config('services.turnstile.enabled'))
@php
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce();
    $turnstileTimeoutMs = max(0, (int) $timeout) * 1000;
    $turnstileText = [
        'checking' => __('turnstile.checking_status'),
        'held' => __('turnstile.held'),
        'interactive' => __('turnstile.interactive'),
        'expired' => __('turnstile.expired'),
        'failed' => __('turnstile.failed'),
    ];
@endphp
{{-- The state machine runs before the Cloudflare script, so its named callbacks exist whenever the widget
     calls them (strict CSP: no inline handlers, every script carries the nonce). --}}
<script nonce="{{ $cspNonce }}">
/**
 * Turnstile state machine, shared by the sign in pages and the booking pages.
 *
 * The form is the one around .cf-turnstile. Gate mode disables its submit button until the widget
 * resolves. Hold mode (booking) never disables it: the button carries data-turnstile-submit and shows
 * "Checking…" with aria-disabled while there is no token; a submit in that time (a click, or Enter in
 * a field) is caught in the capture phase, before any other submit handler, and sent again with
 * requestSubmit() as soon as the success callback fires. The failure box ([data-turnstile-failed]) and
 * its Try again button ([data-turnstile-retry]) show only on Cloudflare's error or timeout callback, or
 * when no token came within the configured seconds.
 *
 * Security note: this is UX only. The server side check (VerifyTurnstileTokenAction) is the real boundary.
 * Without JavaScript the form still posts and the server still verifies.
 */
(function () {
    'use strict';

    var gate = @js((bool) $gate);
    var timeoutMs = @js($turnstileTimeoutMs);
    var text = @js($turnstileText);

    // checking: waiting for a token. interactive: Cloudflare asks the visitor to click. ready: a token is
    // in the form. failed: an error or a timeout; Try again resets the widget.
    var state = 'checking';
    var held = null;
    var sent = false;
    var timer = null;

    function widget() {
        return document.querySelector('.cf-turnstile');
    }

    function getTurnstileForm() {
        var box = widget();
        return box ? box.closest('form') : null;
    }

    function setStatus(value) {
        var el = document.getElementById('turnstile-status');
        if (el) {
            el.textContent = value || '';
        }
    }

    function paint() {
        var form = getTurnstileForm();

        if (!form) {
            return;
        }

        form.setAttribute('data-turnstile-state', state);

        var buttons = form.querySelectorAll(gate ? 'button[type="submit"]' : '[data-turnstile-submit]');
        Array.prototype.forEach.call(buttons, function (button) {
            if (gate) {
                button.disabled = state !== 'ready';
                return;
            }

            var waiting = state === 'checking' || state === 'interactive';
            button.setAttribute('data-turnstile-state', waiting ? 'checking' : state);
            if (waiting) {
                button.setAttribute('aria-disabled', 'true');
            } else {
                button.removeAttribute('aria-disabled');
            }
        });

        var failed = form.querySelector('[data-turnstile-failed]');
        if (failed) {
            failed.hidden = state !== 'failed';
        }
    }

    function stopTimer() {
        if (timer !== null) {
            window.clearTimeout(timer);
            timer = null;
        }
    }

    function startTimer() {
        stopTimer();

        if (gate || timeoutMs <= 0) {
            return;
        }

        timer = window.setTimeout(function () {
            timer = null;
            if (state === 'checking') {
                fail();
            }
        }, timeoutMs);
    }

    function fail() {
        stopTimer();
        state = 'failed';
        held = null;
        // Gate mode has no failure box: the status line says it.
        setStatus(gate ? text.failed : '');
        paint();
    }

    function retry() {
        var box = widget();

        state = 'checking';
        sent = false;
        setStatus('');
        paint();

        // The Cloudflare script never loaded (offline, or stopped by a content filter): only a reload brings it.
        if (!window.turnstile || !box) {
            window.location.reload();
            return;
        }

        try {
            window.turnstile.reset(box);
        } catch (error) {
            window.location.reload();
            return;
        }

        startTimer();
    }

    function send() {
        var form = getTurnstileForm();
        var button = held;
        held = null;

        if (!form) {
            return;
        }

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(button && button.form === form ? button : undefined);
        } else if (button && typeof button.click === 'function') {
            button.click();
        } else {
            form.submit();
        }
    }

    // Hold mode: a submit before the token is kept, not sent. Capture phase on the document, so it runs
    // before the page's own submit handlers (booking-public.js marks a form as sending on submit).
    if (!gate) {
        document.addEventListener('submit', function (event) {
            var form = event.target;

            if (!form || form !== getTurnstileForm()) {
                return;
            }

            if (state === 'ready') {
                sent = true;
                return;
            }

            // An unticked required box is answered by the page itself first; nothing is held.
            if (form.querySelector('input[type="checkbox"][required]:not(:checked)')) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            held = event.submitter || form.querySelector('[data-turnstile-submit]');

            if (state === 'failed') {
                retry();
            }

            setStatus(state === 'interactive' ? text.interactive : text.held);
        }, true);

        document.addEventListener('click', function (event) {
            if (event.target.closest && event.target.closest('[data-turnstile-retry]')) {
                event.preventDefault();
                retry();
            }
        });

        // Back to a page restored from the browser's cache after it was sent: that token is spent.
        window.addEventListener('pageshow', function (event) {
            if (event.persisted && sent) {
                retry();
            }
        });

        startTimer();
    }

    document.addEventListener('DOMContentLoaded', paint);

    // Named global callbacks referenced by data-* attributes on the widget.
    window.theralink_turnstileBeforeInteractive = function () {
        // The visitor is asked to click: give them the time Cloudflare gives them.
        stopTimer();
        state = 'interactive';
        setStatus(text.interactive);
        paint();
    };

    window.theralink_turnstileAfterInteractive = function () {
        state = 'checking';
        setStatus(text.checking);
        paint();
    };

    window.theralink_turnstileOnSuccess = function () {
        stopTimer();
        state = 'ready';
        setStatus('');
        paint();

        if (held) {
            send();
        }
    };

    window.theralink_turnstileOnExpired = function () {
        // Cloudflare fetches a new token by itself.
        state = 'checking';
        setStatus(text.expired);
        paint();
        startTimer();
    };

    window.theralink_turnstileOnError = function () {
        fail();
        // True marks the error as handled, so Cloudflare does not throw it; its own retry may still bring
        // a token, which clears the failure.
        return !gate;
    };

    window.theralink_turnstileOnTimeout = function () {
        fail();
    };
})();
</script>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="{{ $cspNonce }}"></script>
@endif
