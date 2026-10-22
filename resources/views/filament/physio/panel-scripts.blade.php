@php
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce();
@endphp

<script nonce="{{ $cspNonce }}" data-navigate-once>
(() => {
    const registerFormDraftsStore = () => {
        if (window.__theralinkFormDraftsStoreReady) {
            return;
        }

        window.__theralinkFormDraftsStoreReady = true;
        Alpine.store('formDrafts', {
            drafts: {},
            save(key, data) {
                this.drafts[key] = data;
            },
            get(key) {
                return this.drafts[key] ?? null;
            },
            clear(key) {
                delete this.drafts[key];
            },
            clearAll() {
                this.drafts = {};
            },
        });
    };

    const registerFormDraftsNavigationCleanup = () => {
        if (window.__theralinkFormDraftsNavigationCleanupReady) {
            return;
        }

        window.__theralinkFormDraftsNavigationCleanupReady = true;

        document.addEventListener('livewire:navigating', () => {
            Alpine.store('formDrafts')?.clearAll();
        });
    };

    const registerUnsavedChangesStore = () => {
        if (window.__theralinkUnsavedChangesReady) return;
        window.__theralinkUnsavedChangesReady = true;

        const serialise = (root) => JSON.stringify(Array.from(root.querySelectorAll('input:not([type="hidden"]), textarea, select'))
            .filter((field) => ! field.disabled && ! field.matches('[data-unsaved-ignore]'))
            .map((field) => [field.name || field.id || field.getAttribute('wire:model') || field.getAttribute('x-model') || '', field.type === 'checkbox' || field.type === 'radio' ? field.checked : field.value]));

        Alpine.store('unsavedChanges', {
            entries: {},
            leaveOpen: false,
            modalOpen: false,
            pendingNavigation: null,
            pendingAction: null,
            pendingClose: null,
            markDirty(key) { if (key) this.entries[key] = { ...(this.entries[key] || {}), dirty: true }; },
            markClean(key) { if (key && this.entries[key]) this.entries[key].dirty = false; },
            isDirty() { return Object.values(this.entries).some((entry) => entry.dirty); },
            dirtyKeys() { return Object.entries(this.entries).filter(([, entry]) => entry.dirty).map(([key]) => key); },
            clearAll() { this.entries = {}; this.leaveOpen = false; this.modalOpen = false; },
            register(key, callbacks = {}) { this.entries[key] = { ...(this.entries[key] || {}), ...callbacks, dirty: this.entries[key]?.dirty || false }; },
            requestAction(action) {
                if (! this.isDirty()) { action(); return; }
                this.pendingAction = action;
                this.leaveOpen = true;
            },
            requestClose(key, close) {
                if (! this.entries[key]?.dirty) { close(); return; }
                this.pendingClose = { key, close };
                this.modalOpen = true;
            },
            keepEditing() { this.leaveOpen = false; this.modalOpen = false; this.pendingNavigation = null; this.pendingAction = null; this.pendingClose = null; },
            discardModal() {
                const pending = this.pendingClose;
                if (! pending) return;
                this.markClean(pending.key);
                this.modalOpen = false;
                this.pendingClose = null;
                pending.close();
            },
            async saveAndLeave() {
                const dirty = this.dirtyKeys();
                if (dirty.length !== 1 || typeof this.entries[dirty[0]]?.save !== 'function') return;
                await this.entries[dirty[0]].save();
            },
            discardAndLeave() {
                for (const key of this.dirtyKeys()) this.entries[key]?.discard?.();
                this.entries = {};
                this.leaveOpen = false;
                const url = this.pendingNavigation;
                const action = this.pendingAction;
                this.pendingNavigation = null;
                this.pendingAction = null;
                if (url) Livewire.navigate(url);
                else action?.();
            },
            continueAfterSave(key) {
                this.markClean(key);
                if (! this.isDirty() && (this.pendingNavigation || this.pendingAction)) {
                    const url = this.pendingNavigation;
                    const action = this.pendingAction;
                    this.pendingNavigation = null;
                    this.pendingAction = null;
                    this.leaveOpen = false;
                    if (url) Livewire.navigate(url);
                    else action?.();
                }
            },
        });

        const initialise = (root) => {
            const key = root.dataset.unsavedKey;
            if (! key || root.dataset.unsavedReady === '1') return;
            root.dataset.unsavedReady = '1';
            const capture = () => { root.dataset.unsavedSnapshot = serialise(root); Alpine.store('unsavedChanges').markClean(key); };
            const refresh = () => {
                const open = root.classList.contains('is-open') || root.dataset.unsavedPage === '1';
                if (! open) return;
                const changed = serialise(root) !== (root.dataset.unsavedSnapshot ?? serialise(root));
                changed ? Alpine.store('unsavedChanges').markDirty(key) : Alpine.store('unsavedChanges').markClean(key);
            };
            Alpine.store('unsavedChanges').register(key);
            root.addEventListener('input', refresh);
            root.addEventListener('change', refresh);
            new MutationObserver(() => {
                if (root.classList.contains('is-open') && root.dataset.unsavedWasOpen !== '1') {
                    root.dataset.unsavedWasOpen = '1';
                    requestAnimationFrame(capture);
                } else if (! root.classList.contains('is-open')) {
                    root.dataset.unsavedWasOpen = '0';
                    Alpine.store('unsavedChanges').markClean(key);
                }
            }).observe(root, { attributes: true, attributeFilter: ['class'] });
            if (root.dataset.unsavedPage === '1' || root.classList.contains('is-open')) requestAnimationFrame(capture);
        };

        const scan = () => document.querySelectorAll('[data-unsaved-key]').forEach(initialise);
        new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
        scan();

        document.addEventListener('livewire:navigate', (event) => {
            const store = Alpine.store('unsavedChanges');
            if (! store.isDirty()) return;
            event.preventDefault();
            store.pendingNavigation = event.detail?.url?.href || event.detail?.url || null;
            store.leaveOpen = true;
        });
        window.addEventListener('beforeunload', (event) => {
            if (! Alpine.store('unsavedChanges')?.isDirty()) return;
            event.preventDefault();
            event.returnValue = true;
        });
        window.addEventListener('unsaved-changes-clean', (event) => Alpine.store('unsavedChanges')?.continueAfterSave(event.detail?.key));
        document.addEventListener('click', (event) => {
            const button = event.target.closest('button');
            const root = button?.closest('[data-unsaved-key]');
            const method = button?.getAttribute('wire:click') || '';
            const isCancel = /^cancel/i.test(method) || button?.textContent?.trim().toLowerCase() === 'cancel';
            if (! root || ! isCancel || button.dataset.unsavedBypass === '1') return;
            const key = root.dataset.unsavedKey;
            if (! Alpine.store('unsavedChanges')?.entries[key]?.dirty) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            Alpine.store('unsavedChanges').requestClose(key, () => {
                button.dataset.unsavedBypass = '1';
                button.click();
                delete button.dataset.unsavedBypass;
            });
        }, true);
    };

    /**
     * Livewire persist keeps LaralCN sidebar + mobile bottom bar across SPA
     * navigations. Sync desktop data-active and mobile aria-current from the URL.
     */
    const registerPhysioSidebarActiveSync = () => {
        if (window.__theralinkPhysioSidebarActiveSyncReady) {
            return;
        }

        window.__theralinkPhysioSidebarActiveSyncReady = true;

        const normalizePath = (value) => {
            const path = String(value || '/').split('?')[0].split('#')[0];
            if (path.length > 1 && path.endsWith('/')) {
                return path.slice(0, -1);
            }

            return path || '/';
        };

        const pickBest = (items, path) => {
            let best = null;
            for (const item of items) {
                if (path === item.path || path.startsWith(`${item.path}/`)) {
                    if (! best || item.path.length > best.path.length) {
                        best = item;
                    }
                }
            }

            return best;
        };

        const syncDesktopSidebar = (shell, path) => {
            const buttons = Array.from(
                shell.querySelectorAll('[data-sidebar="menu-button"][href]'),
            );
            const items = buttons.map((btn) => {
                try {
                    const url = new URL(btn.getAttribute('href') || '', window.location.origin);

                    return { btn, path: normalizePath(url.pathname) };
                } catch (err) {
                    return null;
                }
            }).filter(Boolean);

            const best = pickBest(items, path);

            for (const item of items) {
                item.btn.setAttribute(
                    'data-active',
                    best && best.path === item.path ? 'true' : 'false',
                );
            }

            const inset = shell.querySelector('.physio-laralcn-shell__inset');
            if (inset) {
                const inPatientFlow = path === '/physio-dashboard/patients'
                    || path.startsWith('/physio-dashboard/patients/');
                if (inPatientFlow) {
                    inset.setAttribute('data-physio-patient-flow', '');
                } else {
                    inset.removeAttribute('data-physio-patient-flow');
                }
            }
        };

        const syncMobileBottomBar = (shell, path) => {
            const nav = shell.querySelector('.physio-mobile-nav');
            if (! nav) {
                return;
            }

            const links = Array.from(nav.querySelectorAll('a.physio-mobile-nav__item[href]'));
            const items = links.map((link) => {
                try {
                    const url = new URL(link.getAttribute('href') || '', window.location.origin);

                    return { link, path: normalizePath(url.pathname) };
                } catch (err) {
                    return null;
                }
            }).filter(Boolean);

            const best = pickBest(items, path);

            for (const item of items) {
                const active = Boolean(best && best.path === item.path);
                if (active) {
                    item.link.setAttribute('aria-current', 'page');
                    item.link.classList.add('is-active');
                } else {
                    item.link.removeAttribute('aria-current');
                    item.link.classList.remove('is-active');
                }
            }

            const moreLinks = Array.from(
                shell.querySelectorAll('.physio-mobile-more__link[href]'),
            );
            let moreActive = false;
            for (const link of moreLinks) {
                try {
                    const url = new URL(link.getAttribute('href') || '', window.location.origin);
                    const linkPath = normalizePath(url.pathname);
                    const active = path === linkPath || path.startsWith(`${linkPath}/`);
                    if (active) {
                        link.setAttribute('aria-current', 'page');
                        moreActive = true;
                    } else {
                        link.removeAttribute('aria-current');
                    }
                } catch (err) {
                    link.removeAttribute('aria-current');
                }
            }

            const moreBtn = nav.querySelector('button.physio-mobile-nav__item');
            if (moreBtn) {
                moreBtn.classList.toggle('is-active', moreActive);
            }
        };

        const sync = () => {
            const shell = document.querySelector('[data-physio-laralcn-shell]');
            if (! shell) {
                return;
            }

            const path = normalizePath(window.location.pathname);
            syncDesktopSidebar(shell, path);
            syncMobileBottomBar(shell, path);
        };

        document.addEventListener('livewire:navigating', () => {
            document.documentElement.classList.add('physio-nav-pending');
        });
        document.addEventListener('livewire:navigated', () => {
            sync();
            requestAnimationFrame(() => {
                document.documentElement.classList.remove('physio-nav-pending');
            });
        });
        sync();
    };

    const boot = () => {
        registerFormDraftsStore();
        registerFormDraftsNavigationCleanup();
        registerUnsavedChangesStore();
        registerPhysioSidebarActiveSync();
    };

    if (window.Alpine) {
        boot();
    } else {
        document.addEventListener('alpine:init', boot);
    }
})();
</script>

<div x-data x-cloak>
    <div
        class="tm-overlay tl-modal-overlay"
        role="dialog"
        aria-modal="true"
        aria-labelledby="unsaved-changes-leave-title"
        :class="{ 'is-open': $store.unsavedChanges?.leaveOpen }"
        x-show="$store.unsavedChanges?.leaveOpen"
        x-trap.noscroll="$store.unsavedChanges?.leaveOpen"
    >
        <div class="tm-modal tm-modal--confirm" x-on:click.stop>
            <div class="tm-modal__header">
                <div class="tm-modal__heading">
                    <h2 id="unsaved-changes-leave-title" class="tm-modal__title">You have unsaved changes</h2>
                </div>
            </div>

            <div class="tm-confirm-body">
                <p class="tm-confirm-text">Save them before leaving, or discard them.</p>
            </div>

            <div class="tm-footer tm-footer--confirm">
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="$store.unsavedChanges.keepEditing()">Keep editing</button>
                <button type="button" class="tm-btn tm-btn--danger" x-on:click="$store.unsavedChanges.discardAndLeave()">Discard</button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-show="$store.unsavedChanges.dirtyKeys().length === 1 && typeof $store.unsavedChanges.entries[$store.unsavedChanges.dirtyKeys()[0]]?.save === 'function'"
                    x-on:click="$store.unsavedChanges.saveAndLeave()"
                >
                    Save
                </button>
            </div>
        </div>
    </div>
    <div
        class="tm-overlay tl-modal-overlay"
        role="dialog"
        aria-modal="true"
        aria-labelledby="unsaved-changes-discard-title"
        :class="{ 'is-open': $store.unsavedChanges?.modalOpen }"
        x-show="$store.unsavedChanges?.modalOpen"
        x-trap.noscroll="$store.unsavedChanges?.modalOpen"
    >
        <div class="tm-modal tm-modal--confirm" x-on:click.stop>
            <div class="tm-modal__header">
                <div class="tm-modal__heading">
                    <h2 id="unsaved-changes-discard-title" class="tm-modal__title">Discard changes?</h2>
                </div>
            </div>

            <div class="tm-confirm-body">
                <p class="tm-confirm-text">What you entered in this window will be lost.</p>
            </div>

            <div class="tm-footer tm-footer--confirm">
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="$store.unsavedChanges.keepEditing()">Keep editing</button>
                <button type="button" class="tm-btn tm-btn--danger" x-on:click="$store.unsavedChanges.discardModal()">Discard</button>
            </div>
        </div>
    </div>
</div>
