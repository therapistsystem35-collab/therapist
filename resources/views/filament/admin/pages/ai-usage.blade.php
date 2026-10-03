<x-filament::page>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/filament/Admin/Pages/ai-usage.css') }}?v={{ filemtime(public_path('css/filament/Admin/Pages/ai-usage.css')) }}">
    @endpush

<div class="admin-ai-usage" wire:loading.class="is-loading">
    <x-ui.admin-page-header
        title="AI Usage"
        subtitle="OpenAI case-brief requests across all therapists — tokens, status, and spend over time."
    />

    <div
        class="admin-ai-usage__live-region"
        role="status"
        aria-live="polite"
        aria-atomic="true"
    >
        @if ($summary !== [])
            AI usage updated for {{ blank($dateFrom) || blank($dateTo) ? $period : ($dateFrom.' to '.$dateTo) }} period.
        @endif
    </div>

    <section class="admin-ai-usage__card admin-ai-usage__toolbar" aria-label="AI usage period filters">
        <div class="admin-ai-usage__toolbar-main">
            <div class="admin-ai-usage__filter-group">
                <span class="admin-ai-usage__filter-label" id="admin-ai-usage-period-label">Period</span>
                <div class="admin-ai-usage__period-pills" role="group" aria-labelledby="admin-ai-usage-period-label">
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

            <div class="admin-ai-usage__filter-group">
                <label class="admin-ai-usage__filter-label" for="admin-ai-usage-date-from">Custom date range</label>
                <div class="admin-ai-usage__date-range">
                    <input
                        type="date"
                        id="admin-ai-usage-date-from"
                        wire:model.live="dateFrom"
                        aria-label="From date"
                    >
                    <span class="admin-ai-usage__date-separator" aria-hidden="true">to</span>
                    <input
                        type="date"
                        id="admin-ai-usage-date-to"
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

        <div class="admin-ai-usage__toolbar-side">
            <div class="admin-ai-usage__filter-group">
                <span class="admin-ai-usage__filter-label" id="admin-ai-usage-label-filter">Request</span>
                <div class="admin-ai-usage__period-pills" role="group" aria-labelledby="admin-ai-usage-label-filter">
                    <button type="button" class="{{ $labelFilter === 'all' ? 'is-active' : '' }}" wire:click="$set('labelFilter', 'all')">All</button>
                    <button type="button" class="{{ $labelFilter === 'request_1' ? 'is-active' : '' }}" wire:click="$set('labelFilter', 'request_1')">Clinical tools</button>
                    <button type="button" class="{{ $labelFilter === 'request_2' ? 'is-active' : '' }}" wire:click="$set('labelFilter', 'request_2')">Clinic card</button>
                </div>
            </div>
            <div class="admin-ai-usage__filter-group">
                <span class="admin-ai-usage__filter-label" id="admin-ai-usage-status-filter">Status</span>
                <div class="admin-ai-usage__period-pills" role="group" aria-labelledby="admin-ai-usage-status-filter">
                    <button type="button" class="{{ $statusFilter === 'all' ? 'is-active' : '' }}" wire:click="$set('statusFilter', 'all')">All</button>
                    <button type="button" class="{{ $statusFilter === 'success' ? 'is-active' : '' }}" wire:click="$set('statusFilter', 'success')">Success</button>
                    <button type="button" class="{{ $statusFilter === 'failed' ? 'is-active' : '' }}" wire:click="$set('statusFilter', 'failed')">Failed</button>
                </div>
            </div>
        </div>
    </section>

    <section aria-labelledby="admin-ai-usage-summary-heading">
        <div class="admin-ai-usage__section-head">
            <h2 id="admin-ai-usage-summary-heading" class="admin-ai-usage__section-title">Usage summary</h2>
            <p class="admin-ai-usage__cache-note">{{ $this->cacheMeta['label'] }}</p>
        </div>
        <div
            class="admin-ai-usage__stats"
            wire:loading.class="admin-ai-usage__stats--loading"
            wire:target="setPeriod, applyFilters, clearDateRange, labelFilter, statusFilter"
        >
            <article class="admin-ai-usage__stat" aria-label="Requests in period: {{ $summary['request_count'] ?? 0 }}">
                <span class="admin-ai-usage__stat-label">Requests</span>
                <span class="admin-ai-usage__stat-value">{{ number_format((int) ($summary['request_count'] ?? 0)) }}</span>
                <span class="admin-ai-usage__stat-trend {{ ($summary['request_trend_up'] ?? false) ? 'is-positive' : (str_starts_with((string) ($summary['request_trend'] ?? ''), '-') ? 'is-negative' : '') }}">
                    {{ $summary['request_trend'] ?? '' }}
                </span>
            </article>
            <article class="admin-ai-usage__stat" aria-label="Total tokens in period: {{ $summary['total_tokens'] ?? 0 }}">
                <span class="admin-ai-usage__stat-label">Total tokens</span>
                <span class="admin-ai-usage__stat-value">{{ number_format((int) ($summary['total_tokens'] ?? 0)) }}</span>
                <span class="admin-ai-usage__stat-trend {{ ($summary['token_trend_up'] ?? false) ? 'is-positive' : (str_starts_with((string) ($summary['token_trend'] ?? ''), '-') ? 'is-negative' : '') }}">
                    {{ $summary['token_trend'] ?? '' }}
                </span>
            </article>
            <article class="admin-ai-usage__stat" aria-label="Input tokens in period: {{ $summary['prompt_tokens'] ?? 0 }}">
                <span class="admin-ai-usage__stat-label">Input tokens</span>
                <span class="admin-ai-usage__stat-value">{{ number_format((int) ($summary['prompt_tokens'] ?? 0)) }}</span>
                <span class="admin-ai-usage__stat-trend">Prompt / input</span>
            </article>
            <article class="admin-ai-usage__stat" aria-label="Output tokens in period: {{ $summary['completion_tokens'] ?? 0 }}">
                <span class="admin-ai-usage__stat-label">Output tokens</span>
                <span class="admin-ai-usage__stat-value">{{ number_format((int) ($summary['completion_tokens'] ?? 0)) }}</span>
                <span class="admin-ai-usage__stat-trend">Completion / output</span>
            </article>
            <article class="admin-ai-usage__stat" aria-label="Successful requests: {{ $summary['success_count'] ?? 0 }}">
                <span class="admin-ai-usage__stat-label">Successful</span>
                <span class="admin-ai-usage__stat-value">{{ number_format((int) ($summary['success_count'] ?? 0)) }}</span>
                <span class="admin-ai-usage__stat-trend">{{ number_format((int) ($summary['failed_count'] ?? 0)) }} failed</span>
            </article>
            <article class="admin-ai-usage__stat" aria-label="Therapists with requests: {{ $summary['therapist_count'] ?? 0 }}">
                <span class="admin-ai-usage__stat-label">Therapists</span>
                <span class="admin-ai-usage__stat-value">{{ number_format((int) ($summary['therapist_count'] ?? 0)) }}</span>
                <span class="admin-ai-usage__stat-trend">With at least one request</span>
            </article>
        </div>
    </section>

    <section aria-labelledby="admin-ai-usage-charts-heading">
        <h2 id="admin-ai-usage-charts-heading" class="admin-ai-usage__section-title">Token trends</h2>
        @php
            $payload = is_array($chartPayload) ? $chartPayload : [];
            $dailyTokens = $payload['dailyTokens'] ?? ['has_data' => false];
            $labelSplit = $payload['labelSplit'] ?? ['has_data' => false];
            $chartsReady = $chartsLoaded === true;
        @endphp
        <div class="admin-ai-usage__charts">
            <article class="admin-ai-usage__card admin-ai-usage__chart-card" aria-label="Input and output tokens over selected period">
                <h3 class="admin-ai-usage__chart-title">Tokens over time</h3>
                <div class="admin-ai-usage__chart-canvas-wrap">
                    @if (! $chartsReady)
                        <p class="admin-ai-usage__stat-trend">Loading chart…</p>
                    @elseif ($dailyTokens['has_data'] ?? false)
                        <canvas id="admin-ai-usage-daily-tokens" wire:ignore role="img" aria-label="Line chart of input and output tokens"></canvas>
                    @else
                        <x-ui.empty-state
                            title="{{ $this->hasActiveFilters() ? 'No tokens in this period' : 'No token history yet' }}"
                            description="{{ $this->hasActiveFilters() ? 'Try a wider date range or clear the request filters.' : 'Charts appear after the first case brief generate.' }}"
                            icon="chart-bar"
                            size="compact"
                        />
                    @endif
                </div>
            </article>

            <article class="admin-ai-usage__card admin-ai-usage__chart-card admin-ai-usage__chart-card--donut" aria-label="Token split by request type">
                <h3 class="admin-ai-usage__chart-title">By request</h3>
                <div class="admin-ai-usage__chart-canvas-wrap admin-ai-usage__chart-canvas-wrap--donut">
                    @if (! $chartsReady)
                        <p class="admin-ai-usage__stat-trend">Loading chart…</p>
                    @elseif ($labelSplit['has_data'] ?? false)
                        <canvas id="admin-ai-usage-label-split" wire:ignore role="img" aria-label="Donut chart of tokens by request type"></canvas>
                    @else
                        <x-ui.empty-state
                            title="{{ $this->hasActiveFilters() ? 'No requests in this period' : 'No request split yet' }}"
                            description="{{ $this->hasActiveFilters() ? 'Clear filters to see the clinical tools vs clinic card split.' : 'Each generate stores two OpenAI requests.' }}"
                            icon="chart-pie"
                            size="compact"
                        />
                    @endif
                </div>
            </article>

            <article class="admin-ai-usage__card admin-ai-usage__chart-card admin-ai-usage__chart-card--bar" aria-label="Request count over selected period">
                <h3 class="admin-ai-usage__chart-title">Requests over time</h3>
                <div class="admin-ai-usage__chart-canvas-wrap">
                    @if (! $chartsReady)
                        <p class="admin-ai-usage__stat-trend">Loading chart…</p>
                    @elseif ($dailyTokens['has_data'] ?? false)
                        <canvas id="admin-ai-usage-daily-requests" wire:ignore role="img" aria-label="Bar chart of request counts"></canvas>
                    @else
                        <x-ui.empty-state
                            title="{{ $this->hasActiveFilters() ? 'No requests in this period' : 'No request history yet' }}"
                            description="{{ $this->hasActiveFilters() ? 'Try a wider date range or clear the request filters.' : 'Bars appear after the first case brief generate.' }}"
                            icon="chart-bar"
                            size="compact"
                        />
                    @endif
                </div>
            </article>
        </div>
    </section>

    <section class="admin-ai-usage__card admin-ai-usage__table-section tl-loading-table-anchor" aria-labelledby="admin-ai-usage-table-heading">
        <x-loading.table-overlay target="setPeriod,applyFilters,clearDateRange,gotoPage,labelFilter,statusFilter" />
        <div class="admin-ai-usage__section-head">
            <h2 id="admin-ai-usage-table-heading" class="admin-ai-usage__section-title">Requests</h2>
            <p class="admin-ai-usage__cache-note">
                {{ number_format($requests->total()) }}
                {{ $requests->total() === 1 ? 'request' : 'requests' }}
            </p>
        </div>

        @if ($requests->isEmpty())
            <x-ui.empty-state
                title="{{ $hasAnyRequests ? 'No requests in this period' : 'No AI requests yet' }}"
                description="{{ $hasAnyRequests ? 'Try a wider date range or clear the request filters.' : 'Case brief OpenAI calls will appear here after a generate.' }}"
                icon="cpu-chip"
                size="compact"
            />
        @else
            <div class="admin-ai-usage__table-wrap" role="region" aria-label="AI request log" tabindex="0">
                <table class="admin-ai-usage__table">
                    <caption class="admin-ai-usage__sr-only">OpenAI case-brief requests, newest first. Clinical payloads are not shown.</caption>
                    <thead>
                        <tr>
                            <th scope="col">When</th>
                            <th scope="col">Therapist</th>
                            <th scope="col">Request</th>
                            <th scope="col">Status</th>
                            <th scope="col">Model</th>
                            <th scope="col">Input</th>
                            <th scope="col">Output</th>
                            <th scope="col">Total</th>
                            <th scope="col">Duration</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($requests as $row)
                            <tr wire:key="admin-ai-usage-{{ $row['id'] }}">
                                <td>
                                    <time datetime="{{ $row['created_at_full'] }}" title="{{ $row['created_at_full'] }}">{{ $row['created_at'] }}</time>
                                </td>
                                <td>{{ $row['therapist_name'] }}</td>
                                <td>{{ $row['label_display'] }}</td>
                                <td>
                                    <span @class([
                                        'admin-ai-usage__badge',
                                        'admin-ai-usage__badge--success' => $row['status'] === 'success',
                                        'admin-ai-usage__badge--danger' => $row['status'] !== 'success',
                                    ])>{{ $row['status_display'] }}</span>
                                </td>
                                <td>{{ $row['model'] }}</td>
                                <td>{{ number_format((int) $row['prompt_tokens']) }}</td>
                                <td>{{ number_format((int) $row['completion_tokens']) }}</td>
                                <td>{{ number_format((int) $row['total_tokens']) }}</td>
                                <td>{{ $row['duration_label'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($requests->hasPages())
                <div class="admin-ai-usage__pagination">
                    {{ $requests->links() }}
                </div>
            @endif
        @endif
    </section>
</div>

@php
    $chartPayload = is_array($chartPayload) ? $chartPayload : [];
@endphp

<script
    type="application/json"
    id="admin-ai-usage-chart-payload"
    wire:key="admin-ai-usage-charts-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $labelFilter }}-{{ $statusFilter }}-{{ $chartsRevision }}-{{ md5(json_encode($chartPayload)) }}"
>
    @json($chartPayload)
</script>

<x-chart-js-script :dataAttributes="['admin-ai-usage-chartjs' => '1']" async />

@script
<script nonce="{{ $cspNonce }}">
    (function () {
        var chartInstances = window.__adminAiUsageChartInstances || {};
        window.__adminAiUsageChartInstances = chartInstances;

        function themeToken(name, fallback) {
            var root = document.querySelector('.admin-ai-usage');

            if (!root) {
                return fallback;
            }

            var value = getComputedStyle(root).getPropertyValue(name).trim();

            return value !== '' ? value : fallback;
        }

        function themeColors() {
            return {
                primary: themeToken('--admin-dash-primary', '#3e6ab3'),
                success: themeToken('--admin-dash-success-accent', '#4caf93'),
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
            var node = document.getElementById('admin-ai-usage-chart-payload');

            if (!node || !node.textContent) {
                return {};
            }

            try {
                return JSON.parse(node.textContent);
            } catch (error) {
                return {};
            }
        }

        function createTokenChart(canvasId, payload, theme) {
            var canvas = document.getElementById(canvasId);

            if (!canvas || typeof Chart === 'undefined') {
                return null;
            }

            var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            return new Chart(canvas, {
                type: 'line',
                data: {
                    labels: payload.labels,
                    datasets: [
                        {
                            label: 'Input tokens',
                            data: payload.prompt,
                            borderColor: theme.primary,
                            backgroundColor: withAlpha(theme.primary, 0.12),
                            fill: true,
                            tension: 0.3,
                            pointRadius: 3,
                        },
                        {
                            label: 'Output tokens',
                            data: payload.completion,
                            borderColor: theme.success,
                            backgroundColor: withAlpha(theme.success, 0.1),
                            fill: true,
                            tension: 0.3,
                            pointRadius: 3,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: reducedMotion ? false : undefined,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { boxWidth: 10, padding: 10, font: { size: 11 } },
                        },
                    },
                    scales: {
                        x: { grid: { display: false } },
                        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: theme.border } },
                    },
                },
            });
        }

        function createBarChart(canvasId, payload, theme) {
            var canvas = document.getElementById(canvasId);

            if (!canvas || typeof Chart === 'undefined') {
                return null;
            }

            var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            return new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: payload.labels,
                    datasets: [
                        {
                            label: 'Requests',
                            data: payload.requests,
                            backgroundColor: withAlpha(theme.primary, 0.72),
                            hoverBackgroundColor: theme.primary,
                            borderRadius: 6,
                            maxBarThickness: 36,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: reducedMotion ? false : undefined,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { boxWidth: 10, padding: 10, font: { size: 11 } },
                        },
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
                            labels: { boxWidth: 10, padding: 10, font: { size: 11 } },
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

            var script = document.querySelector('script[data-admin-ai-usage-chartjs="1"]');

            if (!script) {
                callback();
                return;
            }

            script.addEventListener('load', callback, { once: true });
        }

        function bootstrapCharts() {
            if (!document.querySelector('.admin-ai-usage')) {
                destroyCharts();
                return;
            }

            destroyCharts();

            var payload = readPayload();
            var theme = themeColors();

            if (typeof Chart !== 'undefined') {
                Chart.defaults.color = theme.muted;
            }

            if (payload.dailyTokens && payload.dailyTokens.has_data) {
                chartInstances.dailyTokens = createTokenChart(
                    'admin-ai-usage-daily-tokens',
                    payload.dailyTokens,
                    theme
                );
            }

            if (payload.labelSplit && payload.labelSplit.has_data) {
                chartInstances.labelSplit = createDonutChart(
                    'admin-ai-usage-label-split',
                    payload.labelSplit.donut_data
                );
            }

            if (payload.dailyTokens && payload.dailyTokens.has_data) {
                chartInstances.dailyRequests = createBarChart(
                    'admin-ai-usage-daily-requests',
                    payload.dailyTokens,
                    theme
                );
            }
        }

        ensureChartJs(function () {
            if (typeof Chart !== 'undefined') {
                Chart.defaults.font.family = 'Manrope, system-ui, sans-serif';
                Chart.defaults.font.size = 12;
            }

            bootstrapCharts();
        });

        $wire.on('admin-ai-usage-updated', function () {
            ensureChartJs(bootstrapCharts);
        });
    })();
</script>
@endscript
</x-filament::page>
