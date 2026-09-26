<x-confirm-modal
    title="Delete expense?"
    alpine-show="deleteModalOpen"
    alpine-close-method="closeDeleteExpenseModal"
    lock-when="expenseDeleteSubmitting"
    dialog-id="delete-company-expense-modal"
>
    <p class="tm-confirm-body">
        Delete expense for <strong x-text="pendingDeletePayee"></strong>?
        This cannot be undone.
    </p>

    <x-slot:footer>
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="expenseDeleteSubmitting"
            x-on:click="closeDeleteExpenseModal()"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="expenseDeleteSubmitting"
            x-on:click="confirmDeleteExpense()"
        >
            <x-loading.busy-button
                alpine-busy="expenseDeleteSubmitting"
                idle-label="Delete"
                busy-label="Deleting…"
            />
        </button>
    </x-slot:footer>
</x-confirm-modal>
