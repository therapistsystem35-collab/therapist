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
                        wire:target="setPeriod, applyFilters, clearDateRange"
                    >Weekly</button>
                    <button
                        type="button"
                        class="{{ $period === 'monthly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                        wire:click="setPeriod('monthly')"
                        wire:loading.attr="disabled"
                        wire:target="setPeriod, applyFilters, clearDateRange"
                    >Monthly</button>
                    <button
                        type="button"
                        class="{{ $period === 'yearly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                        wire:click="setPeriod('yearly')"
                        wire:loading.attr="disabled"
                        wire:target="setPeriod, applyFilters, clearDateRange"
                    >Yearly</button>
                </div>
            </div>

                <div class="admin-analytics__filter-group">
                <label class="admin-analytics__filter-label" for="admin-analytics-date-from">Custom date range</label>
                <div class="admin-analytics__date-range">
                    <input
                        type="date"
                        id="admin-analytics-date-from"
                        wire:model.live="dateFrom"
                        aria-label="From date"
                    >
                    <span class="admin-analytics__date-separator" aria-hidden="true">to</span>
                    <input
                        type="date"
                        id="admin-analytics-date-to"
                        wire:model.live="dateTo"
                        aria-label="To date"
                    >
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                        wire:click="applyFilters"
                        @disabled(! $this->canApplyCustomDateRange())
                        wire:loading.attr="disabled"
                        wire:target="applyFilters"
                    >
                        <span class="pcd-btn__label">Apply</span>
                    </button>
                    @if (! blank($dateFrom) && ! blank($dateTo))
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--ghost pcd-btn--section-edit"
                            wire:click="clearDateRange"
                            aria-label="Clear date range"
                        >
                            <span class="pcd-btn__label">Clear</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>

        <div class="admin-analytics__toolbar-actions">
            <x-physio.export-form
                route="filament.admin.exports.analytics"
                :fields="array_filter([
                    'period' => $period,
                    'date_from' => $dateFrom !== '' ? $dateFrom : null,
                    'date_to' => $dateTo !== '' ? $dateTo : null,
                ])"
                button-class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                label="Export CSV"
            />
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
                <span class="admin-analytics__stat-trend {{ ($summary['new_therapists_trend_up'] ?? false) ? 'is-positive' : (str_starts_with($summary['new_therapists_trend'] ?? '', '-') ? 'is-negative' : '') }}">
                    @if ($summary['new_therapists_trend_up'] ?? false)
                        <span aria-hidden="true">&uarr;</span>
                    @elseif (str_starts_with($summary['new_therapists_trend'] ?? '', '-'))
                        <span aria-hidden="true">&darr;</span>
                    @endif
                    {{ $summary['new_therapists_trend'] ?? '' }}
                </span>
            </article>
            <article class="admin-analytics__stat" aria-label="New patient accounts in period: {{ $summary['new_patients'] ?? 0 }}">
                <span class="admin-analytics__stat-label">New patients</span>
                <span class="admin-analytics__stat-value">{{ number_format($summary['new_patients'] ?? 0) }}</span>
                <span class="admin-analytics__stat-trend {{ ($summary['new_patients_trend_up'] ?? false) ? 'is-positive' : (str_starts_with($summary['new_patients_trend'] ?? '', '-') ? 'is-negative' : '') }}">
                    @if ($summary['new_patients_trend_up'] ?? false)
                        <span aria-hidden="true">&uarr;</span>
                    @elseif (str_starts_with($summary['new_patients_trend'] ?? '', '-'))
                        <span aria-hidden="true">&darr;</span>
                    @endif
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
        @php
            $payload = is_array($chartPayload) ? $chartPayload : [];
            $therapistGrowth = $payload['therapistGrowth'] ?? ['has_data' => false];
            $patientGrowth = $payload['patientGrowth'] ?? ['has_data' => false];
            $subscriptionBreakdown = $payload['subscriptionBreakdown'] ?? ['has_data' => false];
            $chartsReady = $chartsLoaded === true;
        @endphp
        <div class="admin-analytics__charts">
            <article class="admin-analytics__card admin-analytics__chart-card" aria-label="Therapist sign-ups over selected period">
                <h3 class="admin-analytics__chart-title">Therapist sign-ups</h3>
                <div class="admin-analytics__chart-canvas-wrap">
                    @if (! $chartsReady)
                        <p class="admin-analytics__stat-trend">Loading chart…</p>
                    @elseif ($therapistGrowth['has_data'] ?? false)
                        <canvas id="admin-chart-therapist-growth" wire:ignore role="img" aria-label="Line chart of therapist sign-ups"></canvas>
                    @else
                        <x-ui.empty-state
                            title="No therapist sign-ups in this period"
                            description="Try a wider date range to see platform growth."
                            icon="chart-bar"
                            size="compact"
                        />
                    @endif
                </div>
            </article>

            <article class="admin-analytics__card admin-analytics__chart-card" aria-label="New patient accounts over selected period">
                <h3 class="admin-analytics__chart-title">Patient account growth</h3>
                <div class="admin-analytics__chart-canvas-wrap">
                    @if (! $chartsReady)
                        <p class="admin-analytics__stat-trend">Loading chart…</p>
                    @elseif ($patientGrowth['has_data'] ?? false)
                        <canvas id="admin-chart-patient-growth" wire:ignore role="img" aria-label="Line chart of new patient accounts"></canvas>
                    @else
                        <x-ui.empty-state
                            title="No new patient accounts in this period"
                            description="Patient counts use account creation dates only — no clinical data."
                            icon="chart-bar"
                            size="compact"
                        />
                    @endif
                </div>
            </article>
        </div>
    </section>

    <section aria-labelledby="admin-analytics-subscriptions-heading">
        <h2 id="admin-analytics-subscriptions-heading" class="admin-analytics__section-title">Subscriptions</h2>
        <div class="admin-analytics__charts admin-analytics__charts--subscriptions">
            <article class="admin-analytics__card admin-analytics__chart-card admin-analytics__chart-card--donut" aria-label="Subscription status breakdown">
                <h3 class="admin-analytics__chart-title">
                    Status breakdown
                    <span class="admin-analytics__chart-title-meta">All time</span>
                </h3>
                <div class="admin-analytics__chart-canvas-wrap admin-analytics__chart-canvas-wrap--donut">
                    @if (! $chartsReady)
                        <p class="admin-analytics__stat-trend">Loading chart…</p>
                    @elseif ($subscriptionBreakdown['has_data'] ?? false)
                        <canvas id="admin-chart-subscription-status" wire:ignore role="img" aria-label="Donut chart of subscription statuses (all time)"></canvas>
                    @else
                        <x-ui.empty-state
                            title="No subscriptions yet"
                            description="Subscription records will appear once therapists are assigned plans."
                            icon="chart-pie"
                            size="compact"
                        />
                    @endif
                </div>
            </article>

            <article class="admin-analytics__card admin-analytics__placeholder-card" aria-label="Revenue analytics availability">
                <h3 class="admin-analytics__chart-title">Revenue analytics</h3>
                @if ($revenueAvailability['has_sufficient_data'] ?? false)
                    <x-ui.empty-state
                        title="Revenue charts coming soon"
                        description="Sufficient payment history detected. MRR and revenue-by-plan charts will ship with the Billing module."
                        icon="banknotes"
                        size="compact"
                    />
                @else
                    <x-ui.empty-state
                        title="Insufficient payment data"
                        description="{{ $revenueAvailability['message'] ?? 'Revenue analytics will populate once the Billing module is live.' }}"
                        icon="banknotes"
                        size="compact"
                    />
                @endif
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
                <x-ui.empty-state
                    title="No therapists nearing limits"
                    description="Therapists within 80% storage usage or expiring within 30 days will appear here."
                    icon="exclamation-triangle"
                    size="compact"
                />
            @endif
        </div>
    </section>
</div>

@php
    $chartPayload = is_array($chartPayload) ? $chartPayload : [];
@endphp

<script
    type="application/json"
    id="admin-analytics-chart-payload"
    wire:key="admin-analytics-charts-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $chartsRevision }}-{{ md5(json_encode($chartPayload)) }}"
>
    @json($chartPayload)
</script>

<x-chart-js-script :dataAttributes="['admin-analytics-chartjs' => '1']" async />

@script
<script nonce="{{ $cspNonce }}">
    (function () {
        var chartInstances = window.__adminAnalyticsChartInstances || {};
        window.__adminAnalyticsChartInstances = chartInstances;

        function themeToken(name, fallback) {
            var root = document.querySelector('.admin-analytics');

            if (!root) {
                return fallback;
            }

            var value = getComputedStyle(root).getPropertyValue(name).trim();

            return value !== '' ? value : fallback;
        }

        function themeColors() {
            return {
                primary: themeToken('--admin-dash-primary', '#3e6ab3'),
                muted: themeToken('--admin-dash-muted', '#6b7280'),
                border: themeToken('--admin-dash-border', '#e5e7eb'),
            };
        }

        function withAlpha(color, alpha) {
            var match = /^#([0-9a-f]{6})$/i.exec(color);

            if (!match) {
                return color;
            }

            var value = parseInt(match[1], 16);

            return 'rgba(' + ((value >> 16) & 255) + ', ' + ((value >> 8) & 255) + ', ' + (value & 255) + ', ' + alpha + ')';
        }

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

        function createLineChart(canvasId, labels, counts, label, theme) {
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
                        borderColor: theme.primary,
                        backgroundColor: withAlpha(theme.primary, 0.12),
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
                        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: theme.border } },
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
            var theme = themeColors();

            if (typeof Chart !== 'undefined') {
                Chart.defaults.color = theme.muted;
            }

            if (payload.therapistGrowth && payload.therapistGrowth.has_data) {
                chartInstances.therapistGrowth = createLineChart(
                    'admin-chart-therapist-growth',
                    payload.therapistGrowth.labels,
                    payload.therapistGrowth.counts,
                    'Therapist sign-ups',
                    theme,
                );
            }

            if (payload.patientGrowth && payload.patientGrowth.has_data) {
                chartInstances.patientGrowth = createLineChart(
                    'admin-chart-patient-growth',
                    payload.patientGrowth.labels,
                    payload.patientGrowth.counts,
                    'New patient accounts',
                    theme,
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
            }

            bootstrapCharts();
        });

        $wire.on('admin-analytics-updated', function () {
            ensureChartJs(bootstrapCharts);
        });

        if (!window.__adminAnalyticsDarkObserver) {
            var wasDark = document.documentElement.classList.contains('dark');

            var darkObserver = new MutationObserver(function () {
                var isDark = document.documentElement.classList.contains('dark');

                if (isDark === wasDark) {
                    return;
                }

                wasDark = isDark;

                if (document.querySelector('.admin-analytics')) {
                    ensureChartJs(bootstrapCharts);
                }
            });

            darkObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
            window.__adminAnalyticsDarkObserver = darkObserver;
        }
    })();
</script>
@endscript
</x-filament::page>
