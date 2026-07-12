<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/billing.css') }}" rel="stylesheet">

    <div class="billing-page physio-billing">
        <header class="billing-page__header">
            <div>
                <h1 class="billing-page__title">Billing &amp; Usage</h1>
                <p class="billing-page__subtitle">Your account usage and subscription payment history.</p>
            </div>
        </header>

        <section class="physio-billing__section-card" aria-labelledby="physio-billing-usage-heading">
            <div class="physio-billing__section-head">
                <h2 id="physio-billing-usage-heading" class="physio-billing__section-title">Account usage</h2>
                <p class="physio-billing__section-subtitle">Current consumption against your plan limits.</p>
            </div>

            <div class="physio-billing__usage-grid">
                <article class="physio-billing__usage-card">
                    <div class="physio-billing__usage-card-head">
                        <div>
                            <p class="physio-billing__usage-label">Patients</p>
                            <p class="physio-billing__usage-value">{{ $this->usageStats['patients']['summary_label'] }}</p>
                        </div>
                        <span class="physio-billing__usage-icon">
                            <x-heroicon-o-users class="size-4" />
                        </span>
                    </div>

                    @if ($this->usageStats['patients']['is_unlimited'])
                        <p class="physio-billing__usage-caption">No patient limit on your account.</p>
                    @elseif ($this->usageStats['patients']['percent'] !== null)
                        <div class="physio-billing__usage-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $this->usageStats['patients']['percent'] }}">
                            <div @class([
                                'physio-billing__usage-meter-fill',
                                'w-['.$this->usageStats['patients']['percent'].'%]',
                            ])></div>
                        </div>
                        <p class="physio-billing__usage-caption">{{ $this->usageStats['patients']['percent'] }}% of your patient limit</p>
                    @else
                        <p class="physio-billing__usage-caption">{{ $this->usageStats['patients']['used_label'] }} patients on your account</p>
                    @endif

                    <div class="physio-billing__usage-chart-wrap">
                        <p class="physio-billing__usage-chart-label">New patients per day (last 30 days)</p>
                        @if ($this->usageTrends['patients']['has_data'])
                            <div
                                class="physio-billing__usage-chart"
                                wire:ignore
                                wire:key="physio-usage-patients-{{ md5(json_encode($this->usageTrends['patients'])) }}"
                            >
                                <canvas id="physio-usage-patients-chart"></canvas>
                            </div>
                        @else
                            <div class="physio-billing__usage-chart-empty">
                                <x-heroicon-o-chart-bar class="physio-billing__usage-chart-empty-icon" />
                                <p>No new patients in the last 30 days.</p>
                            </div>
                        @endif
                    </div>
                </article>

                <article class="physio-billing__usage-card">
                    <div class="physio-billing__usage-card-head">
                        <div>
                            <p class="physio-billing__usage-label">Storage</p>
                            <p class="physio-billing__usage-value">{{ $this->usageStats['storage']['summary_label'] }}</p>
                        </div>
                        <span class="physio-billing__usage-icon physio-billing__usage-icon--storage">
                            <x-heroicon-o-circle-stack class="size-4" />
                        </span>
                    </div>

                    @if ($this->usageStats['storage']['is_unlimited'])
                        <p class="physio-billing__usage-caption">No storage limit on your account.</p>
                    @elseif ($this->usageStats['storage']['percent'] !== null)
                        <div class="physio-billing__usage-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $this->usageStats['storage']['percent'] }}">
                            <div @class([
                                'physio-billing__usage-meter-fill',
                                'w-['.$this->usageStats['storage']['percent'].'%]',
                            ])></div>
                        </div>
                        <p class="physio-billing__usage-caption">{{ $this->usageStats['storage']['percent'] }}% of your storage limit</p>
                    @else
                        <p class="physio-billing__usage-caption">{{ $this->usageStats['storage']['used_label'] }} used</p>
                    @endif

                    <div class="physio-billing__usage-chart-wrap">
                        <p class="physio-billing__usage-chart-label">Storage uploaded per day (last 30 days)</p>
                        @if ($this->usageTrends['storage']['has_data'])
                            <div
                                class="physio-billing__usage-chart"
                                wire:ignore
                                wire:key="physio-usage-storage-{{ md5(json_encode($this->usageTrends['storage'])) }}"
                            >
                                <canvas id="physio-usage-storage-chart"></canvas>
                            </div>
                        @else
                            <div class="physio-billing__usage-chart-empty">
                                <x-heroicon-o-chart-bar class="physio-billing__usage-chart-empty-icon" />
                                <p>No storage uploads in the last 30 days.</p>
                            </div>
                        @endif
                    </div>
                </article>
            </div>
        </section>

        <section class="physio-billing__section-card" aria-labelledby="physio-billing-payments-heading">
            <div class="physio-billing__section-head">
                <h2 id="physio-billing-payments-heading" class="physio-billing__section-title">Payments</h2>
                <p class="physio-billing__section-subtitle">Subscription charges and transaction summary.</p>
            </div>

            <div class="physio-billing__stats">
                <article class="physio-billing__stat-card">
                    <div class="physio-billing__stat-head">
                        <p class="physio-billing__stat-label">Total paid</p>
                        <span class="physio-billing__stat-icon">
                            <x-heroicon-o-banknotes class="size-4" />
                        </span>
                    </div>
                    <p class="physio-billing__stat-value">{{ $this->billingStats['total_paid_formatted'] }}</p>
                    <p class="physio-billing__stat-caption">Successful payments</p>
                </article>

                <article class="physio-billing__stat-card">
                    <div class="physio-billing__stat-head">
                        <p class="physio-billing__stat-label">Paid payments</p>
                        <span class="physio-billing__stat-icon physio-billing__stat-icon--success">
                            <x-heroicon-o-check-circle class="size-4" />
                        </span>
                    </div>
                    <p class="physio-billing__stat-value">{{ number_format($this->billingStats['paid_count']) }}</p>
                    <p class="physio-billing__stat-caption">Completed transactions</p>
                </article>

                <article class="physio-billing__stat-card">
                    <div class="physio-billing__stat-head">
                        <p class="physio-billing__stat-label">Failed payments</p>
                        <span class="physio-billing__stat-icon physio-billing__stat-icon--danger">
                            <x-heroicon-o-x-circle class="size-4" />
                        </span>
                    </div>
                    <p class="physio-billing__stat-value">{{ number_format($this->billingStats['failed_count']) }}</p>
                    <p class="physio-billing__stat-caption">Unsuccessful attempts</p>
                </article>

                <article class="physio-billing__stat-card">
                    <div class="physio-billing__stat-head">
                        <p class="physio-billing__stat-label">Outstanding</p>
                        <span class="physio-billing__stat-icon physio-billing__stat-icon--warning">
                            <x-heroicon-o-clock class="size-4" />
                        </span>
                    </div>
                    <p class="physio-billing__stat-value">{{ number_format($this->billingStats['outstanding_count']) }}</p>
                    <p class="physio-billing__stat-caption">Pending or overdue</p>
                </article>
            </div>

            <div class="physio-billing__subsection">
                <div class="physio-billing__subsection-head">
                    <h3 class="physio-billing__subsection-title">Payment history</h3>
                    <p class="physio-billing__subsection-subtitle">All subscription charges for your account.</p>
                </div>

                @livewire(\App\Filament\Physio\Livewire\TherapistPaymentsTable::class)
            </div>
        </section>
    </div>

    @php
        $usageTrendPayload = [
            'patients' => $this->usageTrends['patients'],
            'storage' => $this->usageTrends['storage'],
        ];
    @endphp
    <script
        type="application/json"
        id="physio-usage-trends-payload"
        wire:ignore
        wire:key="physio-usage-trends-{{ md5(json_encode($usageTrendPayload)) }}"
    >
        @json($usageTrendPayload)
    </script>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
    @script
    <script>
        (function () {
            var chartInstances = {};

            function destroyCharts() {
                Object.keys(chartInstances).forEach(function (key) {
                    if (chartInstances[key]) {
                        chartInstances[key].destroy();
                    }
                });
                chartInstances = {};
            }

            function readPayload() {
                var element = document.getElementById('physio-usage-trends-payload');
                if (!element || !element.textContent) {
                    return null;
                }

                try {
                    return JSON.parse(element.textContent);
                } catch (error) {
                    return null;
                }
            }

            function toNumericSeries(values) {
                return (values || []).map(function (value) {
                    return Number(value) || 0;
                });
            }

            function buildLineChart(canvasId, labels, values, color, backgroundColor, ySuffix) {
                var canvas = document.getElementById(canvasId);
                if (!canvas || typeof Chart === 'undefined') {
                    return;
                }

                chartInstances[canvasId] = new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: toNumericSeries(values),
                            borderColor: color,
                            backgroundColor: backgroundColor,
                            fill: true,
                            tension: 0.35,
                            pointRadius: 0,
                            pointHoverRadius: 3,
                            borderWidth: 2,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function (context) {
                                        var value = context.parsed.y || 0;
                                        return ySuffix ? (value + ySuffix) : String(value);
                                    },
                                },
                            },
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: {
                                    maxTicksLimit: 6,
                                    color: '#94a3b8',
                                    font: { size: 10 },
                                },
                            },
                            y: {
                                beginAtZero: true,
                                border: { display: false },
                                grid: { color: 'rgba(148, 163, 184, 0.2)' },
                                ticks: {
                                    color: '#94a3b8',
                                    font: { size: 10 },
                                    callback: function (value) {
                                        return ySuffix ? (value + ySuffix) : value;
                                    },
                                },
                            },
                        },
                    },
                });
            }

            function hexToRgba(hex, alpha) {
                var normalized = hex.replace('#', '');
                var expanded = normalized.length === 3
                    ? normalized.split('').map(function (char) { return char + char; }).join('')
                    : normalized;
                var red = parseInt(expanded.substring(0, 2), 16);
                var green = parseInt(expanded.substring(2, 4), 16);
                var blue = parseInt(expanded.substring(4, 6), 16);

                return 'rgba(' + red + ', ' + green + ', ' + blue + ', ' + alpha + ')';
            }

            function buildCharts() {
                if (typeof Chart === 'undefined') {
                    return;
                }

                destroyCharts();

                var payload = readPayload();
                if (!payload) {
                    return;
                }

                var patients = payload.patients || {};
                var storage = payload.storage || {};

                if (patients.has_data) {
                    buildLineChart(
                        'physio-usage-patients-chart',
                        patients.labels || [],
                        patients.values || [],
                        '#207fbf',
                        hexToRgba('#207fbf', 0.08),
                        '',
                    );
                }

                if (storage.has_data) {
                    buildLineChart(
                        'physio-usage-storage-chart',
                        storage.labels || [],
                        storage.values || [],
                        '#4caf93',
                        hexToRgba('#4caf93', 0.08),
                        ' MB',
                    );
                }
            }

            buildCharts();
            document.addEventListener('livewire:navigated', buildCharts);
        })();
    </script>
    @endscript
</x-filament::page>
