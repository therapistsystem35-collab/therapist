<x-confirm-modal
    title="Delete Category"
    alpine-show="categoryDeleteModalOpen"
    lock-when="categoryDeleteSubmitting"
    alpine-close-method="closeCategoryDeleteModal"
>
    <p class="text-sm text-gray-900 dark:text-white">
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
            class="tm-btn tm-btn--danger"
            x-bind:disabled="categoryDeleteSubmitting"
            x-on:click="confirmDeleteCategory()"
        >
            <x-loading.busy-button alpine-busy="categoryDeleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
        </button>
    </div>
</x-confirm-modal>
