{{--
  Early physio sidebar Alpine store — must load before Alpine walks the shell.
  Keeps open/collapsed state stable across Livewire SPA navigations (nested pages).
--}}
@php
    $cspNonce = $cspNonce ?? (\Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce());
@endphp
<script nonce="{{ $cspNonce }}" data-navigate-once>
(() => {
    if (window.__theralinkPhysioSidebarStoreBooted) {
        return;
    }
    window.__theralinkPhysioSidebarStoreBooted = true;

    const bootStore = () => {
        if (window.__theralinkPhysioSidebarStoreReady) {
            return;
        }
        window.__theralinkPhysioSidebarStoreReady = true;

        const cookieName = 'sidebar_state';
        const storageKey = `${cookieName}_desktop_open`;
        let initialOpen = true;
        try {
            const cookieMatch = document.cookie.match(/(?:^|; )sidebar_state=(true|false)(?:;|$)/);
            if (cookieMatch) {
                initialOpen = cookieMatch[1] === 'true';
            }
            const stored = window.localStorage.getItem(storageKey);
            if (stored === 'true' || stored === 'false') {
                initialOpen = stored === 'true';
            } else if (window.matchMedia('(min-width: 768px) and (max-width: 1023px)').matches) {
                initialOpen = false;
            }
        } catch (e) {
            // keep default
        }

        Alpine.store('physioSidebar', {
            open: initialOpen,
            openMobile: false,
            isMobile: false,
            _lockScrollY: 0,
            _inited: false,
            storageKey,
            get state() {
                return this.open ? 'expanded' : 'collapsed';
            },
            toggleSidebar() {
                if (this.isMobile) {
                    this.openMobile = ! this.openMobile;
                } else {
                    this.open = ! this.open;
                }
            },
            lockBodyScroll() {
                this._lockScrollY = window.scrollY || window.pageYOffset || 0;
                document.documentElement.classList.add('laralcn-sidebar-mobile-open');
                document.body.classList.add('laralcn-sidebar-mobile-open');
                document.body.style.top = `-${this._lockScrollY}px`;
            },
            unlockBodyScroll() {
                document.documentElement.classList.remove('laralcn-sidebar-mobile-open');
                document.body.classList.remove('laralcn-sidebar-mobile-open');
                document.body.style.top = '';
                window.scrollTo(0, this._lockScrollY || 0);
            },
            initStore() {
                if (this._inited) {
                    return;
                }
                this._inited = true;

                const mq = window.matchMedia('(max-width: 767px)');
                this.isMobile = mq.matches;
                mq.addEventListener('change', (e) => {
                    this.isMobile = e.matches;
                    if (! e.matches && this.openMobile) {
                        this.openMobile = false;
                    }
                });

                Alpine.effect(() => {
                    const open = this.open;
                    document.cookie = `${cookieName}=${open}; path=/; max-age=604800`;
                    try {
                        window.localStorage.setItem(this.storageKey, open ? 'true' : 'false');
                    } catch (e) {
                        // ignore
                    }
                });

                Alpine.effect(() => {
                    if (this.openMobile) {
                        this.lockBodyScroll();
                    } else if (document.body.classList.contains('laralcn-sidebar-mobile-open')) {
                        this.unlockBodyScroll();
                    }
                });

                window.addEventListener('keydown', (e) => {
                    if (e.key === 'b' && (e.metaKey || e.ctrlKey)) {
                        e.preventDefault();
                        this.toggleSidebar();
                    }
                });
            },
        });

        Alpine.store('physioSidebar').initStore();

        window.theralinkPhysioSidebarScope = () => {
            const store = Alpine.store('physioSidebar');

            return {
                get open() { return store.open; },
                set open(value) { store.open = value; },
                get openMobile() { return store.openMobile; },
                set openMobile(value) { store.openMobile = value; },
                get isMobile() { return store.isMobile; },
                get state() { return store.state; },
                toggleSidebar() { store.toggleSidebar(); },
            };
        };

        // Upsell dialog for plan-locked nav items (filament.physio.laralcn.plan-lock-dialog).
        window.theralinkPlanLockDialog = () => ({
            title: '',
            body: '',
            chip: '',
            returnTo: null,

            // Window click: a plain left click on a locked link opens the dialog instead of the page.
            intercept(event) {
                const link = event.target instanceof Element ? event.target.closest('a[data-plan-lock-dialog]') : null;
                if (! link || event.defaultPrevented || event.button !== 0
                    || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                    return;
                }
                event.preventDefault();
                this.open(link);
            },

            open(link) {
                const dialog = this.$root;
                this.title = link.dataset.planLockTitle || '';
                this.body = link.dataset.planLockBody || '';
                this.chip = link.dataset.planLockChip || 'Locked';

                // From the mobile More sheet: close it first (one modal at a time) and hand focus
                // back to its More button, since the link itself is gone with the sheet.
                const sheet = link.closest('dialog[open]');
                this.returnTo = link;
                if (sheet && sheet !== dialog) {
                    sheet.close();
                    this.returnTo = (sheet.id && document.querySelector('[aria-controls="' + sheet.id + '"]')) || link;
                }

                if (! dialog.open) {
                    dialog.showModal();
                }
                this.$nextTick(() => this.$refs.primary?.focus());
            },

            // $root, not $el: called from the x/Not now buttons, $el is the button.
            close() {
                if (this.$root.open) {
                    this.$root.close();
                }
            },

            closeOnBackdrop(event) {
                const dialog = this.$root;
                if (event.target !== dialog) {
                    return;
                }
                const r = dialog.getBoundingClientRect();
                if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) {
                    this.close();
                }
            },

            // Holding Enter on a locked item: the auto-repeat keydown lands on the autofocused
            // Upgrade link, whose wire:navigate keydown handler would navigate at once.
            ignoreRepeatedEnter(event) {
                if (event.repeat && event.key === 'Enter') {
                    event.preventDefault();
                    event.stopPropagation();
                }
            },

            restoreFocus() {
                const target = this.returnTo;
                this.returnTo = null;
                if (target && target.isConnected) {
                    target.focus({ preventScroll: true });
                }
            },
        });
    };

    document.addEventListener('alpine:init', bootStore);
})();
</script>
