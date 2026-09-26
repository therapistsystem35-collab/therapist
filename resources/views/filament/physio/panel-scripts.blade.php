@php
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce();
@endphp

<script nonce="{{ $cspNonce }}">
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
     * Livewire persist keeps the LaralCN sidebar DOM across SPA navigations.
     * Sync data-active (and patient-flow) from the URL so nested pages stay
     * correct without remorphing the sidebar.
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

        const sync = () => {
            const shell = document.querySelector('[data-physio-laralcn-shell]');
            if (! shell) {
                return;
            }

            const path = normalizePath(window.location.pathname);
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

            let best = null;
            for (const item of items) {
                if (path === item.path || path.startsWith(`${item.path}/`)) {
                    if (! best || item.path.length > best.path.length) {
                        best = item;
                    }
                }
            }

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
