(function () {
    'use strict';

    /** 1x1 transparent PNG — used so a failed flag never shows a broken-image glyph. */
    var FLAG_FALLBACK_SRC = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO5X2ZkAAAAASUVORK5CYII=';

    function stripLebanonTrunkZero(digits) {
        digits = String(digits || '');

        return digits.charAt(0) === '0' ? digits.slice(1) : digits;
    }

    /**
     * 7-digit Lebanon NSN is typed nationally with a leading 0
     * (1844622 → 01844622, 3720545 → 03720545). Already-8-digit locals stay put.
     */
    function padLebanonLocalDisplay(digits) {
        digits = String(digits || '').replace(/\D/g, '');

        if (digits.length === 7 && digits.charAt(0) !== '0') {
            return '0' + digits;
        }

        return digits;
    }

    function lebanonLocalIsComplete(digits) {
        var nsn = stripLebanonTrunkZero(String(digits || '').replace(/\D/g, ''));

        return nsn.length >= 7 && nsn.length <= 8;
    }

    function normalizeOptions(options) {
        return Array.isArray(options) ? options : [];
    }

    function resolveWire(el) {
        var root = el.closest('[wire\\:id]');

        if (!root || !window.Livewire || typeof window.Livewire.find !== 'function') {
            return null;
        }

        return window.Livewire.find(root.getAttribute('wire:id'));
    }

    function syncWire(el, model, value) {
        var wire = resolveWire(el);

        if (!wire || !model) {
            return;
        }

        try {
            wire.set(model, value);
        } catch (error) {
            // Server validation remains authoritative.
        }
    }

    function onFlagError(event) {
        var el = event && event.target;

        if (!el || el.tagName !== 'IMG' || el.dataset.flagFallbackApplied === '1') {
            return;
        }

        el.dataset.flagFallbackApplied = '1';
        el.classList.add('flag-select__flag--fallback');
        el.alt = '';
        el.src = FLAG_FALLBACK_SRC;
    }

    function flagSearchableSelect(config) {
        return {
            open: false,
            query: '',
            options: normalizeOptions(config.options),
            selectedIso: String(config.selectedIso || ''),
            renderDial: Boolean(config.renderDial),
            placeholder: String(config.placeholder || ((window.TL_I18N && window.TL_I18N.countrySelectPlaceholder) || 'Select')),
            onFlagError: onFlagError,

            get selected() {
                var iso = this.selectedIso;

                if (!iso) {
                    return null;
                }

                return this.options.find(function (option) {
                    return option.iso === iso;
                }) || null;
            },

            get filteredOptions() {
                var query = this.query.trim().toLowerCase();

                if (!query) {
                    return this.options;
                }

                return this.options.filter(function (option) {
                    return String(option.name || '').toLowerCase().includes(query)
                        || String(option.label || '').toLowerCase().includes(query)
                        || String(option.dial || '').includes(query.replace(/^\+/, ''));
                });
            },

            showPinnedDivider(option) {
                return !this.query.trim() && Boolean(option && option.pinned);
            },

            choose(option) {
                this.selectedIso = option.iso;
                this.open = false;
                this.query = '';
                this.$dispatch('flag-searchable-selected', { option: option });
            },
        };
    }

    /**
     * Read a complete E.164 phone from <x-phone-country-input>.
     *
     * Prefer Alpine component state (dial + local) over the hidden input value:
     * Livewire morph can recreate the hidden input empty while Alpine `local`
     * still holds the digits the user typed.
     *
     * @param {HTMLElement|string|null} inputOrId Hidden input, its id, or null
     * @returns {string} E.164 string or '' when incomplete
     */
    function readPhoneE164(inputOrId) {
        var input = typeof inputOrId === 'string'
            ? document.getElementById(inputOrId)
            : inputOrId;

        if (!input) {
            return '';
        }

        var root = input.closest('.phone-country-input');
        var raw = '';

        if (root && window.Alpine && typeof window.Alpine.$data === 'function') {
            try {
                var data = window.Alpine.$data(root);

                if (data && typeof data.sync === 'function') {
                    data.sync(true);
                }

                if (data && typeof data.e164 === 'string' && data.e164) {
                    raw = data.e164;
                }
            } catch (error) {
                // Fall through to DOM / dataset.
            }
        }

        if (!raw) {
            raw = String(
                (input.dataset && input.dataset.lebanonPhoneE164)
                    || input.value
                    || '',
            );
        }

        var clean = String(raw).replace(/[\s\-()]/g, '');
        var digits = clean.replace(/\D/g, '');

        if (digits.length < 7) {
            return '';
        }

        return clean.charAt(0) === '+' ? clean : '+' + digits;
    }

    function phoneInput(config) {
        return {
            options: normalizeOptions(config.options),
            selectedIso: config.selectedIso || 'LB',
            local: config.local || '',
            wireModel: config.wireModel || '',
            blurSync: Boolean(config.blurSync),
            localError: '',

            get selected() {
                var iso = this.selectedIso;

                return this.options.find(function (option) {
                    return option.iso === iso;
                }) || this.options[0] || null;
            },

            get e164() {
                var selected = this.selected;
                var digits = String(this.local || '').replace(/\D/g, '');

                if (this.selectedIso === 'LB') {
                    digits = stripLebanonTrunkZero(digits);
                }

                return selected && digits ? '+' + selected.dial + digits : '';
            },

            get localMaxLength() {
                if (this.selectedIso === 'LB') {
                    return 8;
                }

                var dial = String((this.selected && this.selected.dial) || '');

                return Math.max(1, 15 - dial.length);
            },

            init() {
                this.local = this.clampLocalDigits(String(this.local || '').replace(/\D/g, ''));

                if (this.selectedIso === 'LB') {
                    this.local = this.clampLocalDigits(padLebanonLocalDisplay(this.local));
                }

                this.sync();

                var self = this;

                // After Livewire morphs sibling fields, the hidden input can be
                // recreated without a value — re-apply dial+local → E.164.
                this._onMorphUpdated = function () {
                    if (!self.$el || !self.$el.isConnected) {
                        return;
                    }

                    self.sync(false);
                };

                document.addEventListener('livewire:morph.updated', this._onMorphUpdated);
            },

            destroy() {
                if (this._onMorphUpdated) {
                    document.removeEventListener('livewire:morph.updated', this._onMorphUpdated);
                }
            },

            selectCountry(option) {
                this.selectedIso = option.iso;
                this.local = this.clampLocalDigits(String(this.local || '').replace(/\D/g, ''));
                this.localError = '';
                this.sync(true);
            },

            onLocalInput() {
                var digits = String(this.local || '').replace(/\D/g, '');

                this.local = this.clampLocalDigits(digits);
                this.localError = '';
                this.sync(false);
            },

            onLocalBlur() {
                if (this.selectedIso === 'LB') {
                    this.local = this.clampLocalDigits(padLebanonLocalDisplay(this.local));
                }

                this.validateLocal();
                this.sync(true);
            },

            clampLocalDigits(digits) {
                var max = this.localMaxLength;

                return digits.length > max ? digits.slice(0, max) : digits;
            },

            validateLocal() {
                var digits = String(this.local || '').replace(/\D/g, '');

                if (this.selectedIso === 'LB' && digits.length > 0 && !lebanonLocalIsComplete(digits)) {
                    this.localError = (window.TL_I18N && window.TL_I18N.lebaneseDigitsError) || 'Lebanese numbers need 7 or 8 digits.';

                    return false;
                }

                this.localError = '';

                return true;
            },

            sync(force) {
                var hidden = this.$refs.hidden;
                var value = this.e164;

                if (hidden) {
                    hidden.value = value;
                    hidden.dataset.lebanonPhoneE164 = value;
                    hidden.dispatchEvent(new Event('input', { bubbles: true }));
                }

                if (force || !this.blurSync) {
                    syncWire(this.$el, this.wireModel, value);
                }
            },
        };
    }

    function optionByIso(options, iso) {
        return normalizeOptions(options).find(function (option) {
            return option.iso === iso;
        }) || normalizeOptions(options)[0] || null;
    }

    function localMaxLengthFor(option, iso, local) {
        if (iso === 'LB') {
            return 8;
        }

        var dial = String((option && option.dial) || '');

        return Math.max(1, 15 - dial.length);
    }

    function e164For(option, local, iso) {
        var digits = String(local || '').replace(/\D/g, '');

        if (iso === 'LB' || (option && option.iso === 'LB')) {
            digits = stripLebanonTrunkZero(digits);
        }

        return option && digits ? '+' + option.dial + digits : '';
    }

    function initStaticPhoneInput(root, config) {
        if (!root || root.dataset.phoneCountryStaticInitialized === '1') {
            return;
        }

        root.dataset.phoneCountryStaticInitialized = '1';

        var trigger = root.querySelector('[data-static-flag-trigger]');
        var panel = root.querySelector('[data-static-flag-panel]');
        var search = root.querySelector('[data-static-flag-search]');
        var localInput = root.querySelector('[data-static-local]');
        var hidden = root.querySelector('[data-static-hidden]');
        var error = root.querySelector('[data-static-local-error]');
        var optionButtons = Array.from(root.querySelectorAll('[data-static-flag-option]'));
        var options = normalizeOptions(config.options);

        if (options.length === 0) {
            options = optionButtons.map(function (button) {
                return {
                    iso: button.dataset.iso || '',
                    name: button.dataset.name || '',
                    dial: button.dataset.dial || '',
                    label: button.dataset.label || '',
                    flag: button.dataset.flag || '',
                };
            }).filter(function (option) {
                return option.iso !== '';
            });
        }

        var selectedIso = config.selectedIso || 'LB';
        var selected = optionByIso(options, selectedIso);
        var local = String(config.local || '').replace(/\D/g, '');

        if (selectedIso === 'LB') {
            local = padLebanonLocalDisplay(local);
        }

        function resetFlagSearch() {
            if (search) {
                search.value = '';
            }

            optionButtons.forEach(function (button) {
                button.hidden = false;
            });
        }

        function filterFlagOptions(query) {
            var normalizedQuery = String(query || '').trim().toLowerCase().replace(/^\+/, '');

            optionButtons.forEach(function (button) {
                if (normalizedQuery === '') {
                    button.hidden = false;

                    return;
                }

                var haystack = [
                    button.dataset.iso || '',
                    button.dataset.name || '',
                    button.dataset.label || '',
                    button.dataset.dial || '',
                ].join(' ').toLowerCase();

                button.hidden = !haystack.includes(normalizedQuery);
            });
        }

        function setOpen(open) {
            if (!panel || !trigger) {
                return;
            }

            panel.hidden = !open;
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (open) {
                resetFlagSearch();

                if (search) {
                    search.focus();
                }
            } else {
                resetFlagSearch();
            }
        }

        function syncFlagUi() {
            var flag = root.querySelector('[data-static-flag-trigger] [data-static-flag]');
            var dial = root.querySelector('[data-static-dial]');

            if (flag && selected) {
                flag.src = selected.flag;
                flag.alt = selected.name;
                flag.dataset.flagFallbackApplied = '';
            }

            if (dial && selected) {
                dial.textContent = '+' + selected.dial;
            }

            optionButtons.forEach(function (button) {
                button.setAttribute('aria-selected', button.dataset.iso === selectedIso ? 'true' : 'false');
            });
        }

        function clampLocal() {
            var max = localMaxLengthFor(selected, selectedIso, local);

            if (local.length > max) {
                local = local.slice(0, max);
            }

            if (localInput) {
                localInput.maxLength = max;
                localInput.value = local;
            }
        }

        function syncHidden() {
            var value = e164For(selected, local, selectedIso);

            if (!hidden) {
                return;
            }

            hidden.value = value;
            hidden.dataset.lebanonPhoneE164 = value;
            hidden.dispatchEvent(new Event('input', { bubbles: true }));
        }

        function validateLocal() {
            var invalid = selectedIso === 'LB' && local.length > 0 && !lebanonLocalIsComplete(local);

            if (error) {
                error.textContent = invalid
                    ? ((window.TL_I18N && window.TL_I18N.lebaneseDigitsError) || 'Lebanese numbers need 7 or 8 digits.')
                    : '';
                error.hidden = !invalid;
            }

            if (localInput) {
                if (invalid) {
                    localInput.setAttribute('aria-invalid', 'true');
                } else if (!hidden || hidden.getAttribute('aria-invalid') !== 'true') {
                    localInput.removeAttribute('aria-invalid');
                }
            }

            return !invalid;
        }

        function syncAll(validate) {
            clampLocal();

            if (validate) {
                validateLocal();
            }

            syncHidden();
        }

        if (trigger) {
            trigger.addEventListener('click', function () {
                setOpen(panel ? panel.hidden : false);
            });
        }

        if (search) {
            search.addEventListener('input', function () {
                filterFlagOptions(search.value);
            });

            search.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            });

            search.addEventListener('click', function (event) {
                event.stopPropagation();
            });

            search.addEventListener('mousedown', function (event) {
                event.stopPropagation();
            });
        }

        optionButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                selectedIso = button.dataset.iso || selectedIso;
                selected = optionByIso(options, selectedIso);
                setOpen(false);
                syncFlagUi();
                syncAll(false);
            });
        });

        if (localInput) {
            localInput.addEventListener('input', function () {
                var digits = String(localInput.value || '').replace(/\D/g, '');

                local = digits;
                syncAll(false);
            });

            localInput.addEventListener('blur', function () {
                if (selectedIso === 'LB') {
                    local = padLebanonLocalDisplay(String(localInput.value || '').replace(/\D/g, ''));
                }

                syncAll(true);
            });
        }

        document.addEventListener('click', function (event) {
            if (!root.contains(event.target)) {
                setOpen(false);
            }
        });

        root.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        });

        root.querySelectorAll('[data-static-flag]').forEach(function (flag) {
            flag.addEventListener('error', onFlagError);
        });

        syncFlagUi();
        syncAll(false);
    }

    function phoneInputStatic(config) {
        return {
            init() {
                var resolved = config || {};

                initStaticPhoneInput(this.$el, {
                    options: resolved.options || [],
                    selectedIso: resolved.selectedIso || this.$el.getAttribute('data-selected-iso') || 'LB',
                    local: resolved.local || this.$el.getAttribute('data-local') || '',
                });
            },
        };
    }

    function bootStaticPhoneInputs() {
        document.querySelectorAll('[data-phone-country-static]').forEach(function (root) {
            initStaticPhoneInput(root, {
                selectedIso: root.getAttribute('data-selected-iso') || 'LB',
                local: root.getAttribute('data-local') || '',
            });
        });
    }

    function nationalitySelect(config) {
        return {
            wireModel: config.wireModel || '',

            selectNationality(option) {
                syncWire(this.$el, this.wireModel, option && option.name ? option.name : '');
            },
        };
    }

    function register() {
        if (!window.Alpine) {
            return;
        }

        window.Alpine.data('flagSearchableSelect', flagSearchableSelect);
        window.Alpine.data('phoneCountryInput', phoneInput);
        window.Alpine.data('phoneCountryInputStatic', phoneInputStatic);
        window.Alpine.data('nationalitySelect', nationalitySelect);
        window.__theralinkFlagFallbackSrc = FLAG_FALLBACK_SRC;
        window.__theralinkOnFlagError = onFlagError;
        window.theralinkReadPhoneE164 = readPhoneE164;
    }

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootStaticPhoneInputs);
    } else {
        bootStaticPhoneInputs();
    }
}());
