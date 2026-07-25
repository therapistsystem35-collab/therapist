(function () {
    'use strict';

    /** 1x1 transparent PNG — used so a failed flag never shows a broken-image glyph. */
    var FLAG_FALLBACK_SRC = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO5X2ZkAAAAASUVORK5CYII=';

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
            placeholder: String(config.placeholder || 'Select'),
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
                this.sync();
            },

            selectCountry(option) {
                this.selectedIso = option.iso;
                this.local = this.clampLocalDigits(String(this.local || '').replace(/\D/g, ''));
                this.localError = '';
                this.sync();
            },

            onLocalInput() {
                var digits = String(this.local || '').replace(/\D/g, '');
                this.local = this.clampLocalDigits(digits);
                this.localError = '';
                this.sync(false);
            },

            onLocalBlur() {
                this.validateLocal();
                this.sync(true);
            },

            clampLocalDigits(digits) {
                var max = this.localMaxLength;

                return digits.length > max ? digits.slice(0, max) : digits;
            },

            validateLocal() {
                var digits = String(this.local || '').replace(/\D/g, '');

                if (this.selectedIso === 'LB' && digits.length > 0 && digits.length < 8) {
                    this.localError = 'Lebanese numbers need exactly 8 digits.';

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
                }

                if (force || !this.blurSync) {
                    syncWire(this.$el, this.wireModel, value);
                }
            },
        };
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
        window.Alpine.data('nationalitySelect', nationalitySelect);
        window.__theralinkFlagFallbackSrc = FLAG_FALLBACK_SRC;
        window.__theralinkOnFlagError = onFlagError;
    }

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register);
    }
}());
