<x-form-modal
    title="Edit expense"
    subtitle="Update expense details."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditExpenseModal"
    lock-when="expenseEditSubmitting"
    dialog-id="edit-company-expense-modal"
>
    <form x-on:submit.prevent="submitEditExpense($el)">
        <fieldset class="tm-form-body" x-bind:disabled="expenseEditSubmitting">
            @include('filament.admin.pages.partials.company-expense-edit-form-fields-alpine')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="expenseEditSubmitting"
                x-on:click="closeEditExpenseModal()"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="expenseEditSubmitting">
                <x-loading.busy-button
                    alpine-busy="expenseEditSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
