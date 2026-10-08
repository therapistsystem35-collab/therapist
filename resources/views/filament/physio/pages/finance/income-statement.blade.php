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
        id="finance-categories-by-type-payload"
        wire:key="finance-cats-{{ md5(json_encode($allCategoriesByType)) }}"
    >@json($allCategoriesByType)</script>

    <div
        class="is-page"
        x-on:is-charts-mounted.window="chartsBooting = false"
        x-data="{
            chartsBooting: true,
            categoryFormModalOpen: false,
            categoryDeleteModalOpen: false,
            categoryFormSubmitting: false,
            categoryDeleteSubmitting: false,
            showAllLockedCategories: { income: false, expense: false },
            activeView: 'manage',
            displayCurrency: @js($displayCurrency),
            allCategoriesByType: { income: [], expense: [] },

            setIncomeView(view) {
                this.activeView = view;
                if (view === 'transactions' || view === 'manage') {
                    window.dispatchEvent(new CustomEvent('income-view-changed', { detail: { view: view } }));
                }
                if (view === 'analytics') {
                    this.$nextTick(function () {
                        setTimeout(function () {
                            window.dispatchEvent(new CustomEvent('is-charts-resize'));
                        }, 220);
                    });
                }
            },

            parseJsonPayload(elId) {
                var el = document.getElementById(elId);
                if (!el || !el.textContent) return null;
                try {
                    return JSON.parse(el.textContent);
                } catch (error) {
                    return null;
                }
            },
            syncCategoriesByType() {
                var payload = this.parseJsonPayload('finance-categories-by-type-payload');
                if (!payload) return;
                this.allCategoriesByType = payload;
                window.financeAllCategoriesByType = payload;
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
            },
            onDisplayCurrencyReverted(ev) {
                if (ev && ev.currency) {
                    this.displayCurrency = ev.currency;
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
        }"
        x-init="
            syncCategoriesByType();
            const onFinancePayloadUpdated = () => syncCategoriesByType();
            document.addEventListener('livewire:morph.updated', onFinancePayloadUpdated);
            document.addEventListener('livewire:navigated', onFinancePayloadUpdated);
        "
        x-on:finance-category-added.window="onFinanceCategoryAdded($event.detail)"
        x-on:finance-categories-changed.window="onFinanceCategoriesChanged($event.detail)"
        x-on:display-currency-reverted.window="onDisplayCurrencyReverted($event.detail)"
        x-on:close-category-form-modal.window="closeCategoryFormModalFromServer()"
        x-on:close-category-delete-modal.window="closeCategoryDeleteModalFromServer()"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('income-statement', (categoryFormModalOpen || categoryDeleteModalOpen))"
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
                    'yearly' => 'This year',
                    default => 'Monthly',
                };
        @endphp
        {{-- Stat cards — totals served from getCachedStatCardTotals() only --}}
        <div
            class="is-stat-grid tl-stat-skeleton-anchor"
            wire:loading.class="is-stat-grid--loading"
            wire:target="setPeriod, applyFilters, clearDateRange, setCategoryFilterType, saveCategoryForm, deleteCustomCategory, setDisplayCurrency"
        >
            <x-loading.stat-grid-skeleton
                class="tl-stat-skeleton-overlay tl-stat-skeleton-grid--3"
                wire:loading
                wire:target="setPeriod, applyFilters, clearDateRange, setDisplayCurrency"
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
                    x-bind:class="{ 'is-active': activeView === 'manage' }"
                    x-bind:aria-selected="activeView === 'manage'"
                    x-on:click="setIncomeView('manage')"
                >
                    Manage
                </button>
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
            </nav>

            <div class="is-view-bar__filters" role="group" aria-label="Statement filters">
                <div class="is-filter-dropdown">
                <x-laralcn.dropdown-menu align="end" class="is-filter-menu">
                    <x-slot:trigger>
                        <button
                            type="button"
                            @class(['is-filter-btn', 'is-filter-btn--active' => $hasCustomDateRange])
                            title="Period, date range, and currency"
                            aria-label="Period, date range, and currency"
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
                            <option value="yearly" @selected($period === 'yearly' && ! $hasCustomDateRange)>This year</option>
                        </select>

                        <label class="is-filters-popover__label" for="is-date-from">Date range</label>
                        <div class="is-filters-popover__dates">
                            <input type="date" id="is-date-from" wire:model.live="dateFrom" aria-label="From date">
                            <span class="is-filters-popover__sep">to</span>
                            <input type="date" id="is-date-to" wire:model.live="dateTo" aria-label="To date">
                        </div>

                        <span class="is-filters-popover__label" id="is-currency-label">Currency</span>
                        <div
                            class="is-currency-pills is-currency-pills--popover"
                            role="group"
                            aria-labelledby="is-currency-label"
                        >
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
                        wire:target="setPeriod, applyFilters, clearDateRange, setDisplayCurrency"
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

            {{-- ── Transactions + Manage (island owns Quick Entry + table) ──── --}}
            <div
                class="is-view-panel"
                x-cloak
                x-show="activeView === 'transactions' || activeView === 'manage'"
                x-bind:class="{ 'is-manage-stack': activeView === 'manage' }"
                role="tabpanel"
                x-bind:aria-label="activeView === 'manage' ? 'Manage' : 'Transactions'"
                x-transition:enter="is-view-panel-enter"
                x-transition:enter-start="is-view-panel-enter-start"
                x-transition:enter-end="is-view-panel-enter-end"
                x-transition:leave="is-view-panel-leave"
                x-transition:leave-start="is-view-panel-leave-start"
                x-transition:leave-end="is-view-panel-leave-end"
            >
                @livewire(\App\Filament\Physio\Livewire\IncomeStatementTransactionsTable::class, [
                    'statementPeriod' => $period,
                    'statementDateFrom' => $dateFrom !== '' ? $dateFrom : null,
                    'statementDateTo' => $dateTo !== '' ? $dateTo : null,
                ], key('income-statement-transactions'))

                <div x-cloak x-show="activeView === 'manage'">
                    @include('filament.physio.pages.finance.partials.categories-section')
                </div>
            </div>
        </div>

        {{-- Category modals (page-owned) ───────────────────────────────────── --}}
        @include('filament.physio.pages.finance.partials.category-form-modal')
        @include('filament.physio.pages.finance.partials.category-delete-modal')

        {{-- ── Chart payload ───────────────────────────────────────────────── --}}
        <script
            type="application/json"
            id="is-chart-payload"
            wire:ignore
            wire:key="is-charts-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $displayCurrency }}-{{ md5(json_encode($chartPayload)) }}"
        >
            @json($chartPayload)
        </script>

        {{-- Chart.js loads async on first visible analytics build (see ensureChartJs). --}}
        @script
        <script nonce="{{ $cspNonce }}">
        (function () {
            var chartInstances = {};
            var chartsObserved = false;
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

            function ensureChartJs(callback) {
                if (typeof Chart !== 'undefined') {
                    callback();

                    return;
                }

                var script = document.querySelector('script[data-income-chartjs]')
                    || document.querySelector('script[src*="chart.umd.js"]');

                if (! script) {
                    var csp = window.__theralinkCsp || {};
                    var chartJs = csp.chartJs || {};

                    script = document.createElement('script');
                    script.src = chartJs.url || @js(asset(config('vendor-assets.chart_js')));
                    script.dataset.incomeChartjs = '1';
                    script.setAttribute('data-navigate-once', '');
                    script.async = true;

                    if (csp.nonce) {
                        script.nonce = csp.nonce;
                    }

                    document.head.appendChild(script);
                }

                script.addEventListener('load', callback, { once: true });
            }

            function scheduleBuild() {
                setTimeout(function () {
                    ensureChartJs(buildCharts);
                }, 30);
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
                                    borderColor: '#1a6b9e',
                                    backgroundColor: 'rgba(26, 107, 158, 0.10)',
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

            function observeAnalyticsCharts() {
                var root = document.querySelector('.is-two-col.tl-chart-skeleton-anchor');
                if (! root) {
                    window.dispatchEvent(new CustomEvent('is-charts-mounted'));

                    return;
                }

                if (chartsObserved) {
                    return;
                }

                chartsObserved = true;

                if (! ('IntersectionObserver' in window)) {
                    scheduleBuild();

                    return;
                }

                var observer = new IntersectionObserver(function (entries) {
                    if (! entries.some(function (entry) { return entry.isIntersecting; })) {
                        return;
                    }

                    observer.disconnect();
                    scheduleBuild();
                }, { rootMargin: '160px 0px', threshold: 0.01 });

                observer.observe(root);
            }

            observeAnalyticsCharts();

            // ── Filter changes / period switches ────────────────────────────────────
            $wire.on('finance-charts-updated', function () {
                scheduleBuild();
            });

            $wire.on('finance-display-currency-changed', function () {
                scheduleBuild();
            });

            window.addEventListener('is-charts-resize', function () {
                if (typeof Chart === 'undefined') {
                    scheduleBuild();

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
                    scheduleBuild();
                }
            });

        })();
        </script>
        @endscript
    </div>
</x-filament::page>
