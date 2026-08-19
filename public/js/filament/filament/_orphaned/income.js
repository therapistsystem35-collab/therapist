(function () {
    function initIncomePage() {
        if (typeof Chart === 'undefined') {
            return;
        }

        var ctxIncome = document.getElementById('incomeChart');
        var ctxExpense = document.getElementById('expenseChart');

        if (!ctxIncome && !ctxExpense) {
            return;
        }

        var currencyFormatter = new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD',
            maximumFractionDigits: 0,
        });

        var chartPalette = {
            revenue: '#0f9f6e',
            expense: '#e05a47',
            primary: '#207FBF',
            text: '#0f172a',
            muted: '#64748b',
            grid: 'rgba(148, 163, 184, 0.16)',
            surface: '#ffffff',
        };

        var centerTextPlugin = {
            id: 'centerTextPlugin',
            afterDatasetsDraw: function (chart) {
                if (chart.config.type !== 'doughnut') {
                    return;
                }

                var dataset = chart.data.datasets[0];
                var total = dataset.data.reduce(function (sum, value) {
                    return sum + value;
                }, 0);
                var meta = chart.getDatasetMeta(0);

                if (!meta.data.length) {
                    return;
                }

                var ctx = chart.ctx;
                var x = meta.data[0].x;
                var y = meta.data[0].y;

                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = chartPalette.muted;
                ctx.font = '500 12px Inter, ui-sans-serif, system-ui, sans-serif';
                ctx.fillText('Total Expenses', x, y - 10);
                ctx.fillStyle = chartPalette.text;
                ctx.font = '700 22px Inter, ui-sans-serif, system-ui, sans-serif';
                ctx.fillText(currencyFormatter.format(total), x, y + 12);
                ctx.restore();
            },
        };

        Chart.register(centerTextPlugin);

        if (ctxIncome) {
            new Chart(ctxIncome, {
                type: 'line',
                data: {
                    labels: ['Week 1', 'Week 2', 'Week 3', 'Week 4'],
                    datasets: [
                        {
                            label: 'Revenue',
                            data: [2200, 2500, 2100, 1650],
                            borderColor: chartPalette.revenue,
                            backgroundColor: 'rgba(15, 159, 110, 0.12)',
                            pointBackgroundColor: chartPalette.surface,
                            pointBorderColor: chartPalette.revenue,
                            pointBorderWidth: 2,
                            pointRadius: 0,
                            pointHoverRadius: 6,
                            pointHoverBorderWidth: 3,
                            fill: true,
                            tension: 0.42,
                            cubicInterpolationMode: 'monotone',
                            borderWidth: 3,
                        },
                        {
                            label: 'Expenses',
                            data: [700, 800, 900, 800],
                            borderColor: chartPalette.expense,
                            backgroundColor: 'rgba(224, 90, 71, 0.12)',
                            pointBackgroundColor: chartPalette.surface,
                            pointBorderColor: chartPalette.expense,
                            pointBorderWidth: 2,
                            pointRadius: 0,
                            pointHoverRadius: 6,
                            pointHoverBorderWidth: 3,
                            fill: true,
                            tension: 0.42,
                            cubicInterpolationMode: 'monotone',
                            borderWidth: 3,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: {
                        duration: 500,
                    },
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    onHover: function (event, activeElements) {
                        event.native.target.style.cursor = activeElements.length ? 'pointer' : 'default';
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'start',
                            labels: {
                                usePointStyle: true,
                                pointStyle: 'circle',
                                boxWidth: 8,
                                boxHeight: 8,
                                padding: 18,
                                color: chartPalette.muted,
                                font: {
                                    size: 12,
                                    weight: '500',
                                },
                            },
                        },
                        tooltip: {
                            backgroundColor: 'rgba(15, 23, 42, 0.94)',
                            titleColor: '#f8fafc',
                            bodyColor: '#e2e8f0',
                            padding: 12,
                            cornerRadius: 12,
                            displayColors: true,
                            caretPadding: 10,
                            boxPadding: 4,
                            callbacks: {
                                label: function (context) {
                                    return context.dataset.label + ': ' + currencyFormatter.format(context.raw);
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false,
                            },
                            ticks: {
                                color: chartPalette.muted,
                            },
                        },
                        y: {
                            beginAtZero: true,
                            border: {
                                display: false,
                            },
                            grid: {
                                color: chartPalette.grid,
                                drawTicks: false,
                            },
                            ticks: {
                                color: chartPalette.muted,
                                padding: 10,
                                callback: function (value) {
                                    return currencyFormatter.format(value);
                                },
                            },
                        },
                    },
                },
            });
        }

        if (ctxExpense) {
            new Chart(ctxExpense, {
                type: 'doughnut',
                data: {
                    labels: ['Rent', 'Electricity', 'Equipment', 'Supplies'],
                    datasets: [{
                        data: [1200, 320, 900, 780],
                        backgroundColor: ['#207FBF', '#1A6B9E', '#F39C12', '#E74C3C'],
                        borderColor: chartPalette.surface,
                        borderWidth: 6,
                        borderRadius: 8,
                        hoverOffset: 10,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    onHover: function (event, activeElements) {
                        event.native.target.style.cursor = activeElements.length ? 'pointer' : 'default';
                    },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            align: 'center',
                            labels: {
                                usePointStyle: true,
                                pointStyle: 'circle',
                                boxWidth: 10,
                                boxHeight: 10,
                                padding: 16,
                                color: chartPalette.muted,
                                font: {
                                    size: 12,
                                    weight: '500',
                                },
                            },
                        },
                        tooltip: {
                            backgroundColor: 'rgba(15, 23, 42, 0.94)',
                            titleColor: '#f8fafc',
                            bodyColor: '#e2e8f0',
                            padding: 12,
                            cornerRadius: 12,
                            displayColors: true,
                            callbacks: {
                                label: function (context) {
                                    return context.label + ': ' + currencyFormatter.format(context.raw);
                                },
                            },
                        },
                    },
                },
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initIncomePage);
    } else {
        initIncomePage();
    }
})();
