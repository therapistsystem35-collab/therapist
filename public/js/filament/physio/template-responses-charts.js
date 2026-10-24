/**
 * Chart.js helpers for template Responses overview cards.
 */
(function () {
    'use strict';

    var PALETTE = [
        '#1A6B9E',
        '#3D8AB8',
        '#155A7F',
        '#5BA4E0',
        '#64748B',
        '#94A3B8',
        '#0F766E',
        '#639922',
    ];

    function colors(count) {
        var out = [];
        for (var i = 0; i < count; i += 1) {
            out.push(PALETTE[i % PALETTE.length]);
        }
        return out;
    }

    function soft(hex, alpha) {
        // Expect #RRGGBB
        var raw = String(hex || '').replace('#', '');
        if (raw.length !== 6) {
            return hex;
        }
        var r = parseInt(raw.slice(0, 2), 16);
        var g = parseInt(raw.slice(2, 4), 16);
        var b = parseInt(raw.slice(4, 6), 16);
        return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
    }

    function whenChartReady(done) {
        if (typeof window.Chart === 'function') {
            done();
            return;
        }
        var tries = 0;
        var timer = window.setInterval(function () {
            tries += 1;
            if (typeof window.Chart === 'function' || tries > 40) {
                window.clearInterval(timer);
                if (typeof window.Chart === 'function') {
                    done();
                }
            }
        }, 50);
    }

    function createFactory(payload) {
        return {
            payload: payload || { type: 'bar', labels: [], counts: [], percents: [] },
            chart: null,

            init() {
                var self = this;
                whenChartReady(function () {
                    self.mount();
                });
            },

            destroy() {
                if (this.chart) {
                    this.chart.destroy();
                    this.chart = null;
                }
            },

            mount() {
                var canvas = this.$el.querySelector('canvas');
                if (!canvas || typeof window.Chart !== 'function') {
                    return;
                }

                if (typeof window.Chart.getChart === 'function') {
                    var existing = window.Chart.getChart(canvas);
                    if (existing) {
                        existing.destroy();
                    }
                }

                this.destroy();

                var type = this.payload.type || 'bar';
                var labels = Array.isArray(this.payload.labels) ? this.payload.labels : [];
                var counts = Array.isArray(this.payload.counts) ? this.payload.counts : [];
                var percents = Array.isArray(this.payload.percents) ? this.payload.percents : [];
                var fills = colors(Math.max(labels.length, 1));
                var accent = fills[0] || '#1A6B9E';
                var isDoughnut = type === 'doughnut';
                var isLine = type === 'line';

                this.chart = new window.Chart(canvas, {
                    type: isDoughnut ? 'doughnut' : isLine ? 'line' : 'bar',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                data: counts,
                                backgroundColor: isDoughnut
                                    ? fills
                                    : isLine
                                      ? soft(accent, 0.18)
                                      : soft(accent, 0.7),
                                borderColor: isDoughnut ? '#ffffff' : accent,
                                borderWidth: isDoughnut ? 2 : isLine ? 2 : 0,
                                borderRadius: isDoughnut || isLine ? 0 : 6,
                                fill: isLine,
                                tension: isLine ? 0.35 : 0,
                                pointRadius: isLine ? 3 : 0,
                                pointHoverRadius: isLine ? 5 : 0,
                                pointBackgroundColor: accent,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: isDoughnut ? '62%' : undefined,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        var value =
                                            typeof ctx.parsed === 'object' && ctx.parsed !== null
                                                ? ctx.parsed.y
                                                : ctx.parsed;
                                        var percent =
                                            percents[ctx.dataIndex] !== undefined
                                                ? percents[ctx.dataIndex]
                                                : null;
                                        var suffix = percent !== null ? ' · ' + percent + '%' : '';
                                        return ' ' + (ctx.label || '') + ': ' + value + suffix;
                                    },
                                },
                            },
                        },
                        scales: isDoughnut
                            ? {}
                            : {
                                  x: {
                                      grid: { display: false },
                                      ticks: {
                                          color: '#64748b',
                                          maxRotation: 0,
                                          autoSkip: true,
                                          maxTicksLimit: 8,
                                      },
                                  },
                                  y: {
                                      beginAtZero: true,
                                      ticks: {
                                          precision: 0,
                                          color: '#64748b',
                                      },
                                      grid: { color: 'rgba(15, 23, 42, 0.06)' },
                                  },
                              },
                    },
                });

                var swatches = this.$el.querySelectorAll('[data-swatch-index]');
                swatches.forEach(function (node) {
                    var index = Number(node.getAttribute('data-swatch-index') || 0);
                    node.style.backgroundColor = fills[index % fills.length];
                });
            },
        };
    }

    function register() {
        window.tplResponseChart = createFactory;

        if (window.Alpine && typeof window.Alpine.data === 'function') {
            window.Alpine.data('tplResponseChart', createFactory);
        }
    }

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', register);
    }

    document.addEventListener('livewire:navigated', register);
})();
