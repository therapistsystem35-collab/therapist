@php
    use App\Domains\Finance\Support\CurrencyFormatter;

    $cssVer = @filemtime(public_path('css/filament/Admin/Pages/company-expenses.css')) ?: time();
    $paginator = $this->expenses;
    $expenseRowsById = $paginator
        ->getCollection()
        ->mapWithKeys(static function (\App\Domains\CompanyExpenses\Models\CompanyExpense $expense): array {
            return [
                (string) $expense->id => [
                    'id' => (int) $expense->id,
                    'expense_category_id' => (string) $expense->expense_category_id,
                    'category_name' => (string) ($expense->category?->name ?? ''),
                    'payee' => (string) $expense->payee,
                    'description' => (string) ($expense->description ?? ''),
                    'amount' => (string) $expense->amount,
                    'paid_at' => $expense->paid_at?->format('Y-m-d') ?? '',
                ],
            ];
        })
        ->all();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/company-expenses.css') }}?v={{ $cssVer }}" rel="stylesheet">
    @endpush

    <script
        type="application/json"
        id="company-expenses-rows-payload"
        wire:key="company-expenses-rows-{{ $paginator->pluck('id')->join('-') }}-{{ $paginator->currentPage() }}"
    >@json($expenseRowsById)</script>

    <div
        class="company-expenses-page"
        x-data="{
            createModalOpen: false,
            editModalOpen: false,
            deleteModalOpen: false,
            categoriesModalOpen: false,
            expenseCreateSubmitting: false,
            expenseEditSubmitting: false,
            expenseDeleteSubmitting: false,
            categoryCreateSubmitting: false,
            categoryEditSubmitting: false,
            categoryEditOpen: false,
            editingExpenseIdLocal: null,
            pendingDeleteExpenseId: null,
            pendingDeletePayee: '',
            editingCategoryIdLocal: null,
            editDraft: {
                expense_category_id: '',
                payee: '',
                description: '',
                amount: '',
                paid_at: '',
                category_name: '',
            },
            categoryEditDraft: { name: '', is_active: true },
            rowsById: {},
            syncRowsById() {
                var el = document.getElementById('company-expenses-rows-payload');
                if (!el || !el.textContent) return;
                try { this.rowsById = JSON.parse(el.textContent); } catch (e) {}
            },
            closeCreateExpenseModal() {
                if (this.expenseCreateSubmitting) return;
                this.createModalOpen = false;
                $wire.resetCreateForm();
            },
            closeCreateExpenseModalFromServer() {
                this.createModalOpen = false;
                this.expenseCreateSubmitting = false;
            },
            resetEditDraft() {
                this.editingExpenseIdLocal = null;
                this.editDraft = {
                    expense_category_id: '',
                    payee: '',
                    description: '',
                    amount: '',
                    paid_at: '',
                    category_name: '',
                };
            },
            openEditById(id) {
                var row = this.rowsById[String(id)] || this.rowsById[id];
                if (!row) return;
                this.editingExpenseIdLocal = Number(row.id);
                this.editDraft = {
                    expense_category_id: String(row.expense_category_id ?? ''),
                    payee: String(row.payee ?? ''),
                    description: String(row.description ?? ''),
                    amount: String(row.amount ?? ''),
                    paid_at: String(row.paid_at ?? ''),
                    category_name: String(row.category_name ?? ''),
                };
                this.editModalOpen = true;
            },
            closeEditExpenseModal() {
                if (this.expenseEditSubmitting) return;
                this.editModalOpen = false;
                this.resetEditDraft();
                $wire.resetEditForm();
            },
            closeEditExpenseModalFromServer() {
                this.editModalOpen = false;
                this.resetEditDraft();
            },
            openDeleteModal(id, payee) {
                this.pendingDeleteExpenseId = Number(id);
                this.pendingDeletePayee = String(payee ?? '');
                this.deleteModalOpen = true;
            },
            closeDeleteExpenseModal() {
                if (this.expenseDeleteSubmitting) return;
                this.deleteModalOpen = false;
                this.pendingDeleteExpenseId = null;
                this.pendingDeletePayee = '';
            },
            closeDeleteExpenseModalFromServer() {
                this.deleteModalOpen = false;
                this.pendingDeleteExpenseId = null;
                this.pendingDeletePayee = '';
                this.expenseDeleteSubmitting = false;
            },
            closeCategoriesModal() {
                this.categoriesModalOpen = false;
                this.categoryEditOpen = false;
                $wire.resetCategoryCreateForm();
                $wire.resetCategoryEditForm();
            },
            openEditCategory(id, name, isActive) {
                this.editingCategoryIdLocal = Number(id);
                this.categoryEditDraft = { name: String(name ?? ''), is_active: Boolean(isActive) };
                this.categoryEditOpen = true;
            },
            submitCreateExpense(formEl) {
                if (this.expenseCreateSubmitting || !formEl?.reportValidity()) return;
                this.expenseCreateSubmitting = true;
                $wire.createExpense().finally(() => { this.expenseCreateSubmitting = false; });
            },
            submitEditExpense(formEl) {
                if (this.expenseEditSubmitting || !formEl?.reportValidity() || !this.editingExpenseIdLocal) return;
                this.expenseEditSubmitting = true;
                $wire.submitEditExpenseFromClient(
                    Number(this.editingExpenseIdLocal),
                    {
                        expense_category_id: this.editDraft.expense_category_id,
                        payee: this.editDraft.payee,
                        description: this.editDraft.description,
                        amount: this.editDraft.amount,
                        paid_at: this.editDraft.paid_at,
                    },
                ).finally(() => { this.expenseEditSubmitting = false; });
            },
            confirmDeleteExpense() {
                if (this.expenseDeleteSubmitting || !this.pendingDeleteExpenseId) return;
                this.expenseDeleteSubmitting = true;
                $wire.confirmDeleteExpense(Number(this.pendingDeleteExpenseId))
                    .finally(() => { this.expenseDeleteSubmitting = false; });
            },
            submitCreateCategory() {
                if (this.categoryCreateSubmitting) return;
                this.categoryCreateSubmitting = true;
                $wire.createCategory().finally(() => { this.categoryCreateSubmitting = false; });
            },
            submitEditCategory() {
                if (this.categoryEditSubmitting || !this.editingCategoryIdLocal) return;
                this.categoryEditSubmitting = true;
                $wire.submitEditCategoryFromClient(Number(this.editingCategoryIdLocal), this.categoryEditDraft)
                    .finally(() => { this.categoryEditSubmitting = false; });
            },
        }"
        x-init="
            syncRowsById();
            const onRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:morph.updated', onRowsUpdated);
            document.addEventListener('livewire:navigated', onRowsUpdated);
        "
        x-on:close-create-expense-modal.window="closeCreateExpenseModalFromServer()"
        x-on:close-edit-expense-modal.window="closeEditExpenseModalFromServer()"
        x-on:close-delete-expense-modal.window="closeDeleteExpenseModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen || deleteModalOpen || categoriesModalOpen) ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Company Expenses"
            subtitle="Track TheraLink operating costs — hosting, subscriptions, contractors, and more."
        >
            <x-slot:actions>
                <button
                    type="button"
                    class="pcd-btn pcd-btn--ghost pcd-btn--section-edit"
                    x-on:click="categoriesModalOpen = true"
                >
                    <x-heroicon-o-tag class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                    <span class="pcd-btn__label">Categories</span>
                </button>
                <button
                    type="button"
                    class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                    x-on:click="createModalOpen = true"
                >
                    <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                    <span class="pcd-btn__label">Record expense</span>
                </button>
            </x-slot:actions>
        </x-ui.admin-page-header>

        <section class="company-expenses-page__panel" aria-label="Company expenses">
            <div class="company-expenses-page__toolbar" role="search" aria-label="Expense filters">
                <div class="company-expenses-page__filterbar">
                    <div class="company-expenses-page__filterbar-left">
                        <div class="company-expenses-page__filter company-expenses-page__filterbar-filter">
                            <label class="company-expenses-page__label" for="ce-filter-category">Category</label>
                            <select id="ce-filter-category" class="company-expenses-page__select" wire:model.live="draftCategoryFilter">
                                <option value="all">All categories</option>
                                @foreach ($this->activeCategories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="company-expenses-page__filter company-expenses-page__filterbar-filter">
                            <label class="company-expenses-page__label" for="ce-filter-preset">Paid date</label>
                            <select id="ce-filter-preset" class="company-expenses-page__select" wire:model.live="draftDatePreset">
                                <option value="all">All time</option>
                                <option value="last_7">Last 7 days</option>
                                <option value="last_30">Last 30 days</option>
                                <option value="last_90">Last 90 days</option>
                                <option value="custom">Custom range</option>
                            </select>
                        </div>

                        @if ($draftDatePreset === 'custom')
                            <div class="company-expenses-page__filter">
                                <label class="company-expenses-page__label" for="ce-date-from">From</label>
                                <input id="ce-date-from" type="date" class="company-expenses-page__input" wire:model.live="draftDateFrom">
                            </div>
                            <div class="company-expenses-page__filter">
                                <label class="company-expenses-page__label" for="ce-date-to">To</label>
                                <input id="ce-date-to" type="date" class="company-expenses-page__input" wire:model.live="draftDateTo">
                            </div>
                        @endif
                    </div>

                    <div class="company-expenses-page__filterbar-actions">
                        <span class="company-expenses-page__label company-expenses-page__label--spacer" aria-hidden="true">&nbsp;</span>
                        <div class="company-expenses-page__filter-actions">
                            <button type="button" class="pcd-btn pcd-btn--primary-sm" wire:click="applyFilters">Apply</button>
                            @if ($this->hasActiveFilters())
                                <button type="button" class="pcd-btn pcd-btn--ghost" wire:click="clearFilters">Clear</button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            @if ($paginator->isEmpty())
                <div class="company-expenses-page__empty">
                    <div class="company-expenses-page__empty-icon">
                        <x-heroicon-o-receipt-percent class="size-8 text-gray-400" />
                    </div>
                    <h3 class="company-expenses-page__empty-title">No expenses yet</h3>
                    <p class="company-expenses-page__empty-copy">Record your first operating expense to start tracking company costs.</p>
                </div>
            @else
                <div class="company-expenses-page__table-wrap">
                    <x-loading.table-overlay wire:target="applyFilters,clearFilters,gotoPage,createExpense,submitEditExpenseFromClient,confirmDeleteExpense" />
                    <table class="company-expenses-page__table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Payee</th>
                                <th class="company-expenses-page__col-amount">Amount</th>
                                <th>Paid</th>
                                <th class="company-expenses-page__actions-col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($paginator as $expense)
                                <tr wire:key="company-expense-row-{{ $expense->id }}">
                                    <td data-label="Category">
                                        <span class="company-expenses-page__badge company-expenses-page__badge--category">
                                            {{ $expense->category?->name ?? '—' }}
                                        </span>
                                    </td>
                                    <td data-label="Payee">
                                        <strong>{{ $expense->payee }}</strong>
                                        @if (filled($expense->description))
                                            <span class="company-expenses-page__description" title="{{ $expense->description }}">
                                                {{ \Illuminate\Support\Str::limit($expense->description, 60) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="company-expenses-page__col-amount" data-label="Amount">
                                        {{ CurrencyFormatter::format((float) $expense->amount, 'USD') }}
                                    </td>
                                    <td data-label="Paid">
                                        {{ $expense->paid_at?->format('M j, Y') ?? '—' }}
                                    </td>
                                    <td class="company-expenses-page__actions-col" data-label="Actions">
                                        <div class="company-expenses-page__row-actions" role="group" aria-label="Actions for {{ $expense->payee }}">
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--edit"
                                                x-on:click="openEditById({{ (int) $expense->id }})"
                                                aria-label="Edit {{ $expense->payee }}"
                                            >
                                                <x-heroicon-o-pencil class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--danger"
                                                x-on:click="openDeleteModal({{ (int) $expense->id }}, @js($expense->payee))"
                                                aria-label="Delete {{ $expense->payee }}"
                                            >
                                                <x-heroicon-o-trash class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($paginator->hasPages())
                    <div class="company-expenses-page__pagination">
                        {{ $paginator->links() }}
                    </div>
                @endif
            @endif
        </section>

        @include('filament.admin.pages.partials.create-company-expense-modal')
        @include('filament.admin.pages.partials.edit-company-expense-modal')
        @include('filament.admin.pages.partials.delete-company-expense-confirm')
        @include('filament.admin.pages.partials.manage-expense-categories-modal')
    </div>
</x-filament::page>
