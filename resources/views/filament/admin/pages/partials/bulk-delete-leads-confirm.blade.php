<x-confirm-modal
    title="Delete selected leads?"
    alpine-show="bulkDeleteModalOpen"
    lock-when="bulkDeleteSubmitting"
    dialog-id="bulk-delete-leads-modal"
    alpine-close-method="closeBulkDeleteModal"
>
    <p class="tm-confirm-text">
        Permanently delete {{ number_format($selectedCount) }} {{ \Illuminate\Support\Str::plural('lead', $selectedCount) }}? This cannot be undone.
    </p>
    <p class="tm-confirm-hint">
        This only removes the lead records. It does not affect any therapist account.
    </p>

    <x-slot name="footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="bulkDeleteSubmitting"
            x-on:click="closeBulkDeleteModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="bulkDeleteSubmitting"
            x-on:click="confirmBulkDelete()"
        >
            <x-loading.busy-button
                alpine-busy="bulkDeleteSubmitting"
                idle-label="Delete leads"
                busy-label="Deleting…"
            />
        </button>
    </x-slot>
</x-confirm-modal>
