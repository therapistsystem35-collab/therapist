@php
    $exercisesJsPath = public_path('js/filament/filament/exercises.js');
    $exercisesJsVer = is_file($exercisesJsPath) ? (string) filemtime($exercisesJsPath) : (string) time();
    $modalDraftJsPath = public_path('js/filament/filament/modal-draft.js');
    $modalDraftJsVer = is_file($modalDraftJsPath) ? (string) filemtime($modalDraftJsPath) : (string) time();
@endphp

<script src="{{ asset('js/filament/filament/exercises.js') }}?v={{ $exercisesJsVer }}"></script>
<script src="{{ asset('js/filament/filament/modal-draft.js') }}?v={{ $modalDraftJsVer }}"></script>
<script>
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
        });
    };

    if (window.Alpine) {
        registerFormDraftsStore();
    } else {
        document.addEventListener('alpine:init', registerFormDraftsStore);
    }
})();
</script>
