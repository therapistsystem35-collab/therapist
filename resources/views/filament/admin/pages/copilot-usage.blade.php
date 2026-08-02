<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/copilot-usage.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/copilot-usage.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="copilot-usage-page"
        data-copilot-usage-page
        x-data="{
            detailsModalOpen: false,
            viewingDraft: null,
            rowsById: {},
            init() {
                this.syncDetailRows();
            },
            syncDetailRows() {
                var node = document.getElementById('copilot-usage-detail-rows');
                if (!node || !node.textContent) {
                    this.rowsById = {};
                    return;
                }
                try {
                    this.rowsById = JSON.parse(node.textContent) || {};
                } catch (error) {
                    this.rowsById = {};
                }
            },
            openDetailsById(id) {
                var row = this.rowsById[String(id)] || this.rowsById[id];
                if (!row) return;
                this.viewingDraft = row;
                this.detailsModalOpen = true;
            },
            closeDetailsModal() {
                this.detailsModalOpen = false;
                this.viewingDraft = null;
                $wire.resetDetailsForm();
            },
            formatNumber(value) {
                return Number(value || 0).toLocaleString();
            },
        }"
        x-effect="document.body.style.overflow = detailsModalOpen ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Copilot Usage"
            subtitle="Review therapist Copilot turns, token usage, and chat session activity."
        />

        <section class="copilot-usage-page__stats" aria-label="Copilot usage summary">
            <article class="copilot-usage-page__stat">
                <p class="copilot-usage-page__stat-label">Total turns</p>
                <p class="copilot-usage-page__stat-value">{{ number_format($summary->totalTurns) }}</p>
                <p class="copilot-usage-page__stat-hint">Matching current filters</p>
            </article>
            <article class="copilot-usage-page__stat">
                <p class="copilot-usage-page__stat-label">Total tokens</p>
                <p class="copilot-usage-page__stat-value">{{ number_format($summary->totalTokens) }}</p>
                <p class="copilot-usage-page__stat-hint">Prompt + response summed</p>
            </article>
            <article class="copilot-usage-page__stat">
                <p class="copilot-usage-page__stat-label">Unique sessions</p>
                <p class="copilot-usage-page__stat-value">{{ number_format($summary->uniqueSessions) }}</p>
                <p class="copilot-usage-page__stat-hint">Chat box session ids</p>
            </article>
            <article class="copilot-usage-page__stat">
                <p class="copilot-usage-page__stat-label">Avg duration</p>
                <p class="copilot-usage-page__stat-value">{{ number_format($summary->avgDurationMs) }}<span class="copilot-usage-page__stat-unit">ms</span></p>
                <p class="copilot-usage-page__stat-hint">{{ number_format($summary->uniqueTherapists) }} therapists</p>
            </article>
        </section>

        <section class="copilot-usage-page__panel" aria-label="Copilot turn logs">
            <div class="copilot-usage-page__toolbar" role="search" aria-label="Copilot usage filters">
                <div class="copilot-usage-page__toolbar-group copilot-usage-page__toolbar-group--search">
                    <label for="copilot-usage-search">Search</label>
                    <input
                        id="copilot-usage-search"
                        type="search"
                        placeholder="Session id or therapist id…"
                        wire:model.live.debounce.300ms="search"
                    >
                </div>

                <div class="copilot-usage-page__toolbar-group copilot-usage-page__toolbar-group--filter">
                    <label for="copilot-usage-date-preset">Created</label>
                    <select id="copilot-usage-date-preset" wire:model.live="datePreset">
                        <option value="all">All time</option>
                        <option value="last_7">Last 7 days</option>
                        <option value="last_30">Last 30 days</option>
                        <option value="last_90">Last 90 days</option>
                    </select>
                </div>

                @if ($this->hasActiveFilters())
                    <div class="copilot-usage-page__toolbar-group copilot-usage-page__toolbar-group--actions">
                        <span class="copilot-usage-page__toolbar-spacer" aria-hidden="true">&nbsp;</span>
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit copilot-usage-page__clear-filters-btn"
                            wire:click="clearFilters"
                        >
                            <span class="pcd-btn__label">Clear filters</span>
                        </button>
                    </div>
                @endif
            </div>

            <p class="copilot-usage-page__summary" aria-live="polite">
                {{ number_format($logs->total()) }}
                {{ \Illuminate\Support\Str::plural('turn', $logs->total()) }}
                @if ($search !== '')
                    matching “{{ $search }}”
                @endif
                @if ($datePreset !== 'all')
                    with active date filter
                @endif
            </p>

            @if ($logs->isEmpty())
                <div class="copilot-usage-page__empty">
                    <x-filament::icon icon="heroicon-o-chat-bubble-left-right" aria-hidden="true" />
                    <p class="copilot-usage-page__empty-title">
                        {{ $this->hasActiveFilters() ? 'No turns match your filters.' : 'No Copilot turns logged yet.' }}
                    </p>
                    <p>Token usage from therapist Copilot chats will appear here.</p>
                </div>
            @else
                <div class="copilot-usage-page__table-wrap">
                    <table class="copilot-usage-page__table">
                        <thead>
                            <tr>
                                <th>Created</th>
                                <th>Session</th>
                                <th>Therapist</th>
                                <th>Prompt</th>
                                <th>Tokens</th>
                                <th>Domain</th>
                                <th>Duration</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr wire:key="copilot-turn-{{ $log->id }}">
                                    <td data-label="Created">
                                        <time datetime="{{ $log->created_at?->toIso8601String() }}">
                                            {{ $log->created_at?->format('Y-m-d H:i') ?? '—' }}
                                        </time>
                                    </td>
                                    <td data-label="Session">
                                        <code class="copilot-usage-page__mono" title="{{ $log->chat_session_id }}">
                                            {{ \Illuminate\Support\Str::limit((string) $log->chat_session_id, 13, '…') }}
                                        </code>
                                    </td>
                                    <td data-label="Therapist">
                                        <span class="copilot-usage-page__strong">{{ $log->therapist_id }}</span>
                                    </td>
                                    <td data-label="Prompt">
                                        <span class="copilot-usage-page__snippet">{{ \Illuminate\Support\Str::limit((string) ($log->prompt ?? ''), 72) }}</span>
                                    </td>
                                    <td data-label="Tokens">
                                        <span class="copilot-usage-page__tokens" title="Prompt / response / total">
                                            {{ number_format((int) $log->prompt_tokens) }}
                                            /
                                            {{ number_format((int) $log->response_tokens) }}
                                            /
                                            {{ number_format((int) $log->total_tokens) }}
                                        </span>
                                    </td>
                                    <td data-label="Domain">
                                        <span class="copilot-usage-page__badge">{{ $log->tool_domain ?? '—' }}{{ $log->tool_profile ? ' · '.$log->tool_profile : '' }}</span>
                                        <span class="copilot-usage-page__meta">{{ (int) ($log->tools_loaded ?? 0) }} tools · {{ (int) ($log->llm_calls ?? 0) }} calls{{ $log->response_strategy ? ' · '.$log->response_strategy : '' }}</span>
                                    </td>
                                    <td data-label="Duration">
                                        {{ number_format((int) $log->duration_ms) }} ms
                                    </td>
                                    <td class="copilot-usage-page__actions" data-label="Actions">
                                        <button
                                            type="button"
                                            class="copilot-usage-page__icon-btn"
                                            x-on:click="openDetailsById({{ (int) $log->id }})"
                                            aria-label="View details for turn {{ $log->id }}"
                                        >
                                            <x-filament::icon icon="heroicon-o-eye" class="copilot-usage-page__icon-btn-icon" />
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="copilot-usage-page__pagination" wire:key="copilot-usage-pagination-{{ $logs->currentPage() }}-{{ $perPage }}">
                    <div class="copilot-usage-page__pagination-limits">
                        <label for="copilot-usage-per-page">Rows per page</label>
                        <select id="copilot-usage-per-page" wire:model.live="perPage" aria-label="Rows per page">
                            <option value="10">10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                    </div>

                    <x-ui.pagination-numbered
                        :total="$logs->total()"
                        :per-page="$logs->perPage()"
                        :current-page="$logs->currentPage()"
                        :last-page="$logs->lastPage()"
                        on-page="gotoCopilotUsagePage"
                        label="turns"
                    />
                </div>
            @endif
        </section>

        <section class="copilot-usage-page__charts" aria-labelledby="copilot-usage-charts-heading">
            <div class="copilot-usage-page__charts-head">
                <h2 id="copilot-usage-charts-heading" class="copilot-usage-page__charts-title">Usage analytics</h2>
                <p class="copilot-usage-page__charts-window">{{ $chartWindowLabel }}</p>
            </div>

            <div class="copilot-usage-page__charts-grid">
                <article class="copilot-usage-page__chart-card">
                    <h3 class="copilot-usage-page__chart-title">Turns over time</h3>
                    <div class="copilot-usage-page__chart-canvas-wrap">
                        <canvas id="copilot-usage-turns-chart" aria-label="Line chart of Copilot turns per day"></canvas>
                    </div>
                </article>

                <article class="copilot-usage-page__chart-card">
                    <h3 class="copilot-usage-page__chart-title">Tokens over time</h3>
                    <div class="copilot-usage-page__chart-canvas-wrap">
                        <canvas id="copilot-usage-tokens-chart" aria-label="Line chart of Copilot tokens per day"></canvas>
                    </div>
                </article>

                <article class="copilot-usage-page__chart-card copilot-usage-page__chart-card--wide">
                    <h3 class="copilot-usage-page__chart-title">Top therapists by turns</h3>
                    <div class="copilot-usage-page__chart-canvas-wrap">
                        <canvas id="copilot-usage-therapists-chart" aria-label="Bar chart of top therapists by Copilot turns"></canvas>
                    </div>
                </article>
            </div>
        </section>

        <div wire:ignore>
            @include('filament.admin.pages.partials.copilot-usage-details-modal')
        </div>
    </div>

    <script
        type="application/json"
        id="copilot-usage-detail-rows"
        wire:key="copilot-usage-rows-{{ $logs->currentPage() }}-{{ $datePreset }}-{{ $search }}-{{ $perPage }}-{{ md5(json_encode($detailRowsById)) }}"
    >
        @json($detailRowsById)
    </script>

    <script
        type="application/json"
        id="copilot-usage-chart-payload"
        wire:key="copilot-usage-charts-{{ $datePreset }}-{{ $search }}-{{ md5(json_encode($chartPayload)) }}"
    >
        @json($chartPayload)
    </script>

    <x-chart-js-script :dataAttributes="['copilot-usage-chartjs' => '1']" async />

    @script
    <script nonce="{{ $cspNonce }}">
        (function () {
            var chartInstances = window.__copilotUsageChartInstances || {};
            window.__copilotUsageChartInstances = chartInstances;

            function themeToken(name, fallback) {
                var root = document.querySelector('.copilot-usage-page');
                if (!root) return fallback;
                var value = getComputedStyle(root).getPropertyValue(name).trim();
                return value !== '' ? value : fallback;
            }

            function themeColors() {
                return {
                    primary: themeToken('--cu-primary', '#3e6ab3'),
                    muted: themeToken('--cu-text-muted', '#6b7280'),
                    border: themeToken('--cu-border-soft', '#eef2f7'),
                    secondary: '#4caf93',
                };
            }

            function withAlpha(color, alpha) {
                var match = /^#([0-9a-f]{6})$/i.exec(color);
                if (!match) return color;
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
                var node = document.getElementById('copilot-usage-chart-payload');
                if (!node || !node.textContent) return {};
                try {
                    return JSON.parse(node.textContent);
                } catch (error) {
                    return {};
                }
            }

            function syncDetailRowsFromDom() {
                var page = document.querySelector('[data-copilot-usage-page]');
                if (!page || !page._x_dataStack || !page._x_dataStack[0]) return;
                if (typeof page._x_dataStack[0].syncDetailRows === 'function') {
                    page._x_dataStack[0].syncDetailRows();
                }
            }

            function createLineChart(canvasId, labels, values, label, color, theme) {
                var canvas = document.getElementById(canvasId);
                if (!canvas || typeof Chart === 'undefined') return null;
                var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

                return new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: label,
                            data: values,
                            borderColor: color,
                            backgroundColor: withAlpha(color, 0.12),
                            fill: true,
                            tension: 0.3,
                            pointRadius: 2,
                            pointHoverRadius: 4,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: reducedMotion ? false : undefined,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: {
                                ticks: { color: theme.muted, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 },
                                grid: { display: false },
                            },
                            y: {
                                beginAtZero: true,
                                ticks: { color: theme.muted, precision: 0 },
                                grid: { color: theme.border },
                            },
                        },
                    },
                });
            }

            function createBarChart(canvasId, labels, values, theme) {
                var canvas = document.getElementById(canvasId);
                if (!canvas || typeof Chart === 'undefined') return null;
                var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

                return new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Turns',
                            data: values,
                            backgroundColor: withAlpha(theme.primary, 0.75),
                            borderRadius: 6,
                            maxBarThickness: 42,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: reducedMotion ? false : undefined,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: {
                                ticks: { color: theme.muted },
                                grid: { display: false },
                            },
                            y: {
                                beginAtZero: true,
                                ticks: { color: theme.muted, precision: 0 },
                                grid: { color: theme.border },
                            },
                        },
                    },
                });
            }

            function renderCharts() {
                destroyCharts();
                var payload = readPayload();
                var theme = themeColors();
                var turns = payload.turns || { labels: [], values: [] };
                var tokens = payload.tokens || { labels: [], values: [] };
                var therapists = payload.therapists || { labels: [], values: [] };

                chartInstances.turns = createLineChart(
                    'copilot-usage-turns-chart',
                    turns.labels || [],
                    turns.values || [],
                    'Turns',
                    theme.primary,
                    theme
                );
                chartInstances.tokens = createLineChart(
                    'copilot-usage-tokens-chart',
                    tokens.labels || [],
                    tokens.values || [],
                    'Tokens',
                    theme.secondary,
                    theme
                );
                chartInstances.therapists = createBarChart(
                    'copilot-usage-therapists-chart',
                    therapists.labels || [],
                    therapists.values || [],
                    theme
                );
            }

            function ensureChartJs(callback) {
                if (typeof Chart !== 'undefined') {
                    callback();
                    return;
                }

                var attempts = 0;
                var timer = window.setInterval(function () {
                    attempts += 1;
                    if (typeof Chart !== 'undefined') {
                        window.clearInterval(timer);
                        callback();
                    } else if (attempts > 40) {
                        window.clearInterval(timer);
                    }
                }, 50);
            }

            ensureChartJs(renderCharts);
            syncDetailRowsFromDom();

            document.addEventListener('livewire:navigated', function () {
                ensureChartJs(renderCharts);
                syncDetailRowsFromDom();
            });

            Livewire.hook('morph.updated', function () {
                ensureChartJs(renderCharts);
                syncDetailRowsFromDom();
            });
        })();
    </script>
    @endscript
</x-filament::page>
