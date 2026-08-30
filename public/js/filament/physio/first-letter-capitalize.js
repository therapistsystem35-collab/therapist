/**
 * TheraLink — Therapist (physio) panel: on-blur first-letter auto-capitalization.
 *
 * One delegated `focusout` listener on `document`. When focus leaves a text
 * field anywhere in the physio panel, if the field value's first character is a
 * lowercase letter it is replaced with its uppercase form. Same trigger timing
 * as the existing name fields (`name-capitalize.js` / `x-name-capitalize`), which
 * also transform on blur — so the panel has one consistent capitalization
 * moment. This one is first-letter-only (not full title-case).
 *
 * `focusout` is used rather than `blur` because `blur` does not bubble and so
 * cannot be delegated from `document`; `focusout` is its bubbling equivalent and
 * fires at the same moment (focus leaving the field).
 *
 * Display/input behaviour only: it never touches already-stored data, only what
 * is typed going forward. There is no backend normalization tied to this.
 *
 * SPA-safe, physio-only:
 *   - Emitted once, from a physio-only SCRIPTS_AFTER render hook, as
 *     <script data-navigate-once> and self-guarded with a window sentinel, so it
 *     is never double-bound.
 *   - The listener sits on `document`, which survives Filament SPA
 *     (wire:navigate) navigation, so it keeps working after moving between
 *     physio pages without a full reload.
 *   - It is never present in the admin or patient panels (their panel providers
 *     do not register this hook), and it additionally asserts the
 *     `fi-panel-physio` body class at call time as a belt-and-suspenders guard.
 *
 * Deliberately excluded (see phase-1 recon; unchanged by the on-blur rework):
 *   - Email fields — the auth lookup does an exact `where('email', ?)` match
 *     (UserCredentialGuard::findAuthenticatableByEmail, trim only, no LOWER()),
 *     so capitalizing the first letter of a therapist's email as they edit it in
 *     Settings would change the stored casing and can break later login /
 *     uniqueness matching on a case-sensitive collation.
 *   - Password fields — capitalizing the first character changes the actual
 *     secret being typed, which is unlike every other field on the list.
 *   - select / checkbox / radio / file / date-family / number / tel / url /
 *     range / color inputs — capitalizing a digit, date or picker value is a
 *     no-op at best and breaks the control at worst.
 */
(function () {
    'use strict';

    if (window.__theralinkFirstLetterCapitalizeReady) {
        return;
    }

    window.__theralinkFirstLetterCapitalizeReady = true;

    // <input type="..."> values we never rewrite.
    var SKIP_TYPES = {
        email: true,
        password: true,
        number: true,
        tel: true,
        url: true,
        date: true,
        'datetime-local': true,
        month: true,
        week: true,
        time: true,
        checkbox: true,
        radio: true,
        file: true,
        range: true,
        color: true,
        hidden: true,
        submit: true,
        button: true,
        reset: true,
        image: true,
    };

    // Catch password fields that toggle to type="text" via a show/hide control
    // (x-bind:type), and any email field that slips past the type check.
    function isSensitiveField(el) {
        var type = (el.getAttribute('type') || '').toLowerCase();

        if (type === 'email' || type === 'password') {
            return true;
        }

        var autocomplete = (el.getAttribute('autocomplete') || '').toLowerCase();

        if (autocomplete.indexOf('password') !== -1 || autocomplete === 'email') {
            return true;
        }

        var identifiers = (
            (el.getAttribute('name') || '') + ' ' +
            (el.id || '') + ' ' +
            (typeof el.className === 'string' ? el.className : '')
        ).toLowerCase();

        if (identifiers.indexOf('password') !== -1 || identifiers.indexOf('email') !== -1) {
            return true;
        }

        var boundType = el.getAttribute('x-bind:type') || el.getAttribute(':type') || '';

        if (boundType.indexOf('password') !== -1) {
            return true;
        }

        return false;
    }

    // True only when the first char is a cased letter in its lowercase form.
    function firstLetterIsLowercase(value) {
        if (!value) {
            return false;
        }

        var first = value.charAt(0);

        return first !== first.toUpperCase() && first === first.toLowerCase();
    }

    function handleFocusOut(event) {
        // Physio panel only. Filament stamps `fi-panel-physio` on <body> for
        // every physio page, teleported modal nodes included.
        if (!document.body || !document.body.classList.contains('fi-panel-physio')) {
            return;
        }

        var el = event.target;

        if (!el || (el.tagName !== 'INPUT' && el.tagName !== 'TEXTAREA')) {
            return;
        }

        if (el.readOnly || el.disabled) {
            return;
        }

        if (el.tagName === 'INPUT') {
            var type = (el.getAttribute('type') || 'text').toLowerCase();

            if (SKIP_TYPES[type]) {
                return;
            }
        }

        if (isSensitiveField(el)) {
            return;
        }

        var value = el.value;

        if (!firstLetterIsLowercase(value)) {
            return;
        }

        // Field has already lost focus, so there is no caret to preserve.
        el.value = value.charAt(0).toUpperCase() + value.slice(1);

        // Re-notify Livewire / Alpine with the corrected value — matches the
        // input + change pair that name-capitalize.js dispatches on blur, so
        // wire:model (default / .blur / .live) all pick it up.
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    document.addEventListener('focusout', handleFocusOut);
}());
