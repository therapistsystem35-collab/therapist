<div wire:ignore>
<x-form-modal
    title="Manage Categories"
    subtitle="Rename or remove your custom categories. System defaults are shared and locked."
    dialog-id="manage-categories-modal"
    alpine-show="manageCategoriesOpen"
    alpine-close-method="closeManageCategories"
    lock-when="manageCategoriesSubmitting"
    wire-reset-method="resetManageCategories"
    modal-class="is-manage-categories-modal"
>
    <div class="tm-form-body is-manage-categories-body">
        <div class="is-manage-categories-type-pill">
            <span x-text="manageCategoriesTypeLabel"></span>
        </div>

        <template x-if="categoryDeleteBlockedMessage">
            <div class="is-manage-categories-blocked" role="alert">
                <div class="is-manage-categories-blocked__text">
                    <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                    <span x-text="categoryDeleteBlockedMessage"></span>
                </div>
                <button
                    type="button"
                    class="is-manage-categories-blocked__dismiss"
                    x-on:click="categoryDeleteBlockedMessage = null"
                    aria-label="Dismiss"
                ><i class="ti ti-x" aria-hidden="true"></i></button>
            </div>
        </template>

        {{-- Inline delete confirm (replaces nested overlay) --}}
        <template x-if="pendingDeleteCategory">
            <div class="is-manage-categories-inline-confirm" role="alert">
                <div class="is-manage-categories-inline-confirm__text">
                    <i class="ti ti-alert-circle" aria-hidden="true"></i>
                    <span>Delete <strong x-text="pendingDeleteCategory.name"></strong>? This cannot be undone.</span>
                </div>
                <div class="is-manage-categories-inline-confirm__actions">
                    <button
                        type="button"
                        class="is-manage-categories-btn is-manage-categories-btn--ghost"
                        x-bind:disabled="manageCategoriesSubmitting"
                        x-on:click="cancelDeleteCategory()"
                    >Cancel</button>
                    <button
                        type="button"
                        class="is-manage-categories-btn is-manage-categories-btn--danger"
                        x-bind:disabled="manageCategoriesSubmitting"
                        x-on:click="confirmDeleteCategory()"
                    >
                        <span x-show="!manageCategoriesSubmitting">Delete</span>
                        <span x-show="manageCategoriesSubmitting">Deleting…</span>
                    </button>
                </div>
            </div>
        </template>

        {{-- System defaults --}}
        <section class="is-manage-categories-section">
            <h3 class="is-manage-categories-section-title">
                <i class="ti ti-lock" aria-hidden="true"></i>
                System defaults
            </h3>
            <ul class="is-manage-categories-list is-manage-categories-list--system" role="list">
                <template x-for="cat in manageCategoriesSystem" x-bind:key="'sys-' + cat.id">
                    <li class="is-manage-categories-item is-manage-categories-item--system">
                        <span class="is-manage-categories-name" x-text="cat.name"></span>
                        <span class="is-manage-categories-badge">Locked</span>
                    </li>
                </template>
            </ul>
            <template x-if="manageCategoriesSystem.length === 0">
                <p class="is-manage-categories-empty">No system categories for this type.</p>
            </template>
        </section>

        {{-- Custom categories --}}
        <section class="is-manage-categories-section">
            <h3 class="is-manage-categories-section-title">
                <i class="ti ti-user" aria-hidden="true"></i>
                Your custom categories
            </h3>
            <ul class="is-manage-categories-list is-manage-categories-list--custom" role="list">
                <template x-for="cat in manageCategoriesCustom" x-bind:key="'custom-' + cat.id">
                    <li class="is-manage-categories-item is-manage-categories-item--custom">
                        <div class="is-manage-categories-row">
                            <template x-if="editingCategoryId !== cat.id">
                                <span class="is-manage-categories-name" x-text="cat.name"></span>
                            </template>
                            <template x-if="editingCategoryId === cat.id">
                                <input
                                    type="text"
                                    class="is-input is-manage-categories-rename-input"
                                    maxlength="100"
                                    x-model="editingCategoryName"
                                    x-on:keydown.enter.prevent="saveCategoryRename(cat.id)"
                                    x-on:keydown.escape.prevent="cancelCategoryRename()"
                                >
                            </template>

                            <div class="is-manage-categories-actions">
                                <template x-if="editingCategoryId !== cat.id">
                                    <button
                                        type="button"
                                        class="is-manage-categories-icon-btn"
                                        title="Rename"
                                        x-bind:disabled="manageCategoriesSubmitting || pendingDeleteCategory"
                                        x-on:click="startCategoryRename(cat)"
                                        aria-label="Rename category"
                                    ><i class="ti ti-pencil" aria-hidden="true"></i></button>
                                </template>
                                <template x-if="editingCategoryId === cat.id">
                                    <button
                                        type="button"
                                        class="is-manage-categories-icon-btn is-manage-categories-icon-btn--save"
                                        title="Save name"
                                        x-bind:disabled="manageCategoriesSubmitting"
                                        x-on:click="saveCategoryRename(cat.id)"
                                        aria-label="Save category name"
                                    ><i class="ti ti-check" aria-hidden="true"></i></button>
                                    <button
                                        type="button"
                                        class="is-manage-categories-icon-btn"
                                        title="Cancel"
                                        x-bind:disabled="manageCategoriesSubmitting"
                                        x-on:click="cancelCategoryRename()"
                                        aria-label="Cancel rename"
                                    ><i class="ti ti-x" aria-hidden="true"></i></button>
                                </template>
                                <button
                                    type="button"
                                    class="is-manage-categories-icon-btn is-manage-categories-icon-btn--delete"
                                    title="Delete category"
                                    x-bind:disabled="manageCategoriesSubmitting || pendingDeleteCategory"
                                    x-bind:class="{ 'is-manage-categories-icon-btn--delete-blocked': cat.transactionCount > 0 }"
                                    x-on:click="requestDeleteCategory(cat)"
                                    aria-label="Delete category"
                                ><i class="ti ti-trash" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    </li>
                </template>
            </ul>
            <template x-if="manageCategoriesCustom.length === 0">
                <p class="is-manage-categories-empty">You have no custom categories for this type yet.</p>
            </template>
        </section>
    </div>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="manageCategoriesSubmitting"
            x-on:click="closeManageCategories()"
        >Done</button>
    </div>
</x-form-modal>
</div>
