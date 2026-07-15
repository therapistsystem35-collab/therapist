<x-filament::page>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/filament/Admin/Pages/analytics.css') }}?v={{ filemtime(public_path('css/filament/Admin/Pages/analytics.css')) }}">
    @endpush

<div class="admin-analytics" wire:loading.class="is-loading">
    <header class="admin-analytics__header">
        <h1 class="admin-analytics__title">Analytics</h1>
        <p class="admin-analytics__subtitle">Platform growth, subscriptions, and storage insights across all therapists.</p>
    </header>

    <div
        class="admin-analytics__live-region"
        role="status"
        aria-live="polite"
        aria-atomic="true"
    >
        @if (! empty($summary))
            Analytics updated for {{ blank($dateFrom) || blank($dateTo) ? $period : ($dateFrom.' to '.$dateTo) }} period.
        @endif
    </div>

    <section class="admin-analytics__card admin-analytics__toolbar" aria-label="Analytics period filters">
        <div class="admin-analytics__toolbar-main">
            <div class="admin-analytics__filter-group">
                <span class="admin-analytics__filter-label" id="admin-analytics-period-label">Period</span>
                <div class="admin-analytics__period-pills" role="group" aria-labelledby="admin-analytics-period-label">
                    <button
                        type="button"
                        class="{{ $period === 'weekly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                        wire:click="setPeriod('weekly')"
                        wire:loading.attr="disabled"
                        wire:target="setPeriod, applyFilters, clearDateRange, exportCsv"
                    >Weekly</button>
                    <button
                        type="button"
                        class="{{ $period === 'monthly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                        wire:click="setPeriod('monthly')"
                        wire:loading.attr="disabled"
                        wire:target="setPeriod, applyFilters, clearDateRange, exportCsv"
                    >Monthly</button>
                    <button
                        type="button"
                        class="{{ $period === 'yearly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                        wire:click="setPeriod('yearly')"
                        wire:loading.attr="disabled"
                        wire:target="setPeriod, applyFilters, clearDateRange, exportCsv"
                    >Yearly</button>
                </div>
            </div>

            <div class="admin-analytics__filter-group">
                <label class="admin-analytics__filter-label" for="admin-analytics-date-from">Custom date range</label>
                <div class="admin-analytics__date-range">
                    <input
                        type="date"
                        id="admin-analytics-date-from"
                        wire:model="dateFrom"
                        aria-label="From date"
                    >
                    <span class="admin-analytics__date-separator" aria-hidden="true">to</span>
                    <input
                        type="date"
                        id="admin-analytics-date-to"
                        wire:model="dateTo"
                        aria-label="To date"
                    >
                    <button
                        type="button"
                        class="admin-analytics__action-btn"
                        wire:click="applyFilters"
                        wire:loading.attr="disabled"
                        wire:target="applyFilters"
                    >Apply</button>
                    @if (! blank($dateFrom) && ! blank($dateTo))
                        <button
                            type="button"
                            class="admin-analytics__action-btn admin-analytics__action-btn--ghost"
                            wire:click="clearDateRange"
                            aria-label="Clear date range"
                        >Clear</button>
                    @endif
                </div>
            </div>
        </div>

        <div
            class="admin-analytics__toolbar-actions"
            x-data="{
                exportLocked: false,
                unlockTimer: null,
                lockExport() {
                    if (this.exportLocked) {
                        return false;
                    }
                    this.exportLocked = true;
                    clearTimeout(this.unlockTimer);
                    return true;
                },
                unlockExport() {
                    if (!this.exportLocked) {
                        return;
                    }
                    clearTimeout(this.unlockTimer);
                    this.unlockTimer = setTimeout(() => {
                        this.exportLocked = false;
                    }, 400);
                },
            }"
            x-init="
                if (!window.__adminAnalyticsExportUnlockHook) {
                    window.__adminAnalyticsExportUnlockHook = true;
                    Livewire.hook('commit', ({ succeed, fail }) => {
                        const release = () => window.dispatchEvent(new CustomEvent('admin-analytics-export-finished'));
                        succeed(release);
                        fail(release);
                    });
                }
            "
            @admin-analytics-export-finished.window="unlockExport()"
        >
            <button
                type="button"
                class="admin-analytics__action-btn admin-analytics__action-btn--primary"
                :disabled="exportLocked"
                @click="if (!lockExport()) { $event.preventDefault(); $event.stopImmediatePropagation(); }"
                wire:click="exportCsv"
                wire:loading.attr="disabled"
                wire:target="exportCsv"
            >
                <span wire:loading.remove wire:target="exportCsv">Export CSV</span>
                <span wire:loading wire:target="exportCsv">Exporting…</span>
            </button>
        </div>
    </section>

    <section aria-labelledby="admin-analytics-summary-heading">
        <div class="admin-analytics__section-head">
            <h2 id="admin-analytics-summary-heading" class="admin-analytics__section-title">Platform summary</h2>
            <p class="admin-analytics__cache-note">{{ $this->cacheMeta['label'] }}</p>
        </div>
        <div
            class="admin-analytics__stats"
            wire:loading.class="admin-analytics__stats--loading"
            wire:target="setPeriod, applyFilters, clearDateRange"
        >
            <article class="admin-analytics__stat" aria-label="New therapists in period: {{ $summary['new_therapists'] ?? 0 }}">
                <span class="admin-analytics__stat-label">New therapists</span>
                <span class="admin-analytics__stat-value">{{ number_format($summary['new_therapists'] ?? 0) }}</span>
                <span class="admin-analytics__stat-trend {{ ($summary['new_therapists_trend_up'] ?? false) ? 'is-positive' : '' }}">
                    {{ $summary['new_therapists_trend'] ?? '' }}
                </span>
            </article>
            <article class="admin-analytics__stat" aria-label="New patient accounts in period: {{ $summary['new_patients'] ?? 0 }}">
                <span class="admin-analytics__stat-label">New patients</span>
                <span class="admin-analytics__stat-value">{{ number_format($summary['new_patients'] ?? 0) }}</span>
                <span class="admin-analytics__stat-trend {{ ($summary['new_patients_trend_up'] ?? false) ? 'is-positive' : '' }}">
                    {{ $summary['new_patients_trend'] ?? '' }}
                </span>
            </article>
            <article class="admin-analytics__stat" aria-label="Subscriptions expiring within 30 days: {{ $summary['subscriptions_expiring_soon'] ?? 0 }}">
                <span class="admin-analytics__stat-label">Expiring soon</span>
                <span class="admin-analytics__stat-value">{{ number_format($summary['subscriptions_expiring_soon'] ?? 0) }}</span>
                <span class="admin-analytics__stat-trend">Within 30 days</span>
            </article>
            <article class="admin-analytics__stat" aria-label="Therapists at storage limit: {{ $summary['storage_at_limit'] ?? 0 }}">
                <span class="admin-analytics__stat-label">Storage at limit</span>
                <span class="admin-analytics__stat-value">{{ number_format($summary['storage_at_limit'] ?? 0) }}</span>
                <span class="admin-analytics__stat-trend">{{ $summary['storage_near_limit'] ?? 0 }} near limit</span>
            </article>
        </div>
    </section>

    <section aria-labelledby="admin-analytics-growth-heading">
        <h2 id="admin-analytics-growth-heading" class="admin-analytics__section-title">Growth trends</h2>
        <div class="admin-analytics__charts">
            <article class="admin-analytics__card admin-analytics__chart-card" aria-label="Therapist sign-ups over selected period">
                <h3 class="admin-analytics__chart-title">Therapist sign-ups</h3>
                <div class="admin-analytics__chart-canvas-wrap" wire:ignore>
                    @if ($therapistGrowth['has_data'] ?? false)
                        <canvas id="admin-chart-therapist-growth" role="img" aria-label="Line chart of therapist sign-ups"></canvas>
                    @else
                        <div class="admin-analytics__empty">
                            <p class="admin-analytics__empty-title">No therapist sign-ups in this period</p>
                            <p class="admin-analytics__empty-text">Try a wider date range to see platform growth.</p>
                        </div>
                    @endif
                </div>
            </article>

            <article class="admin-analytics__card admin-analytics__chart-card" aria-label="New patient accounts over selected period">
                <h3 class="admin-analytics__chart-title">Patient account growth</h3>
                <div class="admin-analytics__chart-canvas-wrap" wire:ignore>
                    @if ($patientGrowth['has_data'] ?? false)
                        <canvas id="admin-chart-patient-growth" role="img" aria-label="Line chart of new patient accounts"></canvas>
                    @else
                        <div class="admin-analytics__empty">
                            <p class="admin-analytics__empty-title">No new patient accounts in this period</p>
                            <p class="admin-analytics__empty-text">Patient counts use account creation dates only — no clinical data.</p>
                        </div>
                    @endif
                </div>
            </article>
        </div>
    </section>

    <section aria-labelledby="admin-analytics-subscriptions-heading">
        <h2 id="admin-analytics-subscriptions-heading" class="admin-analytics__section-title">Subscriptions</h2>
        <div class="admin-analytics__charts admin-analytics__charts--subscriptions">
            <article class="admin-analytics__card admin-analytics__chart-card admin-analytics__chart-card--donut" aria-label="Subscription status breakdown">
                <h3 class="admin-analytics__chart-title">Status breakdown</h3>
                <div class="admin-analytics__chart-canvas-wrap admin-analytics__chart-canvas-wrap--donut" wire:ignore>
                    @if ($subscriptionBreakdown['has_data'] ?? false)
                        <canvas id="admin-chart-subscription-status" role="img" aria-label="Donut chart of subscription statuses"></canvas>
                    @else
                        <div class="admin-analytics__empty">
                            <p class="admin-analytics__empty-title">No subscriptions yet</p>
                            <p class="admin-analytics__empty-text">Subscription records will appear once therapists are assigned plans.</p>
                        </div>
                    @endif
                </div>
            </article>

            <article class="admin-analytics__card admin-analytics__placeholder-card" aria-label="Revenue analytics availability">
                <h3 class="admin-analytics__chart-title">Revenue analytics</h3>
                <div class="admin-analytics__empty">
                    @if ($revenueAvailability['has_sufficient_data'] ?? false)
                        <p class="admin-analytics__empty-title">Revenue charts coming soon</p>
                        <p class="admin-analytics__empty-text">Sufficient payment history detected. MRR and revenue-by-plan charts will ship with the Billing module.</p>
                    @else
                        <p class="admin-analytics__empty-title">Insufficient payment data</p>
                        <p class="admin-analytics__empty-text">{{ $revenueAvailability['message'] ?? 'Revenue analytics will populate once the Billing module is live.' }}</p>
                    @endif
                </div>
            </article>
        </div>
    </section>

    <section aria-labelledby="admin-analytics-limits-heading">
        <h2 id="admin-analytics-limits-heading" class="admin-analytics__section-title">Therapists nearing limits</h2>
        <div class="admin-analytics__card">
            @if (count($therapistLimits) > 0)
                <div class="admin-analytics__table-wrap">
                    <table class="admin-analytics__table">
                        <thead>
                            <tr>
                                <th scope="col">Therapist</th>
                                <th scope="col">Alert</th>
                                <th scope="col">Storage</th>
                                <th scope="col">Subscription ends</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($therapistLimits as $row)
                                <tr wire:key="admin-analytics-limit-{{ $row['profile_id'] }}">
                                    <td>{{ $row['name'] }}</td>
                                    <td>
                                        <span class="admin-analytics__badge {{ str_contains($row['limit_type_label'], 'limit') ? 'admin-analytics__badge--danger' : 'admin-analytics__badge--warning' }}">
                                            {{ $row['limit_type_label'] }}
                                        </span>
                                    </td>
                                    <td>{{ $row['storage_label'] }} ({{ number_format($row['storage_percent'], 1) }}%)</td>
                                    <td>{{ $row['subscription_ends_at'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="admin-analytics__empty">
                    <p class="admin-analytics__empty-title">No therapists nearing limits</p>
                    <p class="admin-analytics__empty-text">Therapists within 80% storage usage or expiring within 30 days will appear here.</p>
                </div>
            @endif
        </div>
    </section>
</div>

@php
    $chartPayload = $this->chartPayload;
@endphp

<script
    type="application/json"
    id="admin-analytics-chart-payload"
    wire:key="admin-analytics-charts-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ md5(json_encode($chartPayload)) }}"
>
    @json($chartPayload)
</script>

<x-chart-js-script :dataAttributes="['admin-analytics-chartjs' => '1']" async />

@script
<script nonce="{{ $cspNonce }}">
    (function () {
        var chartInstances = window.__adminAnalyticsChartInstances || {};
        window.__adminAnalyticsChartInstances = chartInstances;

        var primaryColor = '#3E6AB3';
        var successColor = '#4CAF93';

        function destroyCharts() {
            Object.keys(chartInstances).forEach(function (key) {
                if (chartInstances[key]) {
                    chartInstances[key].destroy();
                    delete chartInstances[key];
                }
            });
        }

        function readPayload() {
            var node = document.getElementById('admin-analytics-chart-payload');

            if (!node || !node.textContent) {
                return {};
            }

            try {
                return JSON.parse(node.textContent);
            } catch (error) {
                return {};
            }
        }

        function createLineChart(canvasId, labels, counts, label) {
            var canvas = document.getElementById(canvasId);

            if (!canvas || typeof Chart === 'undefined') {
                return null;
            }

            var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            return new Chart(canvas, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: label,
                        data: counts,
                        borderColor: primaryColor,
                        backgroundColor: 'rgba(62, 106, 179, 0.12)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 3,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: reducedMotion ? false : undefined,
                    plugins: {
                        legend: { display: false },
                    },
                    scales: {
                        x: { grid: { display: false } },
                        y: { beginAtZero: true, ticks: { precision: 0 } },
                    },
                },
            });
        }

        function createDonutChart(canvasId, segments) {
            var canvas = document.getElementById(canvasId);

            if (!canvas || typeof Chart === 'undefined') {
                return null;
            }

            var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            return new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels: segments.map(function (segment) { return segment.label; }),
                    datasets: [{
                        data: segments.map(function (segment) { return segment.value; }),
                        backgroundColor: segments.map(function (segment) { return segment.color; }),
                        borderWidth: 0,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: reducedMotion ? false : undefined,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                padding: 10,
                                font: { size: 11 },
                            },
                        },
                    },
                },
            });
        }

        function ensureChartJs(callback) {
            if (typeof Chart !== 'undefined') {
                callback();
                return;
            }

            var script = document.querySelector('script[data-admin-analytics-chartjs="1"]');

            if (!script) {
                callback();
                return;
            }

            script.addEventListener('load', callback, { once: true });
        }

        function bootstrapCharts() {
            if (!document.querySelector('.admin-analytics')) {
                destroyCharts();
                return;
            }

            destroyCharts();

            var payload = readPayload();

            if (payload.therapistGrowth && payload.therapistGrowth.has_data) {
                chartInstances.therapistGrowth = createLineChart(
                    'admin-chart-therapist-growth',
                    payload.therapistGrowth.labels,
                    payload.therapistGrowth.counts,
                    'Therapist sign-ups',
                );
            }

            if (payload.patientGrowth && payload.patientGrowth.has_data) {
                chartInstances.patientGrowth = createLineChart(
                    'admin-chart-patient-growth',
                    payload.patientGrowth.labels,
                    payload.patientGrowth.counts,
                    'New patient accounts',
                );
            }

            if (payload.subscriptionBreakdown && payload.subscriptionBreakdown.has_data) {
                chartInstances.subscriptionStatus = createDonutChart(
                    'admin-chart-subscription-status',
                    payload.subscriptionBreakdown.status.donut_data,
                );
            }
        }

        ensureChartJs(function () {
            if (typeof Chart !== 'undefined') {
                Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
                Chart.defaults.font.size = 12;
                Chart.defaults.color = '#6B7280';
            }

            bootstrapCharts();
        });

        $wire.on('admin-analytics-updated', function () {
            ensureChartJs(bootstrapCharts);
        });
    })();
</script>
@endscript
</x-filament::page>
