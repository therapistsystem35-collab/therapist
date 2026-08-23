<x-confirm-modal
    title="Delete Category"
    alpine-show="categoryDeleteModalOpen"
    lock-when="categoryDeleteSubmitting"
    alpine-close-method="closeCategoryDeleteModal"
>
    <p style="font-size:14px; color:var(--physio-text);">
        Are you sure you want to delete
        <strong x-text="$wire.deletingCategoryName || ''"></strong>?
        This action cannot be undone.
    </p>
    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="categoryDeleteSubmitting"
            x-on:click="closeCategoryDeleteModal()"
        >Cancel</button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            style="background:#dc2626;"
            x-bind:disabled="categoryDeleteSubmitting"
            x-on:click="confirmDeleteCategory()"
        >
            <x-loading.busy-button alpine-busy="categoryDeleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
        </button>
    </div>
</x-confirm-modal>
