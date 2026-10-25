(() => {
    window.theralinkFindLivewireByName = (needle) => {
        const all = window.Livewire?.all?.() ?? [];

        for (const component of all) {
            if (String(component?.name ?? '').includes(needle)) {
                return component.$wire;
            }
        }

        return null;
    };

    window.theralinkAppointmentBookingWire = () =>
        window.theralinkFindLivewireByName('appointment-booking-modal');

    // Re-run if a prior load set the ready flag but failed before exporting.
    if (
        window.__theralinkModalDraftReady
        && typeof window.theralinkModalDraftMixin === 'function'
    ) {
        return;
    }

    window.__theralinkModalDraftReady = true;

    const draftStore = () => Alpine.store('formDrafts');

    const resolveKey = (config, wire, component) => {
        if (typeof config.key === 'function') {
            return config.key(wire, component);
        }

        if (typeof config.key === 'string') {
            return config.key;
        }

        return '';
    };

    const wireGet = (wire, field) => {
        if (wire == null) {
            return null;
        }

        if (typeof wire.get === 'function') {
            return wire.get(field);
        }

        if (!field.includes('.')) {
            return wire[field] ?? null;
        }

        const parts = field.split('.');
        let current = wire;

        for (const part of parts) {
            if (current == null) {
                return null;
            }

            current = current[part];
        }

        return current ?? null;
    };

    const wireSet = (wire, field, value) => {
        if (wire == null) {
            return;
        }

        if (typeof wire.set === 'function') {
            wire.set(field, value, false);

            return;
        }

        if (!field.includes('.')) {
            wire[field] = value;

            return;
        }

        const parts = field.split('.');
        let current = wire;

        for (let index = 0; index < parts.length - 1; index += 1) {
            const part = parts[index];
            if (current[part] == null || typeof current[part] !== 'object') {
                current[part] = {};
            }
            current = current[part];
        }

        current[parts[parts.length - 1]] = value;
    };

    const isSubmitting = (config, component) => {
        if (typeof config.isSubmitting === 'function') {
            return config.isSubmitting(component);
        }

        if (typeof config.isSubmitting === 'string' && config.isSubmitting !== '') {
            return Boolean(component[config.isSubmitting]);
        }

        return false;
    };

    window.theralinkModalDraftMixin = (config) => {
        let saveTimer = null;
        const prefix = config.prefix;
        const debounceMs = config.debounceMs ?? 400;
        const restoredProp = `${prefix}DraftRestored`;
        const noteProp = `${prefix}DraftNote`;

        const snapshot = (wire, component) => {
            const data = {};

            for (const field of config.fields ?? []) {
                data[field] = wireGet(wire, field);
            }

            if (typeof config.snapshotExtra === 'function') {
                Object.assign(data, config.snapshotExtra(wire, component));
            }

            return data;
        };

        const applyDraft = (wire, draft, component) => {
            for (const field of config.fields ?? []) {
                if (!Object.prototype.hasOwnProperty.call(draft, field)) {
                    continue;
                }

                wireSet(wire, field, draft[field]);
            }

            if (typeof config.applyExtra === 'function') {
                config.applyExtra(wire, draft, component);
            }
        };

        const callWireReset = (wire) => {
            if (wire == null || typeof config.wireResetMethod !== 'string') {
                return;
            }

            if (typeof wire[config.wireResetMethod] === 'function') {
                wire[config.wireResetMethod]();

                return;
            }

            if (typeof wire.call === 'function') {
                wire.call(config.wireResetMethod);
            }
        };

        return {
            [restoredProp]: false,
            [noteProp]: '',

            [`${prefix}DraftResolveKey`](wire) {
                return resolveKey(config, wire, this);
            },

            [`${prefix}DraftHasStored`](wire) {
                const key = resolveKey(config, wire, this);

                return key !== '' && draftStore()?.get(key) != null;
            },

            [`${prefix}DraftQueueSave`](wire) {
                window.clearTimeout(saveTimer);
                saveTimer = window.setTimeout(() => this[`${prefix}DraftPersist`](wire), debounceMs);
            },

            [`${prefix}DraftPersist`](wire) {
                const key = resolveKey(config, wire, this);

                if (key === '') {
                    return;
                }

                draftStore()?.save(key, snapshot(wire, this));
            },

            [`${prefix}DraftFlush`](wire) {
                window.clearTimeout(saveTimer);
                saveTimer = null;

                const key = resolveKey(config, wire, this);

                if (key === '') {
                    return;
                }

                draftStore()?.save(key, snapshot(wire, this));
            },

            [`${prefix}DraftClear`](wire) {
                window.clearTimeout(saveTimer);
                saveTimer = null;

                const key = resolveKey(config, wire, this);

                if (key !== '') {
                    draftStore()?.clear(key);
                }

                this[restoredProp] = false;
                this[noteProp] = '';
            },

            [`${prefix}DraftRestore`](wire) {
                const key = resolveKey(config, wire, this);
                const draft = key !== '' ? draftStore()?.get(key) : null;

                if (!draft) {
                    return false;
                }

                applyDraft(wire, draft, this);
                this[restoredProp] = true;
                this[noteProp] = config.restoreNote ?? '';

                if (typeof config.onAfterRestore === 'function') {
                    config.onAfterRestore(draft, this, wire);
                }

                return true;
            },

            [`${prefix}DraftAccidentalClose`](wire) {
                if (isSubmitting(config, this)) {
                    return;
                }

                this[`${prefix}DraftFlush`](wire);

                if (typeof config.alpineShow === 'string') {
                    this[config.alpineShow] = false;
                }

                if (typeof config.onAccidentalClose === 'function') {
                    config.onAccidentalClose(wire, this);
                }
            },

            [`${prefix}DraftCancel`](wire) {
                if (isSubmitting(config, this)) {
                    return;
                }

                this[`${prefix}DraftClear`](wire);
                callWireReset(wire);

                if (typeof config.alpineShow === 'string') {
                    this[config.alpineShow] = false;
                }

                if (typeof config.onCancel === 'function') {
                    config.onCancel(wire, this);
                }
            },

            [`${prefix}DraftHandleSaved`](wire) {
                this[`${prefix}DraftClear`](wire);
            },

            async [`${prefix}DraftPrepareOpen`](wire, prepareWithoutDraft) {
                const hasDraft = this[`${prefix}DraftHasStored`](wire);

                if (hasDraft) {
                    if (typeof prepareWithoutDraft === 'function') {
                        await prepareWithoutDraft(true);
                    }

                    await this.$nextTick();
                    this[`${prefix}DraftRestore`](wire);

                    return;
                }

                if (typeof prepareWithoutDraft === 'function') {
                    await prepareWithoutDraft(false);
                }

                this[restoredProp] = false;
                this[noteProp] = '';
            },
        };
    };

    window.theralinkSyncCatalogTypeaheads = (root, wire, paths) => {
        if (!root) {
            return;
        }

        for (const path of paths ?? []) {
            const value = wireGet(wire, path) ?? '';
            const wraps = root.querySelectorAll(`[data-catalog-wire-path="${path}"]`);

            wraps.forEach((wrap) => {
                const input = wrap.querySelector('[x-ref="catalogInput"]');

                if (input) {
                    input.value = value;
                }

                const stack = wrap._x_dataStack;

                if (Array.isArray(stack) && stack[0]) {
                    stack[0].q = value;
                }
            });
        }
    };

    window.theralinkModalDraftSessionDefaults = {
        sessionForm_date: null,
        sessionForm_duration: 45,
        sessionForm_progression: null,
        sessionForm_pain_before: 0,
        sessionForm_pain_after: 0,
        sessionForm_notes: null,
        sessionForm_feedback: null,
    };

    /**
     * Push current DOM values into Livewire before saving a wire:ignore form.
     * wire:model.blur fields do not sync until blur; this avoids stale saves.
     *
     * @param {object} wire Livewire component proxy
     * @param {HTMLFormElement} formEl
     * @param {Record<string, string>} mapping CSS selector -> Livewire property
     */
    window.theralinkSyncFormFieldsToWire = (wire, formEl, mapping) => {
        if (wire == null || formEl == null || mapping == null) {
            return;
        }

        for (const [selector, field] of Object.entries(mapping)) {
            const el = formEl.querySelector(selector);

            if (!el) {
                continue;
            }

            let value = el.value;

            if (el.type === 'checkbox') {
                value = el.checked;
            }

            wireSet(wire, field, value);
        }
    };

    /**
     * Read a JSON selector→property map from a form data attribute, then sync.
     *
     * @param {object} wire Livewire component proxy
     * @param {HTMLFormElement|null|undefined} formEl
     * @param {string} [attrName='data-wire-sync-map']
     */
    window.theralinkSyncMappedFormToWire = (wire, formEl, attrName = 'data-wire-sync-map') => {
        if (wire == null || formEl == null) {
            return;
        }

        const raw = formEl.getAttribute(attrName);

        if (!raw) {
            return;
        }

        try {
            window.theralinkSyncFormFieldsToWire(wire, formEl, JSON.parse(raw));
        } catch (error) {
            // Invalid map — leave Livewire state unchanged.
        }
    };

    /**
     * Push Livewire values into a wire:ignore form after openEdit / openSlideover.
     *
     * @param {object} wire Livewire component proxy
     * @param {HTMLFormElement} formEl
     * @param {Record<string, string>} mapping CSS selector -> Livewire property
     */
    window.theralinkSyncWireToFormFields = (wire, formEl, mapping = null) => {
        if (wire == null || formEl == null) {
            return;
        }

        const defaultMapping = {
            '#appt-date': 'newDate',
            '#appt-time-hour': 'newTimeHour',
            '#appt-time-minute': 'newTimeMinute',
            '#appt-dur': 'newDuration',
            '#appt-notes': 'newNotes',
            '#appt-patient': 'newPatient',
            '#appt-location-id': 'newTherapistLocationId',
        };

        const fieldMap = mapping ?? defaultMapping;

        for (const [selector, field] of Object.entries(fieldMap)) {
            const el = formEl.querySelector(selector);

            if (!el) {
                continue;
            }

            el.value = wireGet(wire, field) ?? '';
        }
    };

    window.theralinkModalDraftApplySessionDefaults = (wire) => {
        const defaults = window.theralinkModalDraftSessionDefaults;
        const today = new Date().toISOString().slice(0, 10);

        wireSet(wire, 'sessionForm_date', today);
        wireSet(wire, 'sessionForm_duration', defaults.sessionForm_duration);
        wireSet(wire, 'sessionForm_progression', defaults.sessionForm_progression);
        wireSet(wire, 'sessionForm_pain_before', defaults.sessionForm_pain_before);
        wireSet(wire, 'sessionForm_pain_after', defaults.sessionForm_pain_after);
        wireSet(wire, 'sessionForm_notes', defaults.sessionForm_notes);
        wireSet(wire, 'sessionForm_feedback', defaults.sessionForm_feedback);
    };

    /**
     * Pain sliders stay Alpine-local until Save (P1-01). Read DOM values for
     * client drafts / one-shot push before createSession / saveSession.
     *
     * @param {{ beforeId: string, afterId: string, beforeProp: string, afterProp: string }} ids
     * @returns {Record<string, number>}
     */
    window.theralinkReadSessionPainSliders = (ids) => {
        const read = (elementId) => {
            const el = document.getElementById(elementId);
            const n = Number(el?.value ?? 0);

            return Number.isFinite(n) ? n : 0;
        };

        return {
            [ids.beforeProp]: read(ids.beforeId),
            [ids.afterProp]: read(ids.afterId),
        };
    };

    /**
     * @param {object} wire
     * @param {{ beforeId: string, afterId: string, beforeProp: string, afterProp: string }} ids
     * @returns {Promise<void>}
     */
    window.theralinkPushSessionPainSliders = (wire, ids) => {
        const values = window.theralinkReadSessionPainSliders(ids);

        if (wire == null) {
            return Promise.resolve();
        }

        if (typeof wire.set === 'function') {
            return Promise.all([
                wire.set(ids.beforeProp, values[ids.beforeProp], false),
                wire.set(ids.afterProp, values[ids.afterProp], false),
            ]).then(() => undefined);
        }

        wireSet(wire, ids.beforeProp, values[ids.beforeProp]);
        wireSet(wire, ids.afterProp, values[ids.afterProp]);

        return Promise.resolve();
    };

    window.theralinkBodyScrollLock = (() => {
        const owners = new Map();
        let lockCount = 0;
        let scrollEl = null;
        let scrollTop = 0;

        const resolveScrollEl = () =>
            document.querySelector('.physio-laralcn-shell__body')
            || document.querySelector('.admin-laralcn-shell__body')
            || document.querySelector('.fi-main-ctn')
            || document.documentElement;

        const readScrollTop = (el) => {
            if (el instanceof HTMLElement && el !== document.documentElement && el !== document.body) {
                return el.scrollTop;
            }

            return window.scrollY || window.pageYOffset || 0;
        };

        const pinScrollTop = (el, top) => {
            if (el instanceof HTMLElement && el !== document.documentElement && el !== document.body) {
                el.scrollTop = top;

                return;
            }

            window.scrollTo(0, top);
        };

        const lock = () => {
            if (lockCount === 0) {
                scrollEl = resolveScrollEl();
                scrollTop = readScrollTop(scrollEl);
                document.body.style.overflow = 'hidden';
                // Nested panel scrollers (.physio-laralcn-shell__body) must keep
                // overflow:auto. Switching them to hidden resets scrollTop to 0.
                pinScrollTop(scrollEl, scrollTop);
                requestAnimationFrame(() => pinScrollTop(scrollEl, scrollTop));
            }

            lockCount += 1;
        };

        const unlock = () => {
            if (lockCount <= 0) {
                return;
            }

            lockCount -= 1;

            if (lockCount !== 0) {
                return;
            }

            document.body.style.overflow = '';
            pinScrollTop(scrollEl, scrollTop);
            requestAnimationFrame(() => pinScrollTop(scrollEl, scrollTop));
            scrollEl = null;
        };

        const syncOwner = (ownerId, shouldLock) => {
            const wasLocked = owners.get(ownerId) ?? false;

            if (shouldLock === wasLocked) {
                return;
            }

            owners.set(ownerId, shouldLock);

            if (shouldLock) {
                lock();
            } else {
                unlock();
            }
        };

        return { syncOwner, resolveScrollEl: resolveScrollEl };
    })();

    window.theralinkCaseDetailScrollPreserve = (() => {
        const resolveScrollEl = () =>
            window.theralinkBodyScrollLock?.resolveScrollEl?.()
            || document.querySelector('.physio-laralcn-shell__body')
            || document.querySelector('.fi-main-ctn')
            || document.documentElement;

        const isCaseDetailLivewireTarget = (component) => {
            const el = component?.el;

            if (! el) {
                return false;
            }

            if (el.classList?.contains('case-detail-page') || el.classList?.contains('pcd-session-panel')) {
                return true;
            }

            if (typeof el.querySelector === 'function' && el.querySelector('.case-detail-page') !== null) {
                return true;
            }

            return typeof el.closest === 'function' && el.closest('.case-detail-page') !== null;
        };

        const restoreScrollTop = (scrollEl, scrollTop) => {
            if (scrollEl instanceof HTMLElement && scrollEl !== document.documentElement) {
                scrollEl.scrollTop = scrollTop;

                return;
            }

            window.scrollTo(0, scrollTop);
        };

        const register = () => {
            if (window.__theralinkCaseDetailScrollPreserveReady) {
                return;
            }

            if (typeof Livewire === 'undefined' || typeof Livewire.hook !== 'function') {
                return;
            }

            window.__theralinkCaseDetailScrollPreserveReady = true;

            Livewire.hook('commit', ({ component, succeed }) => {
                if (! isCaseDetailLivewireTarget(component)) {
                    return;
                }

                const scrollEl = resolveScrollEl();
                const scrollTop = scrollEl instanceof HTMLElement
                    ? scrollEl.scrollTop
                    : (window.scrollY || window.pageYOffset || 0);

                succeed(() => {
                    requestAnimationFrame(() => {
                        restoreScrollTop(scrollEl, scrollTop);
                    });
                });
            });
        };

        if (typeof Livewire !== 'undefined' && typeof Livewire.hook === 'function') {
            register();
        } else {
            document.addEventListener('livewire:init', register, { once: true });
        }

        return {};
    })();
})();
