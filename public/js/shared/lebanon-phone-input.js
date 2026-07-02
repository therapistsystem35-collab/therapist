/**
 * TheraLink — Lebanon phone input mask (+961 XX XXX XXX).
 * Display-only formatting; Livewire receives clean E.164 (+96181234567).
 */
(function () {
    'use strict';

    var PREFIX = '+961 ';
    var PREFIX_LEN = PREFIX.length;
    var MAX_DIGITS = 8;

    function digitsOnly(value) {
        return String(value == null ? '' : value).replace(/\D/g, '');
    }

    function stripLebanonCountryCode(digits) {
        if (digits.indexOf('00961') === 0) {
            return digits.slice(5);
        }

        if (digits.indexOf('961') === 0) {
            return digits.slice(3);
        }

        return digits;
    }

    function parseDigits(raw) {
        return stripLebanonCountryCode(digitsOnly(raw)).slice(0, MAX_DIGITS);
    }

    function formatGrouped(digits) {
        if (!digits) {
            return PREFIX;
        }

        var part1 = digits.slice(0, 2);
        var part2 = digits.slice(2, 5);
        var part3 = digits.slice(5, 8);
        var display = PREFIX + part1;

        if (part2) {
            display += ' ' + part2;
        }

        if (part3) {
            display += ' ' + part3;
        }

        return display;
    }

    function toE164(digits) {
        return digits ? '+961' + digits : '';
    }

    function compactE164(value) {
        return String(value == null ? '' : value).replace(/\s/g, '');
    }

    function isLebaneseE164(value) {
        var compact = compactE164(value);

        if (!compact) {
            return true;
        }

        return /^\+961\d{6,10}$/.test(compact);
    }

    function shouldApplyLebanonMask(value) {
        var compact = compactE164(value);

        if (!compact || compact === '+') {
            return true;
        }

        if (/^\+961\d{0,8}$/.test(compact)) {
            return true;
        }

        if (/^00961\d{0,8}$/.test(compact)) {
            return true;
        }

        if (/^\d{0,8}$/.test(compact)) {
            return true;
        }

        return false;
    }

    function resolveWire(input) {
        var root = input.closest('[wire\\:id]');

        if (!root || !window.Livewire || typeof window.Livewire.find !== 'function') {
            return null;
        }

        var id = root.getAttribute('wire:id');

        if (!id) {
            return null;
        }

        return window.Livewire.find(id);
    }

    function wireProperty(input) {
        return (
            input.getAttribute('data-wire-model') ||
            input.getAttribute('wire:model') ||
            input.getAttribute('wire:model.blur') ||
            input.getAttribute('wire:model.live') ||
            input.getAttribute('wire:model.defer') ||
            ''
        );
    }

    function isBlurSync(input) {
        return (
            input.hasAttribute('data-wire-model-blur') ||
            input.hasAttribute('wire:model.blur')
        );
    }

    function countDigitsBefore(value, cursorPos) {
        return digitsOnly(value.slice(0, cursorPos)).length;
    }

    function cursorForDigitIndex(display, digitIndex) {
        if (digitIndex <= 0) {
            return PREFIX_LEN;
        }

        var seen = 0;

        for (var i = PREFIX_LEN; i < display.length; i += 1) {
            if (/\d/.test(display[i])) {
                seen += 1;

                if (seen === digitIndex) {
                    return i + 1;
                }
            }
        }

        return display.length;
    }

    function setLegacyDisplay(input, value) {
        input.dataset.lebanonPhoneLegacy = '1';
        input.dataset.lebanonPhoneE164 = compactE164(value);
        input.value = String(value);
    }

    function applyMaskedValue(input, rawValue, cursorDigitIndex, syncMode) {
        if (input.dataset.lebanonPhoneLegacy === '1') {
            input.dataset.lebanonPhoneE164 = compactE164(rawValue);
            input.value = String(rawValue == null ? '' : rawValue);

            return compactE164(rawValue);
        }

        var trimmed = String(rawValue == null ? '' : rawValue).trim();

        if (trimmed && !shouldApplyLebanonMask(trimmed)) {
            setLegacyDisplay(input, trimmed);

            return compactE164(trimmed);
        }

        delete input.dataset.lebanonPhoneLegacy;

        var digits = parseDigits(trimmed);
        var display = formatGrouped(digits);
        var clean = toE164(digits);

        input.value = display;
        input.dataset.lebanonPhoneE164 = clean;

        if (cursorDigitIndex !== undefined) {
            var pos = cursorForDigitIndex(display, cursorDigitIndex);
            input.setSelectionRange(pos, pos);
        }

        if (syncMode === 'live') {
            syncWire(input, clean);
        }

        return clean;
    }

    function syncWire(input, clean) {
        var prop = wireProperty(input);
        var wire = resolveWire(input);

        if (!wire || !prop) {
            return;
        }

        try {
            wire.set(prop, clean);
        } catch (error) {
            // Ignore Livewire sync failures; server validation remains authoritative.
        }
    }

    function readInitialValue(input) {
        var prop = wireProperty(input);
        var wire = resolveWire(input);

        if (wire && prop) {
            try {
                var wireValue = wire.get(prop);

                if (wireValue !== undefined && wireValue !== null && String(wireValue).trim() !== '') {
                    return String(wireValue);
                }
            } catch (error) {
                // Fall through to DOM value.
            }
        }

        return String(input.value || input.getAttribute('value') || '');
    }

    function enforcePrefixCursor(input) {
        var start = input.selectionStart == null ? 0 : input.selectionStart;

        if (start < PREFIX_LEN) {
            input.setSelectionRange(PREFIX_LEN, PREFIX_LEN);
        }
    }

    function bindInput(input) {
        if (input.dataset.lebanonPhoneBound === '1') {
            return;
        }

        input.dataset.lebanonPhoneBound = '1';
        delete input.dataset.lebanonPhoneLegacy;

        var blurSync = isBlurSync(input);
        applyMaskedValue(input, readInitialValue(input), undefined, blurSync ? 'none' : 'live');

        input.addEventListener('focus', function () {
            if (input.dataset.lebanonPhoneLegacy === '1') {
                return;
            }

            if (!String(input.value || '').trim()) {
                applyMaskedValue(input, '', undefined, blurSync ? 'none' : 'live');
            }

            enforcePrefixCursor(input);
        });

        input.addEventListener('click', enforcePrefixCursor);
        input.addEventListener('keyup', enforcePrefixCursor);

        input.addEventListener('keydown', function (event) {
            if (input.dataset.lebanonPhoneLegacy === '1') {
                return;
            }

            var start = input.selectionStart == null ? 0 : input.selectionStart;
            var end = input.selectionEnd == null ? start : input.selectionEnd;

            if (
                (event.key === 'ArrowLeft' || event.key === 'Home') &&
                start <= PREFIX_LEN
            ) {
                event.preventDefault();
                input.setSelectionRange(PREFIX_LEN, PREFIX_LEN);

                return;
            }

            if (event.key === 'Backspace') {
                if (start <= PREFIX_LEN && end <= PREFIX_LEN) {
                    event.preventDefault();

                    return;
                }

                if (start < PREFIX_LEN) {
                    event.preventDefault();
                    input.setSelectionRange(PREFIX_LEN, end);
                }
            }

            if (event.key === 'Delete' && start < PREFIX_LEN) {
                event.preventDefault();
                input.setSelectionRange(PREFIX_LEN, Math.max(end, PREFIX_LEN));
            }

            if (/^\d$/.test(event.key)) {
                var digits = parseDigits(input.value);

                if (digits.length >= MAX_DIGITS && start === end) {
                    event.preventDefault();
                }
            }
        });

        input.addEventListener('paste', function (event) {
            if (input.dataset.lebanonPhoneLegacy === '1') {
                return;
            }

            event.preventDefault();

            var pasted = '';

            if (event.clipboardData) {
                pasted = event.clipboardData.getData('text');
            }

            var digits = parseDigits(pasted);
            applyMaskedValue(
                input,
                pasted,
                digits.length,
                blurSync ? 'none' : 'live',
            );
        });

        input.addEventListener('input', function () {
            if (input.dataset.lebanonPhoneLegacy === '1') {
                return;
            }

            var cursorDigits = countDigitsBefore(
                input.value,
                input.selectionStart == null ? 0 : input.selectionStart,
            );

            applyMaskedValue(
                input,
                input.value,
                cursorDigits,
                blurSync ? 'none' : 'live',
            );
        });

        input.addEventListener('blur', function () {
            if (input.dataset.lebanonPhoneLegacy === '1') {
                syncWire(input, input.dataset.lebanonPhoneE164 || compactE164(input.value));

                return;
            }

            var digits = parseDigits(input.value);

            if (!digits) {
                input.value = '';
                input.dataset.lebanonPhoneE164 = '';
                syncWire(input, '');

                return;
            }

            var clean = toE164(digits);
            applyMaskedValue(input, clean, undefined, 'none');
            syncWire(input, clean);
        });
    }

    function init(root) {
        var scope = root && root.querySelectorAll ? root : document;

        scope.querySelectorAll('[data-lebanon-phone]').forEach(function (input) {
            if (input.tagName === 'INPUT') {
                bindInput(input);
            }
        });
    }

    function refreshFromWire() {
        document.querySelectorAll('[data-lebanon-phone][data-lebanon-phone-bound="1"]').forEach(function (input) {
            applyMaskedValue(input, readInitialValue(input), undefined, 'none');
        });
    }

    window.TheraLinkLebanonPhoneInput = {
        init: init,
        bind: bindInput,
        refreshFromWire: refreshFromWire,
        getE164: function (input) {
            if (!input) {
                return '';
            }

            if (input.dataset.lebanonPhoneE164 !== undefined) {
                return input.dataset.lebanonPhoneE164;
            }

            return compactE164(input.value);
        },
        parseDigits: parseDigits,
        toE164: toE164,
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            init(document);
        });
    } else {
        init(document);
    }

    document.addEventListener('livewire:init', function () {
        init(document);

        if (!window.Livewire || typeof window.Livewire.hook !== 'function') {
            return;
        }

        Livewire.hook('morph.updated', function (_ref) {
            init(_ref.el);
        });

        Livewire.hook('commit', function (_ref) {
            _ref.succeed(function () {
                refreshFromWire();
            });
        });
    });

    document.addEventListener('livewire:navigated', function () {
        init(document);
    });
})();
