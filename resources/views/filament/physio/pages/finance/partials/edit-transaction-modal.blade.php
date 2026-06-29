<x-form-modal
    title="Edit Transaction"
    subtitle="Update the transaction details."
    alpine-show="editModalOpen"
    alpine-close-method="closeEditModal"
    lock-when="transactionEditSubmitting"
    wire-reset-method="resetEditForm"
>
    <form wire:ignore.self x-on:submit.prevent="submitEditTransaction($el)">
        <fieldset class="tm-form-body" x-bind:disabled="transactionEditSubmitting">
            <div class="tm-section">
                <div class="tm-grid">
                    {{-- Type --}}
                    <div class="tm-field">
                        <label class="tm-label">
                            Type <span class="tm-required">*</span>
                        </label>
                        <select
                            class="tm-input"
                            required
                            x-model="editDraft.type"
                            x-on:change="editDraft.transactionCategoryId = ''; editDraft.showNewCategory = false;"
                        >
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                        </select>
                    </div>

                    {{-- Category --}}
                    <div class="tm-field">
                        <label class="tm-label">
                            Category <span class="tm-required">*</span>
                        </label>
                        <select
                            class="tm-input"
                            required
                            x-model="editDraft.transactionCategoryId"
                            x-on:change="editDraft.showNewCategory = ($event.target.value === 'new')"
                        >
                            <option value="">Select…</option>
                            <template x-for="cat in editCategoriesForType()" :key="cat.id">
                                <option :value="String(cat.id)" x-text="cat.name" :selected="String(cat.id) === String(editDraft.transactionCategoryId)"></option>
                            </template>
                            <option value="new">+ Add new category</option>
                        </select>
                        <div x-show="editDraft.showNewCategory" x-cloak style="margin-top:6px;display:flex;gap:6px;">
                            <input
                                type="text"
                                class="tm-input"
                                placeholder="New category name"
                                x-model="editDraft.newCategoryName"
                                maxlength="100"
                            >
                            <button
                                type="button"
                                style="padding:6px 12px;border-radius:6px;background:#e6f1fb;color:#1a7abf;border:none;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap;"
                                wire:click="addNewCategoryInEdit"
                                wire:loading.attr="disabled"
                                wire:target="addNewCategoryInEdit"
                            >Add</button>
                        </div>
                    </div>

                    {{-- Description --}}
                    <div class="tm-field tm-field--full">
                        <label class="tm-label">Description</label>
                        <input
                            type="text"
                            class="tm-input"
                            maxlength="255"
                            placeholder="e.g. Session payment / Rent"
                            x-model="editDraft.description"
                        >
                    </div>

                    {{-- Amount --}}
                    <div class="tm-field">
                        <label class="tm-label">
                            Amount <span class="tm-required">*</span>
                        </label>
                        <input
                            type="text"
                            inputmode="decimal"
                            class="tm-input"
                            required
                            x-bind:value="editDraft.amount"
                            x-on:input="editDraft.amount = formatAmountDisplay(stripAmountInput($event.target.value))"
                        >
                    </div>

                    {{-- Date --}}
                    <div class="tm-field">
                        <label class="tm-label">
                            Date <span class="tm-required">*</span>
                        </label>
                        <input
                            type="date"
                            class="tm-input"
                            required
                            x-model="editDraft.transactionDate"
                        >
                    </div>
                </div>
            </div>
        </fieldset>
        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="transactionEditSubmitting"
                x-on:click="closeEditModal()"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="transactionEditSubmitting"
            >
                <x-loading.busy-button alpine-busy="transactionEditSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
