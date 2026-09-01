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

    if (window.Alpine) {
        registerFormDraftsStore();
        registerFormDraftsNavigationCleanup();
    } else {
        document.addEventListener('alpine:init', () => {
            registerFormDraftsStore();
            registerFormDraftsNavigationCleanup();
        });
    }
})();
</script>
