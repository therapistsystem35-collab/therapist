{{--
  Top overview row: current plan (with storage progress) + patients trend.
  Expected: $accountContext from the Subscription page.
--}}
@php
    $patients = $this->usageStats['patients'];
    $patientTrend = $this->usageTrends['patients'];
    $usageTrendPayload = [
        'patients' => $patientTrend,
    ];
@endphp

<div class="physio-subscription-overview" aria-label="Subscription overview">
    @include('filament.physio.pages.partials.current-subscription-banner', [
        'accountContext' => $accountContext,
        'plansPurchaseEnabled' => $plansPurchaseEnabled ?? true,
    ])

    <article class="physio-subscription-usage__card physio-subscription-usage__card--patients">
        <div class="physio-subscription-usage__card-head">
            <div>
                <p class="physio-subscription-usage__label">Patients</p>
                <p class="physio-subscription-usage__value">{{ $patients['summary_label'] }}</p>
            </div>
            <span class="physio-subscription-usage__icon">
                <x-heroicon-o-users class="size-4" />
            </span>
        </div>

        @if ($patients['is_unlimited'])
            <p class="physio-subscription-usage__caption">No patient limit on your account.</p>
        @elseif ($patients['percent'] !== null)
            <p class="physio-subscription-usage__caption">{{ $patients['percent'] }}% of your patient limit</p>
        @else
            <p class="physio-subscription-usage__caption">{{ $patients['used_label'] }} patients on your account</p>
        @endif

        <div class="physio-subscription-usage__chart-wrap">
            <p class="physio-subscription-usage__chart-label">New patients · last 30 days</p>
            @if ($patientTrend['has_data'])
                <div
                    class="physio-subscription-usage__chart"
                    wire:ignore
                    wire:key="physio-usage-patients-{{ md5(json_encode($patientTrend)) }}"
                >
                    <canvas id="physio-usage-patients-chart"></canvas>
                </div>
            @else
                <div class="physio-subscription-usage__chart-empty">
                    <x-heroicon-o-chart-bar class="physio-subscription-usage__chart-empty-icon" />
                    <p>No new patients in the last 30 days.</p>
                </div>
            @endif
        </div>
    </article>
</div>

<script
    type="application/json"
    id="physio-usage-trends-payload"
    wire:ignore
    wire:key="physio-usage-trends-{{ md5(json_encode($usageTrendPayload)) }}"
>
    @json($usageTrendPayload)
</script>

<x-chart-js-script />
@script
<script nonce="{{ $cspNonce }}">
    (function () {
        var chartInstance = null;

        function destroyChart() {
            if (chartInstance) {
                chartInstance.destroy();
                chartInstance = null;
            }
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

        function buildChart() {
            if (typeof Chart === 'undefined') {
                return;
            }

            destroyChart();

            var payload = readPayload();
            var patients = payload && payload.patients ? payload.patients : null;
            if (!patients || !patients.has_data) {
                return;
            }

            var canvas = document.getElementById('physio-usage-patients-chart');
            if (!canvas) {
                return;
            }

            chartInstance = new Chart(canvas, {
                type: 'line',
                data: {
                    labels: patients.labels || [],
                    datasets: [{
                        data: toNumericSeries(patients.values),
                        borderColor: '#4caf93',
                        backgroundColor: hexToRgba('#4caf93', 0.08),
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
                                    return String(context.parsed.y || 0);
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                maxTicksLimit: 5,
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
                                precision: 0,
                            },
                        },
                    },
                },
            });
        }

        buildChart();
    })();
</script>
@endscript
