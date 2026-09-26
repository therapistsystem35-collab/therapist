<x-form-modal
    title="Manage categories"
    subtitle="Add or deactivate expense categories used in the ledger."
    alpine-show="categoriesModalOpen"
    wire-reset-method="resetCategoryCreateForm"
    alpine-close-method="closeCategoriesModal"
    lock-when="categoryCreateSubmitting || categoryEditSubmitting"
    dialog-id="manage-expense-categories-modal"
>
    <div class="company-expenses-page__categories">
        <section class="tm-section">
            <h3 class="tm-section__title">Add category</h3>
            <div class="company-expenses-page__category-add">
                <input
                    type="text"
                    class="tm-input"
                    wire:model.blur="categoryCreateData.name"
                    placeholder="New category name"
                    maxlength="255"
                />
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-on:click="submitCreateCategory()"
                    x-bind:disabled="categoryCreateSubmitting"
                >
                    <x-loading.busy-button
                        alpine-busy="categoryCreateSubmitting"
                        idle-label="Add"
                        busy-label="Adding…"
                    />
                </button>
            </div>
            @error('categoryCreateData.name')
                <span class="tm-error">{{ $message }}</span>
            @enderror
        </section>

        <section class="tm-section">
            <h3 class="tm-section__title">Existing categories</h3>
            <ul class="company-expenses-page__category-list">
                @foreach ($this->allCategories as $category)
                    <li wire:key="expense-category-{{ $category->id }}" class="company-expenses-page__category-item">
                        <div class="company-expenses-page__category-main">
                            <strong>{{ $category->name }}</strong>
                            @if (! $category->is_active)
                                <span class="company-expenses-page__badge company-expenses-page__badge--inactive">Inactive</span>
                            @endif
                        </div>
                        <div class="company-expenses-page__category-actions">
                            @if ($category->is_active)
                                <button
                                    type="button"
                                    class="pcd-icon-btn pcd-icon-btn--edit"
                                    x-on:click="openEditCategory({{ (int) $category->id }}, @js($category->name), @js(true))"
                                    aria-label="Edit {{ $category->name }}"
                                >
                                    <x-heroicon-o-pencil class="pcd-icon size-4" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                    x-on:click="$wire.deactivateCategory({{ (int) $category->id }})"
                                    aria-label="Deactivate {{ $category->name }}"
                                >
                                    <x-heroicon-o-eye-slash class="pcd-icon size-4" aria-hidden="true" />
                                </button>
                            @else
                                <button
                                    type="button"
                                    class="tm-btn tm-btn--ghost tm-btn--sm"
                                    x-on:click="$wire.submitEditCategoryFromClient({{ (int) $category->id }}, { name: @js($category->name), is_active: true })"
                                >
                                    Reactivate
                                </button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <div
            x-show="categoryEditOpen"
            x-cloak
            class="company-expenses-page__category-edit"
            x-on:close-edit-category-inline.window="categoryEditOpen = false"
        >
            <h4 class="tm-section__title">Edit category</h4>
            <div class="company-expenses-page__category-add">
                <input type="text" class="tm-input" x-model="categoryEditDraft.name" maxlength="255" />
                <label class="company-expenses-page__toggle">
                    <input type="checkbox" x-model="categoryEditDraft.is_active" />
                    <span>Active</span>
                </label>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-on:click="submitEditCategory()"
                    x-bind:disabled="categoryEditSubmitting"
                >
                    Save
                </button>
            </div>
        </div>
    </div>

    <div class="tm-footer">
        <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeCategoriesModal()">
            Close
        </button>
    </div>
</x-form-modal>
