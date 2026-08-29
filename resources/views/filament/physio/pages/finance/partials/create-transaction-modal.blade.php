<x-form-modal
    title="Add Transaction"
    subtitle="Record a new income or expense entry."
    dialog-id="create-transaction-modal"
    alpine-show="createTransactionModalOpen"
    alpine-close-method="closeCreateTransactionModal"
    lock-when="transactionCreateSubmitting"
    wire-reset-method="resetCreateForm"
    modal-class="is-create-transaction-modal"
>
    <form x-on:submit.prevent="submitCreateTransaction($el)">
        <fieldset class="tm-form-body" x-bind:disabled="transactionCreateSubmitting">
            <div class="tm-section">
                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="is-create-modal-type" class="tm-label">
                            Type <span class="tm-required">*</span>
                        </label>
                        <select
                            id="is-create-modal-type"
                            class="tm-input @error('createData.type') is-invalid @enderror"
                            required
                            wire:model.live="createData.type"
                        >
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                        </select>
                        @error('createData.type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="is-create-modal-cat" class="tm-label">
                            Category <span class="tm-required">*</span>
                        </label>
                        <select
                            id="is-create-modal-cat"
                            class="tm-input @error('createData.transactionCategoryId') is-invalid @enderror"
                            required
                            wire:model.live="createData.transactionCategoryId"
                        >
                            <option value="">Select…</option>
                            @foreach ($createCategories as $cat)
                                <option value="{{ $cat['id'] }}">{{ $cat['name'] }}</option>
                            @endforeach
                        </select>
                        @error('createData.transactionCategoryId')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="is-create-modal-desc" class="tm-label">Description</label>
                        <input
                            id="is-create-modal-desc"
                            type="text"
                            class="tm-input @error('createData.description') is-invalid @enderror"
                            maxlength="255"
                            placeholder="e.g. Session payment / Rent"
                            wire:model.blur="createData.description"
                        >
                        @error('createData.description')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="is-create-modal-amount" class="tm-label">
                            Amount
                            @if ($displayCurrency === 'LBP')
                                <span class="is-field-hint">(L.L)</span>
                            @else
                                <span class="is-field-hint">($)</span>
                            @endif
                            <span class="tm-required">*</span>
                        </label>
                        <input
                            id="is-create-modal-amount"
                            data-is-create-amount
                            type="text"
                            inputmode="decimal"
                            class="tm-input @error('createData.amount') is-invalid @enderror"
                            required
                            placeholder="{{ $displayCurrency === 'LBP' ? 'e.g. 100,000 L.L' : 'e.g. 100$' }}"
                            x-on:input="onCreateAmountInput($event)"
                            x-on:blur="onCreateAmountBlur($event)"
                            x-on:finance-create-amount-reset.window="$el.value = ''"
                        >
                        @error('createData.amount')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="is-create-modal-date" class="tm-label">
                            Date <span class="tm-required">*</span>
                        </label>
                        <input
                            id="is-create-modal-date"
                            type="date"
                            class="tm-input @error('createData.transactionDate') is-invalid @enderror"
                            required
                            wire:model.blur="createData.transactionDate"
                        >
                        @error('createData.transactionDate')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="transactionCreateSubmitting"
                x-on:click="closeCreateTransactionModal()"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="transactionCreateSubmitting"
            >
                <x-loading.busy-button alpine-busy="transactionCreateSubmitting" idle-label="Save" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
