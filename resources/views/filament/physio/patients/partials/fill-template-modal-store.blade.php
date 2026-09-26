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
            /** @type {'case'|'session'|null} */
            context: null,
            openFor(context) {
                this.context = context;
                this.open = true;
            },
            closeFor(context) {
                if (this.context !== null && this.context !== context) {
                    return;
                }
                this.open = false;
                this.context = null;
            },
            isOpenFor(context) {
                return this.open && this.context === context;
            },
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
