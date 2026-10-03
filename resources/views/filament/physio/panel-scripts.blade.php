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
        registerPhysioSidebarActiveSync();
    };

    if (window.Alpine) {
        boot();
    } else {
        document.addEventListener('alpine:init', boot);
    }
})();
</script>
