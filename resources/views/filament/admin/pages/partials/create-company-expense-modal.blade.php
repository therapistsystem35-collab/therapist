<x-form-modal
    title="Record expense"
    subtitle="Log a company operating expense."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    alpine-close-method="closeCreateExpenseModal"
    lock-when="expenseCreateSubmitting"
    dialog-id="create-company-expense-modal"
>
    <form x-on:submit.prevent="submitCreateExpense($el)">
        <fieldset class="tm-form-body" x-bind:disabled="expenseCreateSubmitting">
            @include('filament.admin.pages.partials.company-expense-form-fields')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="expenseCreateSubmitting"
                x-on:click="closeCreateExpenseModal()"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="expenseCreateSubmitting">
                <x-loading.busy-button
                    alpine-busy="expenseCreateSubmitting"
                    idle-label="Record expense"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
