<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')

    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/income-statement.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/income-statement.css')) }}" rel="stylesheet">
    @endpush

    @php
        $sd        = $statementData;
        $series    = $sd['series'] ?? [];
        $breakdown = $sd['expenseBreakdown'] ?? [];
        $hasSeriesData = collect($series)->sum(
            static fn (array $row): float => (float) ($row['income'] ?? 0) + (float) ($row['expense'] ?? 0),
        ) > 0;

        // Build chart payload
        $chartPayload = [
            'series'          => $series,
            'breakdown'       => $breakdown,
            'hasSeriesData'   => $hasSeriesData,
            'displayCurrency' => $displayCurrency,
            'lbpRate'         => $lbpRate,
        ];

        // Donut palette (cycles by index)
        $palette = ['#1a6b9e','#155a7f','#f59e0b','#e07b54','#8b5cf6','#ec4899','#14b8a6','#6366f1','#f97316','#84cc16'];
    @endphp

    <script
        type="application/json"
        id="finance-transactions-rows-payload"
        wire:key="finance-tx-rows-{{ collect($transactionsById)->keys()->join('-') }}-{{ count($transactionsById) }}-{{ $displayCurrency }}"
    >@json($transactionsById)</script>
    <script
        type="application/json"
        id="finance-categories-by-type-payload"
        wire:key="finance-cats-{{ md5(json_encode($allCategoriesByType)) }}"
    >@json($allCategoriesByType)</script>

    <div
        class="is-page"
        x-on:is-charts-mounted.window="chartsBooting = false"
        x-data="{
            chartsBooting: true,
            editModalOpen: false,
            deleteModalOpen: false,
            categoryFormModalOpen: false,
            categoryDeleteModalOpen: false,
            transactionCreateSubmitting: false,
            transactionEditSubmitting: false,
            transactionDeleteSubmitting: false,
            categoryFormSubmitting: false,
            categoryDeleteSubmitting: false,
            showAllLockedCategories: { income: false, expense: false },
            activeView: 'analytics',
            createTransactionModalOpen: false,

            setIncomeView(view) {
                this.activeView = view;
                if (view === 'analytics') {
                    this.$nextTick(function () {
                        setTimeout(function () {
                            window.dispatchEvent(new CustomEvent('is-charts-resize'));
                        }, 220);
                    });
                }
            },

            editingIdLocal: null,
            editDraft: {
                type: 'income',
                transactionCategoryId: '',
                description: '',
                amount: '',
                transactionDate: '',
            },
            deletingName: '',
            displayCurrency: @js($displayCurrency),
            rowsById: {},
            allCategoriesByType: { income: [], expense: [] },

            parseJsonPayload(elId) {
                var el = document.getElementById(elId);
                if (!el || !el.textContent) return null;
                try {
                    return JSON.parse(el.textContent);
                } catch (error) {
                    return null;
                }
            },
            syncTransactionsById() {
                var payload = this.parseJsonPayload('finance-transactions-rows-payload');
                if (!payload) return;
                this.rowsById = payload;
                window.financeTransactionPayload = payload;
            },
            syncCategoriesByType() {
                var payload = this.parseJsonPayload('finance-categories-by-type-payload');
                if (!payload) return;
                this.allCategoriesByType = payload;
                window.financeAllCategoriesByType = payload;
            },
            syncFinanceClientPayloads() {
                this.syncTransactionsById();
                this.syncCategoriesByType();
            },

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
                this.syncCategoriesByType();
                this.editingIdLocal = Number(row.id);
                this.editDraft = {
                    type: row.type || 'income',
                    transactionCategoryId: String(row.transactionCategoryId || ''),
                    description: row.description || '',
                    amount: this.formatAmountDisplay(String(row.amount || '')),
                    transactionDate: row.transactionDate || '',
                };
                this.editModalOpen = true;
            },
            openEditById(id) {
                this.syncTransactionsById();
                var rows = this.rowsById || {};
                var key = String(id);
                var row = rows[key] || rows[id];
                if (!row) return;
                this.openEditModal(row);
            },
            closeEditModal() {
                if (this.transactionEditSubmitting) return;
                this.editModalOpen = false;
                this.editDraft = { type: 'income', transactionCategoryId: '', description: '', amount: '', transactionDate: '' };
                $wire.resetEditForm();
            },
            closeEditModalFromServer() {
                this.editModalOpen = false;
                this.editDraft = { type: 'income', transactionCategoryId: '', description: '', amount: '', transactionDate: '' };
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
                    var catsEl = document.getElementById('finance-categories-by-type-payload');
                    if (catsEl) {
                        catsEl.textContent = JSON.stringify(this.allCategoriesByType);
                    }
                }
            },
            onFinanceCategoriesChanged(ev) {
                if (ev && ev.allCategoriesByType) {
                    window.financeAllCategoriesByType = ev.allCategoriesByType;
                    this.allCategoriesByType = ev.allCategoriesByType;
                    var catsEl = document.getElementById('finance-categories-by-type-payload');
                    if (catsEl) {
                        catsEl.textContent = JSON.stringify(ev.allCategoriesByType);
                    }
                }
                if (ev && ev.deletedCategoryId) {
                    var deletedId = String(ev.deletedCategoryId);
                    if (String(this.editDraft.transactionCategoryId) === deletedId) {
                        this.editDraft.transactionCategoryId = '';
                    }
                }
            },
            syncFinanceTransactionPayload(transactionsById) {
                if (!transactionsById) return;
                window.financeTransactionPayload = transactionsById;
                this.rowsById = transactionsById;
                var rowsEl = document.getElementById('finance-transactions-rows-payload');
                if (rowsEl) {
                    rowsEl.textContent = JSON.stringify(transactionsById);
                }
            },
            onFinanceDisplayCurrencyChanged(ev) {
                if (ev && ev.transactionsById) {
                    this.syncFinanceTransactionPayload(ev.transactionsById);
                }
            },
            onDisplayCurrencyReverted(ev) {
                if (ev && ev.currency) {
                    this.displayCurrency = ev.currency;
                }
                if (ev && ev.transactionsById) {
                    this.syncFinanceTransactionPayload(ev.transactionsById);
                }
            },
            async toggleDisplayCurrency(currency) {
                if (this.displayCurrency === currency) return;
                this.displayCurrency = currency;
                await $wire.setDisplayCurrency(currency);
                $wire.persistDisplayCurrency();
            },

            openAddCategoryModal() {
                var self = this;
                $wire.resetCategoryFormForAdd().then(function () {
                    self.categoryFormModalOpen = true;
                });
            },
            openEditCategoryModal(categoryId) {
                var self = this;
                $wire.loadCategoryFormForEdit(Number(categoryId)).then(function () {
                    if (!$wire.categoryFormData.id) {
                        return;
                    }
                    self.categoryFormModalOpen = true;
                });
            },
            closeCategoryFormModal() {
                if (this.categoryFormSubmitting) return;
                this.categoryFormModalOpen = false;
                $wire.resetCategoryForm();
            },
            closeCategoryFormModalFromServer() {
                this.categoryFormModalOpen = false;
            },
            submitCategoryForm(formEl) {
                if (this.categoryFormSubmitting || !formEl || !formEl.reportValidity()) return;
                this.categoryFormSubmitting = true;
                var self = this;
                $wire.saveCategoryForm().finally(function () {
                    self.categoryFormSubmitting = false;
                });
            },
            openCategoryDeleteModal(categoryId, name) {
                this.categoryDeleteModalOpen = true;
                $wire.openDeleteCategoryModal(Number(categoryId), name);
            },
            closeCategoryDeleteModal() {
                if (this.categoryDeleteSubmitting) return;
                this.categoryDeleteModalOpen = false;
                $wire.resetDeleteCategoryModal();
            },
            closeCategoryDeleteModalFromServer() {
                this.categoryDeleteModalOpen = false;
            },
            confirmDeleteCategory() {
                if (this.categoryDeleteSubmitting) return;
                this.categoryDeleteSubmitting = true;
                var self = this;
                $wire.deleteCustomCategory().finally(function () {
                    self.categoryDeleteSubmitting = false;
                });
            },

            submitCreateTransaction(formEl) {
                if (this.transactionCreateSubmitting) return;
                if (!formEl || !formEl.reportValidity()) return;
                var amountEl = formEl.querySelector('[data-is-create-amount]');
                if (amountEl) {
                    $wire.set('createData.amount', this.stripAmountInput(amountEl.value));
                }
                this.transactionCreateSubmitting = true;
                var self = this;
                $wire.saveTransaction().finally(function () { self.transactionCreateSubmitting = false; });
            },
            openCreateTransactionModal() {
                this.createTransactionModalOpen = true;
            },
            closeCreateTransactionModal() {
                if (this.transactionCreateSubmitting) return;
                this.createTransactionModalOpen = false;
                $wire.resetCreateForm();
            },
            closeCreateTransactionModalFromServer() {
                this.createTransactionModalOpen = false;
            },
        }"
        x-init="
            syncFinanceClientPayloads();
            const onFinancePayloadUpdated = () => syncFinanceClientPayloads();
            document.addEventListener('livewire:morph.updated', onFinancePayloadUpdated);
            document.addEventListener('livewire:navigated', onFinancePayloadUpdated);
        "
        x-on:close-edit-transaction-modal.window="closeEditModalFromServer()"
        x-on:close-delete-transaction-modal.window="closeDeleteModalFromServer()"
        x-on:close-transaction-modal.window="closeCreateTransactionModalFromServer()"
        x-on:finance-category-added.window="onFinanceCategoryAdded($event.detail)"
        x-on:finance-categories-changed.window="onFinanceCategoriesChanged($event.detail)"
        x-on:finance-display-currency-changed.window="onFinanceDisplayCurrencyChanged($event.detail)"
        x-on:display-currency-reverted.window="onDisplayCurrencyReverted($event.detail)"
        x-on:close-category-form-modal.window="closeCategoryFormModalFromServer()"
        x-on:close-category-delete-modal.window="closeCategoryDeleteModalFromServer()"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('income-statement', (editModalOpen || deleteModalOpen || categoryFormModalOpen || categoryDeleteModalOpen || createTransactionModalOpen))"
        x-effect="displayCurrency = $wire.displayCurrency"
    >
        <header class="is-page__header">
            <div>
                <h1 class="is-page__title">Income Statement</h1>
                <p class="is-page__subtitle">Track income, expenses, and profitability over time.</p>
            </div>
            <div class="is-page__header-actions">
                <x-physio.export-form
                    route="filament.physio.exports.income-statement"
                    :fields="array_filter([
                        'period' => $period,
                        'date_from' => $dateFrom !== '' ? $dateFrom : null,
                        'date_to' => $dateTo !== '' ? $dateTo : null,
                        'currency' => $displayCurrency,
                    ])"
                    icon="file-text"
                    label="Export PDF"
                />
            </div>
        </header>

        @php
            $hasCustomDateRange = ! blank($dateFrom) && ! blank($dateTo);
            $periodSummary = $hasCustomDateRange
                ? 'Custom range'
                : match ($period) {
                    'weekly' => 'Weekly',
                    'yearly' => 'Yearly',
                    default => 'Monthly',
                };
        @endphp
        {{-- Stat cards — totals served from getCachedStatCardTotals() only --}}
        <div
            class="is-stat-grid tl-stat-skeleton-anchor"
            wire:loading.class="is-stat-grid--loading"
            wire:target="setPeriod, applyFilters, clearDateRange, saveTransaction, deleteTransaction, submitEditTransactionFromClient, setCategoryFilterType, saveCategoryForm, deleteCustomCategory, setDisplayCurrency"
        >
            <x-loading.stat-grid-skeleton
                class="tl-stat-skeleton-overlay tl-stat-skeleton-grid--3"
                wire:loading
                wire:target="setPeriod, applyFilters, clearDateRange, saveTransaction, deleteTransaction, submitEditTransactionFromClient, setDisplayCurrency"
                :count="3"
            />
            <div class="is-stat-card is-stat-card--revenue">
                <div class="is-stat-icon is-stat-icon--revenue" aria-hidden="true">
                    <x-ui.icon name="trending-up" class="is-stat-icon__svg" />
                </div>
                <div>
                    <p class="is-stat-label">Total Revenue</p>
                    <p class="is-stat-value">{{ $formatter::format((float) ($sd['totalRevenue'] ?? 0), $displayCurrency, $lbpRate) }}</p>
                </div>
            </div>
            <div class="is-stat-card is-stat-card--expense">
                <div class="is-stat-icon is-stat-icon--expense" aria-hidden="true">
                    <x-ui.icon name="trending-down" class="is-stat-icon__svg" />
                </div>
                <div>
                    <p class="is-stat-label">Total Expenses</p>
                    <p class="is-stat-value">{{ $formatter::format((float) ($sd['totalExpenses'] ?? 0), $displayCurrency, $lbpRate) }}</p>
                </div>
            </div>
            @php
                $netProfit = (float) ($sd['netProfit'] ?? 0);
                $isProfitable = $netProfit >= 0;
            @endphp
            <div @class(['is-stat-card', 'is-stat-card--profit' => $isProfitable, 'is-stat-card--loss' => ! $isProfitable])>
                <div @class(['is-stat-icon', 'is-stat-icon--profit' => $isProfitable, 'is-stat-icon--loss' => ! $isProfitable]) aria-hidden="true">
                    <x-heroicon-o-banknotes class="is-stat-icon__svg" />
                </div>
                <div>
                    <p class="is-stat-label">Net Profit</p>
                    <p @class(['is-stat-value', 'is-stat-value--positive' => $isProfitable, 'is-stat-value--negative' => ! $isProfitable])>
                        {{ $formatter::format($netProfit, $displayCurrency, $lbpRate) }}
                    </p>
                    @if (($sd['marginPercent'] ?? 0) != 0 || ($sd['totalRevenue'] ?? 0) > 0)
                        <p class="is-stat-sub">{{ number_format((float) ($sd['marginPercent'] ?? 0), 1) }}% margin</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Tabs and the page-level filters share one row: the filters read as
             controls over the section below them, and the row collapses to
             two stacked bands on narrow screens. --}}
        <div class="is-view-bar">
            <nav class="is-view-tabs" role="tablist" aria-label="Income statement sections">
                <button
                    type="button"
                    role="tab"
                    class="is-view-tab"
                    x-bind:class="{ 'is-active': activeView === 'analytics' }"
                    x-bind:aria-selected="activeView === 'analytics'"
                    x-on:click="setIncomeView('analytics')"
                >
                    Analytics
                </button>
                <button
                    type="button"
                    role="tab"
                    class="is-view-tab"
                    x-bind:class="{ 'is-active': activeView === 'transactions' }"
                    x-bind:aria-selected="activeView === 'transactions'"
                    x-on:click="setIncomeView('transactions')"
                >
                    Transactions
                </button>
                <button
                    type="button"
                    role="tab"
                    class="is-view-tab"
                    x-bind:class="{ 'is-active': activeView === 'manage' }"
                    x-bind:aria-selected="activeView === 'manage'"
                    x-on:click="setIncomeView('manage')"
                >
                    Manage
                </button>
            </nav>

            <div class="is-view-bar__filters" role="group" aria-label="Statement filters">
                <div class="is-filter-dropdown">
                <x-laralcn.dropdown-menu align="end" class="is-filter-menu">
                    <x-slot:trigger>
                        <button
                            type="button"
                            @class(['is-filter-btn', 'is-filter-btn--active' => $hasCustomDateRange])
                            title="Period and date range"
                            aria-label="Period and date range"
                        >
                            <x-heroicon-o-funnel class="is-filter-btn__icon" aria-hidden="true" />
                            <span class="is-filter-btn__label">{{ $periodSummary }}</span>
                        </button>
                    </x-slot:trigger>

                    <div class="is-filters-popover">
                        <label class="is-filters-popover__label" for="is-period-filter">Period</label>
                        <select
                            id="is-period-filter"
                            class="is-filters-popover__select"
                            wire:change="setPeriod($event.target.value)"
                            aria-label="Filter by period"
                        >
                            <option value="weekly" @selected($period === 'weekly' && ! $hasCustomDateRange)>Weekly</option>
                            <option value="monthly" @selected($period === 'monthly' && ! $hasCustomDateRange)>Monthly</option>
                            <option value="yearly" @selected($period === 'yearly' && ! $hasCustomDateRange)>Yearly</option>
                        </select>

                        <label class="is-filters-popover__label" for="is-date-from">Date range</label>
                        <div class="is-filters-popover__dates">
                            <input type="date" id="is-date-from" wire:model.live="dateFrom" aria-label="From date">
                            <span class="is-filters-popover__sep">to</span>
                            <input type="date" id="is-date-to" wire:model.live="dateTo" aria-label="To date">
                        </div>

                        <div class="is-filters-popover__actions">
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact"
                                wire:click="applyFilters"
                                x-on:click="open = false"
                                @disabled(! $this->canApplyCustomDateRange())
                                wire:loading.attr="disabled"
                                wire:target="applyFilters"
                            >
                                <x-loading.busy-button wire-target="applyFilters" idle-label="Apply" busy-label="Applying…" />
                            </button>
                            @if ($hasCustomDateRange)
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact"
                                    wire:click="clearDateRange"
                                    x-on:click="open = false"
                                    aria-label="Clear date range"
                                >
                                    <span class="pcd-btn__label">Clear</span>
                                </button>
                            @endif
                        </div>
                    </div>
                </x-laralcn.dropdown-menu>
                </div>

                <div class="is-currency-pills is-currency-pills--compact" role="group" aria-label="Display currency">
                    <button
                        type="button"
                        class="{{ $displayCurrency === 'USD' ? 'is-active' : '' }}"
                        x-bind:class="{ 'is-active': displayCurrency === 'USD' }"
                        x-on:click="toggleDisplayCurrency('USD')"
                    >USD ($)</button>
                    <button
                        type="button"
                        class="{{ $displayCurrency === 'LBP' ? 'is-active' : '' }}"
                        x-bind:class="{ 'is-active': displayCurrency === 'LBP' }"
                        x-on:click="toggleDisplayCurrency('LBP')"
                    >LBP (L.L.)</button>
                </div>
            </div>
        </div>

        <div class="is-view-panels">
            {{-- ── Analytics: trend + breakdown ─────────────────────────────── --}}
            <section
                class="is-view-panel"
                role="tabpanel"
                aria-label="Analytics"
                x-cloak
                x-show="activeView === 'analytics'"
                x-transition:enter="is-view-panel-enter"
                x-transition:enter-start="is-view-panel-enter-start"
                x-transition:enter-end="is-view-panel-enter-end"
                x-transition:leave="is-view-panel-leave"
                x-transition:leave-start="is-view-panel-leave-start"
                x-transition:leave-end="is-view-panel-leave-end"
            >
                <div class="is-two-col tl-chart-skeleton-anchor">
                    <x-loading.section-overlay
                        alpine-show="chartsBooting"
                        variant="skeleton"
                        class="tl-chart-skeleton-overlay"
                    />
                    <x-loading.section-overlay
                        variant="skeleton"
                        class="tl-chart-skeleton-overlay"
                        wire:loading
                        wire:target="setPeriod, applyFilters, clearDateRange, saveTransaction, deleteTransaction, submitEditTransactionFromClient, setDisplayCurrency"
                    />
                    {{-- Revenue vs Expenses line chart --}}
                    <div class="is-card">
                        <span class="is-card-eyebrow">Trend</span>
                        <h2 class="is-card-title">Revenue vs Expenses</h2>
                        <div class="is-legend">
                            <span class="is-legend-swatch bg-[#155a7f]"></span> Revenue
                            &nbsp;·&nbsp;
                            <span class="is-legend-swatch bg-[#e07b54]"></span> Expenses
                        </div>
                        @if ($hasSeriesData)
                            <div
                                class="is-chart-series-wrap"
                                wire:key="is-series-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $displayCurrency }}-{{ md5(json_encode($series)) }}"
                            >
                                <canvas id="is-chart-series" wire:ignore></canvas>
                            </div>
                        @else
                            <div class="is-chart-empty is-chart-series-wrap">
                                <x-ui.empty-state
                                    title="No transactions in this period"
                                    description="Add income or expense entries to see the trend."
                                    size="compact"
                                >
                                    <x-slot:icon>
                                        <x-ui.icon name="chart-line-off" class="tl-empty-state__icon" aria-hidden="true" />
                                    </x-slot:icon>
                                </x-ui.empty-state>
                            </div>
                        @endif
                    </div>

                    {{-- Expense Breakdown donut --}}
                    <div class="is-card">
                        <span class="is-card-eyebrow">Breakdown</span>
                        <h2 class="is-card-title">Expense Breakdown</h2>
                        @if (!empty($breakdown))
                            <div class="is-chart-donut-wrap">
                                <div
                                    class="is-chart-donut-canvas"
                                    wire:key="is-donut-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $displayCurrency }}-{{ md5(json_encode($breakdown)) }}"
                                >
                                    <canvas id="is-chart-donut" wire:ignore></canvas>
                                </div>
                                <div class="is-donut-center">
                                    <span class="is-donut-center-label">Total Expenses</span>
                                    <span class="is-donut-center-value">{{ $formatter::format((float) ($sd['totalExpenses'] ?? 0), $displayCurrency, $lbpRate) }}</span>
                                </div>
                            </div>
                            <div class="is-donut-legend">
                                @foreach ($breakdown as $i => $row)
                                    <div class="is-donut-legend-item">
                                        <span class="is-donut-legend-swatch" style="background:{{ $palette[$i % count($palette)] }};"></span>
                                        <span class="is-donut-legend-name">{{ $row['category'] }}</span>
                                        <span class="is-donut-legend-val">{{ $formatter::format((float) $row['total'], $displayCurrency, $lbpRate) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="is-chart-donut-empty">
                                <x-ui.empty-state
                                    title="No expense data yet"
                                    description="Add expense transactions to see the breakdown."
                                    size="compact"
                                >
                                    <x-slot:icon>
                                        <x-ui.icon name="chart-donut-off" class="tl-empty-state__icon" aria-hidden="true" />
                                    </x-slot:icon>
                                </x-ui.empty-state>
                            </div>
                        @endif
                    </div>
                </div>
            </section>

            {{-- ── Transactions table ─────────────────────────────────────────── --}}
            <section
                class="is-view-panel"
                role="tabpanel"
                aria-label="Transactions"
                x-cloak
                x-show="activeView === 'transactions'"
                x-transition:enter="is-view-panel-enter"
                x-transition:enter-start="is-view-panel-enter-start"
                x-transition:enter-end="is-view-panel-enter-end"
                x-transition:leave="is-view-panel-leave"
                x-transition:leave-start="is-view-panel-leave-start"
                x-transition:leave-end="is-view-panel-leave-end"
            >
                @php
                    $txHasCustomRange = $transactionsFilter === 'custom'
                        && ! blank($transactionsFilterFrom)
                        && ! blank($transactionsFilterTo);
                    $txFilterSummary = match ($transactionsFilter) {
                        'daily' => 'Daily',
                        'weekly' => 'Weekly',
                        'monthly' => 'Monthly',
                        'custom' => 'Custom range',
                        default => 'All',
                    };
                @endphp
                <div class="is-card is-table-card">
                    <div class="is-table-header">
                        <div>
                            <h2 class="is-card-title">Transactions</h2>
                            <p class="sub mt-1">{{ $transactionsFilterRangeLabel }}</p>
                        </div>

                        <div class="is-table-header__filters">
                            <div class="is-filter-dropdown">
                            <x-laralcn.dropdown-menu align="end" class="is-filter-menu">
                                <x-slot:trigger>
                                    <button
                                        type="button"
                                        @class(['is-filter-btn', 'is-filter-btn--active' => $txHasCustomRange])
                                        title="Table period and date range"
                                        aria-label="Table period and date range"
                                    >
                                        <x-heroicon-o-funnel class="is-filter-btn__icon" aria-hidden="true" />
                                        <span class="is-filter-btn__label">{{ $txFilterSummary }}</span>
                                    </button>
                                </x-slot:trigger>

                                <div class="is-filters-popover">
                                    <label class="is-filters-popover__label" for="is-tx-period-filter">Table period</label>
                                    <select
                                        id="is-tx-period-filter"
                                        class="is-filters-popover__select"
                                        wire:change="setTransactionsFilter($event.target.value)"
                                        aria-label="Filter table by period"
                                    >
                                        <option value="daily" @selected($transactionsFilter === 'daily')>Daily</option>
                                        <option value="weekly" @selected($transactionsFilter === 'weekly')>Weekly</option>
                                        <option value="monthly" @selected($transactionsFilter === 'monthly')>Monthly</option>
                                        <option value="all" @selected($transactionsFilter === 'all')>All</option>
                                    </select>

                                    <label class="is-filters-popover__label" for="is-tx-date-from">Date range</label>
                                    <div class="is-filters-popover__dates">
                                        <input
                                            type="date"
                                            id="is-tx-date-from"
                                            wire:model.live="transactionsFilterFrom"
                                            aria-label="Transactions from date"
                                        >
                                        <span class="is-filters-popover__sep">to</span>
                                        <input
                                            type="date"
                                            id="is-tx-date-to"
                                            wire:model.live="transactionsFilterTo"
                                            aria-label="Transactions to date"
                                        >
                                    </div>

                                    <div class="is-filters-popover__actions">
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact"
                                            wire:click="applyTransactionsCustomRange"
                                            x-on:click="open = false"
                                            @disabled(! $this->canApplyTransactionsCustomRange())
                                            wire:loading.attr="disabled"
                                            wire:target="applyTransactionsCustomRange"
                                        >
                                            <x-loading.busy-button wire-target="applyTransactionsCustomRange" idle-label="Apply" busy-label="Applying…" />
                                        </button>
                                        @if ($txHasCustomRange)
                                            <button
                                                type="button"
                                                class="pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact"
                                                wire:click="clearTransactionsCustomRange"
                                                x-on:click="open = false"
                                                aria-label="Clear transactions date range"
                                            >
                                                <span class="pcd-btn__label">Clear</span>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </x-laralcn.dropdown-menu>
                            </div>
                        </div>
                    </div>

                    <div class="tl-loading-table-anchor">
                        <x-loading.table-overlay
                            wire:target="nextPage, prevPage, setTransactionsFilter, applyTransactionsCustomRange, clearTransactionsCustomRange"
                        />

                    @if ($transactions->isEmpty())
                        <x-ui.empty-state
                            title="No transactions in this period."
                            description="Add a transaction from the Manage tab or change the table filter."
                        >
                            <x-slot:icon>
                                <x-ui.icon name="receipt-off" class="tl-empty-state__icon" />
                            </x-slot:icon>
                        </x-ui.empty-state>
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
                                                <span class="is-amount-credit">+{{ $formatter::format($txAmount, $displayCurrency, $lbpRate) }}</span>
                                            @else
                                                <span class="is-amount-null">—</span>
                                            @endif
                                        </td>
                                        <td data-label="Debit">
                                            @if ($txType === 'expense')
                                                <span class="is-amount-debit">-{{ $formatter::format($txAmount, $displayCurrency, $lbpRate) }}</span>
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
                                                    <x-ui.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                                                </button>
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                                    title="Delete"
                                                    x-on:click.stop="openDeleteModal({{ (int) $tx->id }}, @js($txDesc))"
                                                    aria-label="Delete transaction"
                                                >
                                                    <x-ui.icon name="trash" class="pcd-icon" aria-hidden="true" />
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
                    </div>{{-- /tl-loading-table-anchor --}}
                </div>
            </section>

            {{-- ── Manage: quick entry + categories ─────────────────────────── --}}
            <section
                class="is-view-panel"
                role="tabpanel"
                aria-label="Manage"
                x-cloak
                x-show="activeView === 'manage'"
                x-transition:enter="is-view-panel-enter"
                x-transition:enter-start="is-view-panel-enter-start"
                x-transition:enter-end="is-view-panel-enter-end"
                x-transition:leave="is-view-panel-leave"
                x-transition:leave-start="is-view-panel-leave-start"
                x-transition:leave-end="is-view-panel-leave-end"
            >
                <div class="is-manage-stack">
                    <div class="is-card is-entry-card">
                        <div class="is-entry-card__header">
                            <h2 class="is-card-title is-entry-card__title">Quick Entry</h2>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit is-entry-card__mobile-cta"
                                x-on:click="openCreateTransactionModal()"
                            >
                                <x-ui.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Add transaction</span>
                            </button>
                        </div>

                        <form class="is-entry-card__form" x-on:submit.prevent="submitCreateTransaction($el)">
                            <fieldset class="is-form-grid" x-bind:disabled="transactionCreateSubmitting">
                                {{-- Type --}}
                                <div class="is-field is-field--type">
                                    <label for="is-create-type">Type <span class="is-required">*</span></label>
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
                                <div class="is-field is-field--category">
                                    <label for="is-create-cat">Category <span class="is-required">*</span></label>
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
                                    </select>
                                    @error('createData.transactionCategoryId')<span class="is-error">{{ $message }}</span>@enderror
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
                                        @if ($displayCurrency === 'LBP')
                                            <span class="is-field-hint">(L.L)</span>
                                        @else
                                            <span class="is-field-hint">($)</span>
                                        @endif
                                        <span class="is-required">*</span>
                                    </label>
                                    <input
                                        id="is-create-amount"
                                        data-is-create-amount
                                        type="text"
                                        inputmode="decimal"
                                        class="is-input @error('createData.amount') is-invalid @enderror"
                                        required
                                        placeholder="{{ $displayCurrency === 'LBP' ? 'e.g. 100,000 L.L' : 'e.g. 100$' }}"
                                        x-on:input="onCreateAmountInput($event)"
                                        x-on:blur="onCreateAmountBlur($event)"
                                        x-on:finance-create-amount-reset.window="$el.value = ''"
                                    >
                                    @error('createData.amount')<span class="is-error">{{ $message }}</span>@enderror
                                </div>

                                {{-- Date --}}
                                <div class="is-field is-field--date">
                                    <label for="is-create-date">Date <span class="is-required">*</span></label>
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
                                    <button type="submit" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit" x-bind:disabled="transactionCreateSubmitting">
                                        <x-loading.busy-button alpine-busy="transactionCreateSubmitting" idle-label="Save" busy-label="Saving…" />
                                    </button>
                                </div>
                            </fieldset>
                        </form>
                    </div>

                    @include('filament.physio.pages.finance.partials.categories-section')
                </div>
            </section>
        </div>

        {{-- Modals (shared across tabs) ─────────────────────────────────────── --}}
        @include('filament.physio.pages.finance.partials.create-transaction-modal')

        <div wire:ignore>
            @include('filament.physio.pages.finance.partials.edit-transaction-modal')
        </div>

        @include('filament.physio.pages.finance.partials.category-form-modal')
        @include('filament.physio.pages.finance.partials.category-delete-modal')

        {{-- ── Delete Transaction Confirm Modal ──────────────────────────── --}}
        <x-confirm-modal
            title="Delete Transaction"
            alpine-show="deleteModalOpen"
            lock-when="transactionDeleteSubmitting"
            alpine-close-method="closeDeleteModal"
        >
            <p class="text-sm text-gray-900 dark:text-white">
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
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="transactionDeleteSubmitting"
                    x-on:click="confirmDelete()"
                >
                    <x-loading.busy-button alpine-busy="transactionDeleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                </button>
            </div>
        </x-confirm-modal>

        {{-- ── Chart payload ───────────────────────────────────────────────── --}}
        <script
            type="application/json"
            id="is-chart-payload"
            wire:ignore
            wire:key="is-charts-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $displayCurrency }}-{{ md5(json_encode($chartPayload)) }}"
        >
            @json($chartPayload)
        </script>

        <x-chart-js-script />
        @script
        <script nonce="{{ $cspNonce }}">
        (function () {
            var chartInstances = {};
            var PALETTE = [
                '#1a6b9e','#155a7f','#f59e0b','#e07b54',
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

            function formatChartAmount(value, displayCurrency, lbpRate) {
                var amount = Number(value) || 0;
                if (displayCurrency === 'LBP') {
                    var rate = Number(lbpRate) || 1;
                    return Math.round(amount * rate).toLocaleString(undefined, {
                        maximumFractionDigits: 0,
                    }) + ' L.L';
                }
                return '$' + amount.toLocaleString(undefined, {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                });
            }

            function buildCharts() {
                // Chart.js may not have loaded yet — bail silently, retry below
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
                var displayCurrency = payload.displayCurrency || 'USD';
                var lbpRate = Number(payload.lbpRate) || 90000;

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
                                    borderColor: '#155a7f',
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
                                    callbacks: {
                                        label: function (ctx) {
                                            var label = ctx.dataset.label || '';
                                            var value = ctx.parsed && ctx.parsed.y !== undefined
                                                ? ctx.parsed.y
                                                : ctx.raw;
                                            return ' ' + label + ': ' + formatChartAmount(value, displayCurrency, lbpRate);
                                        },
                                    },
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
                                    ticks:  {
                                        padding: 6,
                                        callback: function (value) {
                                            return formatChartAmount(value, displayCurrency, lbpRate);
                                        },
                                    },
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
                                                formatChartAmount(ctx.parsed, displayCurrency, lbpRate);
                                        },
                                    },
                                },
                            },
                        },
                    });
                }

                window.dispatchEvent(new CustomEvent('is-charts-mounted'));
            }

            // ── Guaranteed post-mount init (Livewire 3 runs after component mount)
            // Chart.js loads synchronously above this block, but guard anyway.
            if (typeof Chart !== 'undefined') {
                buildCharts();
            } else {
                // Script not yet parsed (should not happen with sync tag, but be safe)
                window.addEventListener('load', buildCharts, { once: true });
            }

            // ── Filter changes / period switches ────────────────────────────────────
            // $wire.on fires after each Livewire update
            // that dispatches 'finance-charts-updated' from loadStatement()
            $wire.on('finance-charts-updated', function () {
                // Small tick to let Livewire morph #is-chart-payload before we read it
                setTimeout(buildCharts, 30);
            });

            $wire.on('finance-display-currency-changed', function () {
                setTimeout(buildCharts, 30);
            });

            window.addEventListener('is-charts-resize', function () {
                if (typeof Chart === 'undefined') {
                    return;
                }

                var hasInstance = chartInstances['series'] || chartInstances['donut'];
                if (hasInstance) {
                    Object.keys(chartInstances).forEach(function (k) {
                        if (chartInstances[k]) {
                            chartInstances[k].resize();
                        }
                    });
                } else {
                    buildCharts();
                }
            });

        })();
        </script>
        @endscript
    </div>
</x-filament::page>
