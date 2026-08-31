@php
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce();
    $exercisesJsPath = public_path('js/filament/filament/exercises.js');
    $exercisesJsVer = is_file($exercisesJsPath) ? (string) filemtime($exercisesJsPath) : (string) time();
    $modalDraftJsPath = public_path('js/filament/filament/modal-draft.js');
    $modalDraftJsVer = is_file($modalDraftJsPath) ? (string) filemtime($modalDraftJsPath) : (string) time();
@endphp

<script src="{{ asset('js/filament/filament/exercises.js') }}?v={{ $exercisesJsVer }}"></script>
<script src="{{ asset('js/filament/filament/modal-draft.js') }}?v={{ $modalDraftJsVer }}"></script>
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
