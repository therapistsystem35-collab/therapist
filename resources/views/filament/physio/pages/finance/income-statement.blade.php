<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Physio/Pages/income-statement.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/income-statement.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ @filemtime(public_path('css/filament/shared/pagination-footer.css')) }}" rel="stylesheet">

    @php
        $sd        = $statementData;
        $series    = $sd['series'] ?? [];
        $breakdown = $sd['expenseBreakdown'] ?? [];
        $hasSeriesData = collect($series)->sum(
            static fn (array $row): float => (float) ($row['income'] ?? 0) + (float) ($row['expense'] ?? 0),
        ) > 0;

        // Build chart payload
        $chartPayload = [
            'series'    => $series,
            'breakdown' => $breakdown,
            'hasSeriesData' => $hasSeriesData,
        ];

        // Donut palette (cycles by index)
        $palette = ['#1a7abf','#2db89a','#f59e0b','#e07b54','#8b5cf6','#ec4899','#14b8a6','#6366f1','#f97316','#84cc16'];
    @endphp

    <script>
        window.financeTransactionPayload = @js($transactionsById);
        window.financeAllCategoriesByType = @js($allCategoriesByType);
    </script>

    <div
        class="is-page"
        x-data="{
            editModalOpen: false,
            deleteModalOpen: false,
            manageCategoriesOpen: false,
            transactionCreateSubmitting: false,
            transactionEditSubmitting: false,
            transactionDeleteSubmitting: false,
            manageCategoriesSubmitting: false,

            editingIdLocal: null,
            manageCategoriesList: [],
            manageCategoriesType: 'income',
            editingCategoryId: null,
            editingCategoryName: '',
            pendingDeleteCategory: null,
            categoryDeleteBlockedMessage: null,
            editDraft: {
                type: 'income',
                transactionCategoryId: '',
                description: '',
                amount: '',
                transactionDate: '',
                newCategoryName: '',
                showNewCategory: false,
            },
            deletingName: '',
            rowsById: window.financeTransactionPayload || {},
            allCategoriesByType: window.financeAllCategoriesByType || { income: [], expense: [] },

            stripAmountInput(val) {
                val = String(val || '').replace(/,/g, '');
                var match = val.match(/^\d*\.?\d{0,2}/);
                return match ? match[0] : '';
            },
            formatAmountDisplay(val) {
                val = this.stripAmountInput(val);
                if (!val) return '';
                var parts = val.split('.');
                parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                return parts.length > 1 ? parts[0] + '.' + parts[1] : parts[0];
            },
            onCreateAmountInput(ev) {
                var raw = this.stripAmountInput(ev.target.value);
                ev.target.value = this.formatAmountDisplay(raw);
                $wire.set('createData.amount', raw);
            },
            onCreateAmountBlur(ev) {
                var raw = this.stripAmountInput(ev.target.value);
                ev.target.value = this.formatAmountDisplay(raw);
                $wire.set('createData.amount', raw);
            },

            openEditModal(row) {
                if (!row || !row.id) return;
                this.editingIdLocal = Number(row.id);
                this.editDraft = {
                    type: row.type || 'income',
                    transactionCategoryId: String(row.transactionCategoryId || ''),
                    description: row.description || '',
                    amount: this.formatAmountDisplay(String(row.amount || '')),
                    transactionDate: row.transactionDate || '',
                    newCategoryName: '',
                    showNewCategory: false,
                };
                this.allCategoriesByType = window.financeAllCategoriesByType || this.allCategoriesByType;
                this.editModalOpen = true;
            },
            openEditById(id) {
                var rows = window.financeTransactionPayload || this.rowsById || {};
                var key = String(id);
                var row = rows[key] || rows[id];
                if (!row) return;
                this.openEditModal(row);
            },
            closeEditModal() {
                if (this.transactionEditSubmitting) return;
                this.editModalOpen = false;
                this.editDraft = { type: 'income', transactionCategoryId: '', description: '', amount: '', transactionDate: '', newCategoryName: '', showNewCategory: false };
                $wire.resetEditForm();
            },
            closeEditModalFromServer() {
                this.editModalOpen = false;
                this.editDraft = { type: 'income', transactionCategoryId: '', description: '', amount: '', transactionDate: '', newCategoryName: '', showNewCategory: false };
            },
            submitEditTransaction(formEl) {
                if (this.transactionEditSubmitting || !formEl || !formEl.reportValidity() || !this.editingIdLocal) return;
                this.transactionEditSubmitting = true;
                var self = this;
                $wire.submitEditTransactionFromClient(Number(this.editingIdLocal), Object.assign({}, this.editDraft, {
                    amount: this.stripAmountInput(this.editDraft.amount),
                }))
                    .finally(function () { self.transactionEditSubmitting = false; });
            },

            openDeleteModal(id, name) {
                this.deletingName = name;
                this.deleteModalOpen = true;
                $wire.openDeleteModal(id);
            },
            closeDeleteModal() {
                if (this.transactionDeleteSubmitting) return;
                this.deleteModalOpen = false;
                this.deletingName = '';
            },
            closeDeleteModalFromServer() {
                this.deleteModalOpen = false;
                this.deletingName = '';
            },
            confirmDelete() {
                if (this.transactionDeleteSubmitting) return;
                this.transactionDeleteSubmitting = true;
                var self = this;
                $wire.deleteTransaction().finally(function () { self.transactionDeleteSubmitting = false; });
            },

            editCategoriesForType() {
                return this.allCategoriesByType[this.editDraft.type] || [];
            },
            onFinanceCategoryAdded(ev) {
                if (ev && ev.type && ev.id && ev.name) {
                    if (!this.allCategoriesByType[ev.type]) this.allCategoriesByType[ev.type] = [];
                    this.allCategoriesByType[ev.type].push({ id: ev.id, name: ev.name });
                    window.financeAllCategoriesByType = this.allCategoriesByType;
                }
            },
            onFinanceCategoriesChanged(ev) {
                if (ev && ev.allCategoriesByType) {
                    window.financeAllCategoriesByType = ev.allCategoriesByType;
                    this.allCategoriesByType = ev.allCategoriesByType;
                }
                if (ev && ev.deletedCategoryId) {
                    var deletedId = String(ev.deletedCategoryId);
                    if (String(this.editDraft.transactionCategoryId) === deletedId) {
                        this.editDraft.transactionCategoryId = '';
                    }
                }
                if (this.manageCategoriesOpen) {
                    this.syncManageCategoriesFromWire();
                }
            },
            get manageCategoriesTypeLabel() {
                return this.manageCategoriesType === 'expense' ? 'Expense' : 'Income';
            },
            get manageCategoriesSystem() {
                return (this.manageCategoriesList || []).filter(function (c) { return c.isSystem; });
            },
            get manageCategoriesCustom() {
                return (this.manageCategoriesList || []).filter(function (c) { return !c.isSystem; });
            },
            openManageCategories() {
                var self = this;
                this.manageCategoriesType = $wire.createData.type || 'income';
                this.editingCategoryId = null;
                this.editingCategoryName = '';
                this.pendingDeleteCategory = null;
                this.categoryDeleteBlockedMessage = null;
                $wire.loadManageCategories().then(function () {
                    self.syncManageCategoriesFromWire();
                    self.manageCategoriesOpen = true;
                });
            },
            syncManageCategoriesFromWire() {
                this.manageCategoriesList = Array.isArray($wire.manageCategories)
                    ? JSON.parse(JSON.stringify($wire.manageCategories))
                    : [];
            },
            closeManageCategories() {
                if (this.manageCategoriesSubmitting) return;
                this.manageCategoriesOpen = false;
                this.editingCategoryId = null;
                this.editingCategoryName = '';
                this.pendingDeleteCategory = null;
                this.categoryDeleteBlockedMessage = null;
                $wire.resetManageCategories();
            },
            closeManageCategoriesFromServer() {
                this.manageCategoriesOpen = false;
                this.editingCategoryId = null;
                this.editingCategoryName = '';
                this.pendingDeleteCategory = null;
                this.categoryDeleteBlockedMessage = null;
                $wire.resetManageCategories();
            },
            onFinanceCategoryDeleteBlocked(ev) {
                if (ev && ev.message) {
                    this.categoryDeleteBlockedMessage = ev.message;
                    this.pendingDeleteCategory = null;
                }
            },
            startCategoryRename(cat) {
                this.editingCategoryId = cat.id;
                this.editingCategoryName = cat.name;
            },
            cancelCategoryRename() {
                this.editingCategoryId = null;
                this.editingCategoryName = '';
            },
            saveCategoryRename(categoryId) {
                if (this.manageCategoriesSubmitting) return;
                var name = (this.editingCategoryName || '').trim();
                if (!name) return;
                this.manageCategoriesSubmitting = true;
                var self = this;
                $wire.renameCustomCategory(Number(categoryId), name)
                    .finally(function () { self.manageCategoriesSubmitting = false; });
            },
            requestDeleteCategory(cat) {
                if (this.manageCategoriesSubmitting) return;
                this.pendingDeleteCategory = null;
                if (cat.transactionCount > 0) {
                    this.categoryDeleteBlockedMessage = 'Cannot be deleted — this category has transactions.';
                    return;
                }
                this.categoryDeleteBlockedMessage = null;
                this.pendingDeleteCategory = { id: cat.id, name: cat.name };
            },
            cancelDeleteCategory() {
                if (this.manageCategoriesSubmitting) return;
                this.pendingDeleteCategory = null;
            },
            confirmDeleteCategory() {
                if (this.manageCategoriesSubmitting || !this.pendingDeleteCategory) return;
                var self = this;
                var categoryId = Number(this.pendingDeleteCategory.id);
                this.manageCategoriesSubmitting = true;
                this.categoryDeleteBlockedMessage = null;
                $wire.deleteCustomCategory(categoryId)
                    .finally(function () {
                        self.manageCategoriesSubmitting = false;
                        if (!self.categoryDeleteBlockedMessage) {
                            self.pendingDeleteCategory = null;
                        }
                    });
            },
            submitCreateTransaction(formEl) {
                if (this.transactionCreateSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                var amountEl = formEl.querySelector('#is-create-amount');
                if (amountEl) {
                    $wire.set('createData.amount', this.stripAmountInput(amountEl.value));
                }
                this.transactionCreateSubmitting = true;
                var self = this;
                $wire.saveTransaction().finally(function () { self.transactionCreateSubmitting = false; });
            },
        }"
        x-on:close-edit-transaction-modal.window="closeEditModalFromServer()"
        x-on:close-delete-transaction-modal.window="closeDeleteModalFromServer()"
        x-on:finance-category-added.window="onFinanceCategoryAdded($event.detail)"
        x-on:finance-categories-changed.window="onFinanceCategoriesChanged($event.detail)"
        x-on:close-manage-categories-modal.window="closeManageCategoriesFromServer()"
        x-on:finance-category-delete-blocked.window="onFinanceCategoryDeleteBlocked($event.detail)"
        x-effect="document.body.style.overflow = (editModalOpen || deleteModalOpen || manageCategoriesOpen) ? 'hidden' : ''"
    >
        <header class="is-page__header">
            <div>
                <h1 class="is-page__title">Income Statement</h1>
                <p class="is-page__subtitle">Track income, expenses, and profitability over time.</p>
            </div>
        </header>

        <div class="is-toolbar">
            <div class="is-toolbar-main">
            <div class="is-period-pills">
                <button
                    type="button"
                    class="{{ $period === 'weekly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                    wire:click="setPeriod('weekly')"
                >Weekly</button>
                <button
                    type="button"
                    class="{{ $period === 'monthly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                    wire:click="setPeriod('monthly')"
                >Monthly</button>
                <button
                    type="button"
                    class="{{ $period === 'yearly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                    wire:click="setPeriod('yearly')"
                >Yearly</button>
            </div>

            <div class="is-date-range">
                <label for="is-date-from">From</label>
                <input type="date" id="is-date-from" wire:model.live="dateFrom" aria-label="From date">
                <span>to</span>
                <input type="date" id="is-date-to" wire:model.live="dateTo" aria-label="To date">
                @if (!blank($dateFrom) && !blank($dateTo))
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--section-edit" wire:click="clearDateRange">
                        <span class="pcd-btn__label">Clear</span>
                    </button>
                @endif
            </div>
            </div>

            <div class="is-toolbar-actions">
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                    wire:click="exportPdf"
                    wire:loading.attr="disabled"
                    wire:target="exportPdf"
                >
                    <x-physio.icon name="file-text" class="pcd-icon pcd-icon--sm" wire:loading.remove wire:target="exportPdf" aria-hidden="true" />
                    <span class="pcd-btn__label" wire:loading.remove wire:target="exportPdf">Export PDF</span>
                    <span class="pcd-btn__label" wire:loading wire:target="exportPdf">Generating…</span>
                </button>
            </div>
        </div>

        {{-- Stat cards — totals served from getCachedStatCardTotals() only --}}
        <div
            class="is-stat-grid"
            wire:loading.class="opacity-60"
            wire:target="setPeriod, clearDateRange, saveTransaction, deleteTransaction, submitEditTransactionFromClient, dateFrom, dateTo"
        >
            <div class="is-stat-card">
                <div class="is-stat-icon" style="background:#eaf3de;">
                    <i class="ti ti-trending-up" style="color:#3b6d11;" aria-hidden="true"></i>
                </div>
                <div>
                    <p class="is-stat-label">Total Revenue</p>
                    <p class="is-stat-value">{{ $formatter::format((float) ($sd['totalRevenue'] ?? 0), $currency, $lbpRate) }}</p>
                </div>
            </div>
            <div class="is-stat-card">
                <div class="is-stat-icon" style="background:#fcebeb;">
                    <i class="ti ti-trending-down" style="color:#a32d2d;" aria-hidden="true"></i>
                </div>
                <div>
                    <p class="is-stat-label">Total Expenses</p>
                    <p class="is-stat-value">{{ $formatter::format((float) ($sd['totalExpenses'] ?? 0), $currency, $lbpRate) }}</p>
                </div>
            </div>
            <div class="is-stat-card">
                <div class="is-stat-icon" style="background:#e6f1fb;">
                    <i class="ti ti-cash" style="color:#1a7abf;" aria-hidden="true"></i>
                </div>
                <div>
                    <p class="is-stat-label">Net Profit</p>
                    <p class="is-stat-value" style="{{ ($sd['netProfit'] ?? 0) >= 0 ? 'color:#16a34a' : 'color:#dc2626' }}">
                        {{ $formatter::format((float) ($sd['netProfit'] ?? 0), $currency, $lbpRate) }}
                    </p>
                    @if (($sd['marginPercent'] ?? 0) != 0 || ($sd['totalRevenue'] ?? 0) > 0)
                        <p class="is-stat-sub">{{ number_format((float) ($sd['marginPercent'] ?? 0), 1) }}% margin</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- ── Quick Entry card ───────────────────────────────────────────── --}}
        <div class="is-card is-entry-card">
            <h2 class="is-card-title" style="margin-bottom:16px;">Quick Entry</h2>
            <form x-on:submit.prevent="submitCreateTransaction($el)">
                <fieldset class="is-form-grid" x-bind:disabled="transactionCreateSubmitting" style="border:none;padding:0;margin:0;">
                    {{-- Type --}}
                    <div class="is-field is-field--type">
                        <label for="is-create-type">Type <span style="color:#dc2626">*</span></label>
                        <select
                            id="is-create-type"
                            class="is-input @error('createData.type') is-invalid @enderror"
                            required
                            wire:model.live="createData.type"
                        >
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                        </select>
                        @error('createData.type')<span class="is-error">{{ $message }}</span>@enderror
                    </div>

                    {{-- Category --}}
                    <div @class([
                        'is-field is-field--category',
                        'is-field--category-expanded' => $createData['transactionCategoryId'] === 'new' || ($createData['showNewCategory'] ?? false),
                    ])>
                        <div class="is-field-label-row">
                            <label for="is-create-cat">Category <span style="color:#dc2626">*</span></label>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                                x-on:click="openManageCategories()"
                            >
                                <span class="pcd-btn__label">Manage</span>
                            </button>
                        </div>
                        <select
                            id="is-create-cat"
                            class="is-input @error('createData.transactionCategoryId') is-invalid @enderror"
                            required
                            wire:model.live="createData.transactionCategoryId"
                        >
                            <option value="">Select…</option>
                            @foreach ($createCategories as $cat)
                                <option value="{{ $cat['id'] }}">{{ $cat['name'] }}</option>
                            @endforeach
                            <option value="new">+ Add new category</option>
                        </select>
                        @error('createData.transactionCategoryId')<span class="is-error">{{ $message }}</span>@enderror
                        @if ($createData['transactionCategoryId'] === 'new' || ($createData['showNewCategory'] ?? false))
                            <div class="is-form-extra-row is-form-extra-row--inline">
                                <label for="is-create-new-cat" class="is-form-extra-row__label">New category name</label>
                                <div class="is-new-category-row">
                                    <input
                                        id="is-create-new-cat"
                                        type="text"
                                        class="is-input"
                                        placeholder="Enter category name"
                                        wire:model.blur="createData.newCategoryName"
                                        maxlength="100"
                                    >
                                    <button
                                        type="button"
                                        class="pcd-btn pcd-btn--primary pcd-btn--primary-sm pcd-btn--section-edit"
                                        wire:click="addNewCategoryInCreate"
                                        wire:loading.attr="disabled"
                                        wire:target="addNewCategoryInCreate"
                                    >
                                        <span class="pcd-btn__label">Add</span>
                                    </button>
                                </div>
                                @error('newCategoryName')<span class="is-error">{{ $message }}</span>@enderror
                            </div>
                        @endif
                    </div>

                    {{-- Description --}}
                    <div class="is-field is-field--desc">
                        <label for="is-create-desc">Description</label>
                        <input
                            id="is-create-desc"
                            type="text"
                            class="is-input @error('createData.description') is-invalid @enderror"
                            maxlength="255"
                            placeholder="e.g. Session payment / Rent"
                            wire:model.blur="createData.description"
                        >
                        @error('createData.description')<span class="is-error">{{ $message }}</span>@enderror
                    </div>

                    {{-- Amount --}}
                    <div class="is-field is-field--amount">
                        <label for="is-create-amount">
                            Amount
                            @if ($currency === 'LBP')
                                <span style="font-weight:400;color:#9ca3af;">(L.L)</span>
                            @else
                                <span style="font-weight:400;color:#9ca3af;">($)</span>
                            @endif
                            <span style="color:#dc2626">*</span>
                        </label>
                        <input
                            id="is-create-amount"
                            type="text"
                            inputmode="decimal"
                            class="is-input @error('createData.amount') is-invalid @enderror"
                            required
                            x-on:input="onCreateAmountInput($event)"
                            x-on:blur="onCreateAmountBlur($event)"
                            x-on:finance-create-amount-reset.window="$el.value = ''"
                        >
                        @error('createData.amount')<span class="is-error">{{ $message }}</span>@enderror
                    </div>

                    {{-- Date --}}
                    <div class="is-field is-field--date">
                        <label for="is-create-date">Date <span style="color:#dc2626">*</span></label>
                        <input
                            id="is-create-date"
                            type="date"
                            class="is-input @error('createData.transactionDate') is-invalid @enderror"
                            required
                            wire:model.blur="createData.transactionDate"
                        >
                        @error('createData.transactionDate')<span class="is-error">{{ $message }}</span>@enderror
                    </div>

                    {{-- Submit --}}
                    <div class="is-field is-field--submit">
                        <button type="submit" class="pcd-btn pcd-btn--primary pcd-btn--section-edit" x-bind:disabled="transactionCreateSubmitting">
                            <x-loading.busy-button alpine-busy="transactionCreateSubmitting" idle-label="Save" busy-label="Saving…" />
                        </button>
                    </div>
                </fieldset>
            </form>
        </div>

        {{-- ── Charts row ────────────────────────────────────────────────── --}}
        <div class="is-two-col">
            {{-- Revenue vs Expenses line chart --}}
            <div class="is-card">
                <span class="is-card-eyebrow">Trend</span>
                <h2 class="is-card-title">Revenue vs Expenses</h2>
                <div class="is-legend">
                    <span class="is-legend-swatch" style="background:#2db89a;"></span> Revenue
                    &nbsp;·&nbsp;
                    <span class="is-legend-swatch" style="background:#e07b54;"></span> Expenses
                </div>
                @if ($hasSeriesData)
                    <div class="is-chart-series-wrap" wire:ignore wire:key="is-series-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $hasSeriesData ? 'data' : 'empty' }}">
                        <canvas id="is-chart-series"></canvas>
                    </div>
                @else
                    <div class="is-chart-empty is-chart-series-wrap">
                        <div class="is-empty-state">
                            <i class="ti ti-chart-line-off" aria-hidden="true"></i>
                            <p>No transactions in this period</p>
                            <p class="sub">Add income or expense entries to see the trend.</p>
                        </div>
                    </div>
                @endif
            </div>

            {{-- Expense Breakdown donut --}}
            <div class="is-card">
                <span class="is-card-eyebrow">Breakdown</span>
                <h2 class="is-card-title">Expense Breakdown</h2>
                @if (!empty($breakdown))
                    <div class="is-chart-donut-wrap">
                        <div class="is-chart-donut-canvas" wire:ignore>
                            <canvas id="is-chart-donut"></canvas>
                        </div>
                        <div class="is-donut-center">
                            <span class="is-donut-center-label">Total Expenses</span>
                            <span class="is-donut-center-value">{{ $formatter::format((float) ($sd['totalExpenses'] ?? 0), $currency, $lbpRate) }}</span>
                        </div>
                    </div>
                    <div class="is-donut-legend">
                        @foreach ($breakdown as $i => $row)
                            <div class="is-donut-legend-item">
                                <span class="is-donut-legend-swatch" style="background:{{ $palette[$i % count($palette)] }};"></span>
                                <span class="is-donut-legend-name">{{ $row['category'] }}</span>
                                <span class="is-donut-legend-val">{{ $formatter::format((float) $row['total'], $currency, $lbpRate) }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="is-empty-state is-chart-donut-empty">
                        <i class="ti ti-chart-donut-off" aria-hidden="true"></i>
                        <p>No expense data yet.</p>
                        <p class="sub">Add expense transactions to see the breakdown.</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- ── Transactions table ─────────────────────────────────────────── --}}
        <div class="is-card is-table-card">
            <div class="is-table-header">
                <div>
                    <h2 class="is-card-title">Transactions</h2>
                    <p class="sub" style="margin-top:4px;">{{ $periodRangeLabel }}</p>
                </div>
            </div>

            @if ($transactions->isEmpty())
                <div class="is-empty-state">
                    <i class="ti ti-receipt-off" aria-hidden="true"></i>
                    <p>No transactions in this period.</p>
                    <p class="sub">Add a transaction using the form above or change the period filter.</p>
                </div>
            @else
                <p class="is-table-scroll-hint">Swipe horizontally to see all columns</p>
                <div class="is-table-scroll">
                <table class="is-table" aria-label="Transactions">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Credit (Income)</th>
                            <th>Debit (Expense)</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $tx)
                            @php
                                $txType = $tx->type instanceof \App\Domains\Finance\Enums\TransactionType
                                    ? $tx->type->value
                                    : (string) $tx->type;
                                $txDesc = $tx->description ?? $tx->category?->name ?? '—';
                                $txDate = $tx->transaction_date instanceof \Carbon\Carbon
                                    ? $tx->transaction_date->format('M d, Y')
                                    : \Carbon\Carbon::parse($tx->transaction_date)->format('M d, Y');
                                $txAmount = (float) $tx->amount;
                            @endphp
                            <tr>
                                <td data-label="Date">{{ $txDate }}</td>
                                <td data-label="Description">
                                    <span>{{ $txDesc }}</span>
                                    @if ($tx->description && $tx->category)
                                        <br><span class="is-table-category-sub">{{ $tx->category->name }}</span>
                                    @endif
                                </td>
                                <td data-label="Credit">
                                    @if ($txType === 'income')
                                        <span class="is-amount-credit">+{{ $formatter::format($txAmount, $currency, $lbpRate) }}</span>
                                    @else
                                        <span class="is-amount-null">—</span>
                                    @endif
                                </td>
                                <td data-label="Debit">
                                    @if ($txType === 'expense')
                                        <span class="is-amount-debit">-{{ $formatter::format($txAmount, $currency, $lbpRate) }}</span>
                                    @else
                                        <span class="is-amount-null">—</span>
                                    @endif
                                </td>
                                <td data-label="Actions">
                                    <div class="is-table-actions">
                                        <button
                                            type="button"
                                            class="pcd-icon-btn pcd-icon-btn--edit"
                                            title="Edit"
                                            x-on:click.stop="openEditById({{ (int) $tx->id }})"
                                            aria-label="Edit transaction"
                                        >
                                            <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            class="pcd-icon-btn pcd-icon-btn--danger"
                                            title="Delete"
                                            x-on:click.stop="openDeleteModal({{ (int) $tx->id }}, @js($txDesc))"
                                            aria-label="Delete transaction"
                                        >
                                            <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <div class="is-pagination-wrap">
                <x-ui.pagination-footer
                    :total="$this->transactionCount"
                    :per-page="20"
                    :current-page="$this->currentPage"
                    :has-more="$transactions->hasMorePages()"
                    :has-prev="$transactions->previousCursor() !== null"
                    :next-cursor="$transactions->nextCursor()?->encode() ?? ''"
                    :prev-cursor="$transactions->previousCursor()?->encode() ?? ''"
                    on-next="nextPage"
                    on-prev="prevPage"
                    label="transactions"
                />
                </div>
            @endif
        </div>

        {{-- ── Edit Transaction Modal (Alpine draft, wire:ignore) ─────────── --}}
        <div wire:ignore>
            @include('filament.physio.pages.finance.partials.edit-transaction-modal')
        </div>

        @include('filament.physio.pages.finance.partials.manage-categories-modal')

        {{-- ── Delete Transaction Confirm Modal ──────────────────────────── --}}
        <x-confirm-modal
            title="Delete Transaction"
            alpine-show="deleteModalOpen"
            lock-when="transactionDeleteSubmitting"
            alpine-close-method="closeDeleteModal"
        >
            <p style="font-size:14px;color:#374151;">
                Are you sure you want to delete
                <strong x-text="deletingName"></strong>?
                This action cannot be undone.
            </p>
            <div class="tm-footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="transactionDeleteSubmitting"
                    x-on:click="closeDeleteModal()"
                >Cancel</button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    style="background:#dc2626;"
                    x-bind:disabled="transactionDeleteSubmitting"
                    x-on:click="confirmDelete()"
                >
                    <x-loading.busy-button alpine-busy="transactionDeleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                </button>
            </div>
        </x-confirm-modal>

        {{-- ── Chart payload ───────────────────────────────────────────────── --}}
        <script type="application/json" id="is-chart-payload" wire:key="is-charts-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ md5(json_encode($chartPayload)) }}">
            @json($chartPayload)
        </script>

        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">
        <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
        @script
        <script>
        (function () {
            var chartInstances = {};
            var PALETTE = [
                '#1a7abf','#2db89a','#f59e0b','#e07b54',
                '#8b5cf6','#ec4899','#14b8a6','#6366f1',
                '#f97316','#84cc16'
            ];

            function destroyCharts() {
                Object.keys(chartInstances).forEach(function (k) {
                    if (chartInstances[k]) {
                        chartInstances[k].destroy();
                    }
                });
                chartInstances = {};
            }

            function buildCharts() {
                // Chart.js may not have loaded yet (CDN) — bail silently, retry below
                if (typeof Chart === 'undefined') { return; }

                destroyCharts();

                var el = document.getElementById('is-chart-payload');
                if (!el) { return; }

                var payload;
                try {
                    payload = JSON.parse(el.textContent || el.innerText);
                } catch (e) {
                    return;
                }

                var series    = payload.series    || [];
                var breakdown = payload.breakdown || [];
                var hasSeriesData = payload.hasSeriesData === true;

                var labels      = series.map(function (r) { return r.label; });
                var incomeData  = series.map(function (r) { return Number(r.income)  || 0; });
                var expenseData = series.map(function (r) { return Number(r.expense) || 0; });

                // ── Revenue vs Expenses area chart ──────────────────────────────────
                var seriesCanvas = document.getElementById('is-chart-series');
                if (seriesCanvas && hasSeriesData && series.length > 0) {
                    chartInstances['series'] = new Chart(seriesCanvas, {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [
                                {
                                    label: 'Revenue',
                                    data: incomeData,
                                    borderColor: '#2db89a',
                                    backgroundColor: 'rgba(45,184,154,0.08)',
                                    fill: true,
                                    tension: 0.35,
                                    pointRadius: labels.length <= 12 ? 4 : 2,
                                    pointHoverRadius: 6,
                                    borderWidth: 2,
                                },
                                {
                                    label: 'Expenses',
                                    data: expenseData,
                                    borderColor: '#e07b54',
                                    backgroundColor: 'rgba(224,123,84,0.08)',
                                    fill: true,
                                    tension: 0.35,
                                    pointRadius: labels.length <= 12 ? 4 : 2,
                                    pointHoverRadius: 6,
                                    borderWidth: 2,
                                },
                            ],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { display: false },
                                title:  { display: false },
                                tooltip: {
                                    position: 'nearest',
                                    caretPadding: 10,
                                    padding: 10,
                                    displayColors: true,
                                },
                            },
                            scales: {
                                x: {
                                    grid:   { display: false },
                                    border: { display: false },
                                },
                                y: {
                                    beginAtZero: true,
                                    border: { display: false },
                                    grid:   { color: 'rgba(0,0,0,0.05)' },
                                    ticks:  { padding: 6 },
                                },
                            },
                        },
                    });
                }

                // ── Expense Breakdown donut ──────────────────────────────────────────
                var donutCanvas = document.getElementById('is-chart-donut');
                if (donutCanvas && breakdown.length > 0) {
                    var donutLabels = breakdown.map(function (r) { return r.category; });
                    var donutData   = breakdown.map(function (r) { return Number(r.total) || 0; });
                    var donutColors = breakdown.map(function (_, i) {
                        return PALETTE[i % PALETTE.length];
                    });
                    chartInstances['donut'] = new Chart(donutCanvas, {
                        type: 'doughnut',
                        data: {
                            labels: donutLabels,
                            datasets: [{
                                data: donutData,
                                backgroundColor: donutColors,
                                borderWidth: 2,
                                borderColor: '#ffffff',
                                hoverOffset: 4,
                            }],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            cutout: '68%',
                            plugins: {
                                legend: { display: false },
                                title:  { display: false },
                                tooltip: {
                                    callbacks: {
                                        label: function (ctx) {
                                            return ' ' + ctx.label + ': ' +
                                                ctx.parsed.toLocaleString(undefined, {
                                                    minimumFractionDigits: 2,
                                                    maximumFractionDigits: 2,
                                                });
                                        },
                                    },
                                },
                            },
                        },
                    });
                }
            }

            // ── Guaranteed post-mount init (Livewire 3 runs after component mount)
            // Chart.js CDN loads synchronously above this block, but guard anyway.
            if (typeof Chart !== 'undefined') {
                buildCharts();
            } else {
                // CDN not yet parsed (should not happen with sync tag, but be safe)
                window.addEventListener('load', buildCharts, { once: true });
            }

            // ── Filter changes / period switches ────────────────────────────────────
            // $wire.on fires after each Livewire update
            // that dispatches 'finance-charts-updated' from loadStatement()
            $wire.on('finance-charts-updated', function () {
                // Small tick to let Livewire morph #is-chart-payload before we read it
                setTimeout(buildCharts, 30);
            });

        })();
        </script>
        @endscript
    </div>
</x-filament::page>
