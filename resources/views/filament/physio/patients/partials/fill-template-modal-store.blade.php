@script
<script>
(() => {
    const registerFillTemplateModalStore = () => {
        if (window.__theralinkFillTemplateModalStoreReady) {
            return;
        }

        window.__theralinkFillTemplateModalStoreReady = true;
        Alpine.store('fillTemplateModal', {
            open: false,
        });
    };

    if (window.Alpine) {
        registerFillTemplateModalStore();
    } else {
        document.addEventListener('alpine:init', registerFillTemplateModalStore);
    }
})();
</script>
@endscript
