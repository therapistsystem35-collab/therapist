<x-form-modal
    title="Category"
    subtitle="Add or update a custom category for your transactions."
    dialog-id="category-form-modal"
    alpine-show="categoryFormModalOpen"
    alpine-close-method="closeCategoryFormModal"
    lock-when="categoryFormSubmitting"
    wire-reset-method="resetCategoryForm"
    modal-class="is-category-form-modal"
>
    <form x-on:submit.prevent="submitCategoryForm($el)">
        <fieldset class="tm-form-body" x-bind:disabled="categoryFormSubmitting">
            <div class="tm-section">
                <p class="is-category-form-mode" x-text="$wire.categoryFormData.id ? 'Edit category' : 'Add category'"></p>

                <div class="tm-grid">
                    @if (blank($categoryFormData['id']))
                        <div class="tm-field">
                            <label for="is-category-form-type" class="tm-label">
                                Type <span class="tm-required">*</span>
                            </label>
                            <select
                                id="is-category-form-type"
                                class="tm-input @error('categoryFormData.type') is-invalid @enderror"
                                required
                                wire:model.blur="categoryFormData.type"
                            >
                                <option value="income">Income</option>
                                <option value="expense">Expense</option>
                            </select>
                            @error('categoryFormData.type')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>
                    @else
                        <div class="tm-field">
                            <span class="tm-label">Type</span>
                            <span class="is-category-type-pill is-category-type-pill--{{ $categoryFormData['type'] }}">
                                {{ ucfirst($categoryFormData['type']) }}
                            </span>
                        </div>
                    @endif

                    <div class="tm-field @if (filled($categoryFormData['id'])) tm-field--full @endif">
                        <label for="is-category-form-name" class="tm-label">
                            Name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="is-category-form-name"
                            type="text"
                            class="tm-input @error('categoryFormData.name') is-invalid @enderror"
                            required
                            maxlength="100"
                            placeholder="e.g. Workshop revenue"
                            wire:model.blur="categoryFormData.name"
                        >
                        @error('categoryFormData.name')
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
                x-bind:disabled="categoryFormSubmitting"
                x-on:click="closeCategoryFormModal()"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="categoryFormSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="categoryFormSubmitting"
                    idle-label-alpine="$wire.categoryFormData.id ? 'Save changes' : 'Add category'"
                    idle-label="Add category"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
