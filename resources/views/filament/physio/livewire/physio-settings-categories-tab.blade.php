<div
    class="physio-settings-categories-island is-page"
    x-data="{
        livewireId: @js($this->getId()),
        categoryFormModalOpen: false,
        categoryDeleteModalOpen: false,
        categoryFormSubmitting: false,
        categoryDeleteSubmitting: false,
        showAllLockedCategories: { income: false, expense: false },

        wire() {
            return window.Livewire?.find(this.livewireId);
        },
        openAddCategoryModal() {
            var self = this;
            this.wire()?.resetCategoryFormForAdd().then(function () {
                self.categoryFormModalOpen = true;
            });
        },
        openEditCategoryModal(categoryId) {
            var self = this;
            this.wire()?.loadCategoryFormForEdit(Number(categoryId)).then(function () {
                if (! self.wire()?.categoryFormData?.id) {
                    return;
                }
                self.categoryFormModalOpen = true;
            });
        },
        closeCategoryFormModal() {
            if (this.categoryFormSubmitting) return;
            this.categoryFormModalOpen = false;
            this.wire()?.resetCategoryForm();
        },
        closeCategoryFormModalFromServer() {
            this.categoryFormModalOpen = false;
        },
        submitCategoryForm(formEl) {
            if (this.categoryFormSubmitting || !formEl || !formEl.reportValidity()) return;
            this.categoryFormSubmitting = true;
            var self = this;
            Promise.resolve(this.wire()?.saveCategoryForm()).finally(function () {
                self.categoryFormSubmitting = false;
            });
        },
        openCategoryDeleteModal(categoryId, name) {
            this.categoryDeleteModalOpen = true;
            this.wire()?.openDeleteCategoryModal(Number(categoryId), name);
        },
        closeCategoryDeleteModal() {
            if (this.categoryDeleteSubmitting) return;
            this.categoryDeleteModalOpen = false;
            this.wire()?.resetDeleteCategoryModal();
        },
        closeCategoryDeleteModalFromServer() {
            this.categoryDeleteModalOpen = false;
        },
        confirmDeleteCategory() {
            if (this.categoryDeleteSubmitting) return;
            this.categoryDeleteSubmitting = true;
            var self = this;
            Promise.resolve(this.wire()?.deleteCustomCategory()).finally(function () {
                self.categoryDeleteSubmitting = false;
            });
        },
    }"
    x-on:close-category-form-modal.window="closeCategoryFormModalFromServer()"
    x-on:close-category-delete-modal.window="closeCategoryDeleteModalFromServer()"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('physio-settings-categories', (categoryFormModalOpen || categoryDeleteModalOpen))"
>
    <div class="tm-settings-workspace">
        <div class="tm-settings-main">
            @include('filament.physio.pages.finance.partials.categories-section')
        </div>
    </div>

    @include('filament.physio.pages.finance.partials.category-form-modal')
    @include('filament.physio.pages.finance.partials.category-delete-modal')
</div>
