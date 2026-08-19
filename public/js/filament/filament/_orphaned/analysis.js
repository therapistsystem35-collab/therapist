(function () {
    function initAnalysisPage() {
        if (typeof Chart === 'undefined') {
            return;
        }

        function setAnalysisLoading(loading) {
            window.dispatchEvent(new CustomEvent('analysis-loading', {
                detail: { loading: !!loading },
            }));
        }

        if (!document.querySelector('.analytics-page')) {
            return;
        }

        setAnalysisLoading(true);

        var filterButtons = document.querySelectorAll('.filter-btn');
        var exportButtons = document.querySelectorAll('.export-btn');
        var applyButton = document.querySelector('.apply-btn');

        filterButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                filterButtons.forEach(function (button) {
                    button.classList.remove('active');
                });

                btn.classList.add('active');
            });
        });

        exportButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                window.alert('Export feature coming soon.');
            });
        });

        if (applyButton) {
            applyButton.addEventListener('click', function () {
                var from = document.getElementById('dateFrom').value;
                var to = document.getElementById('dateTo').value;

                if (from && to) {
                    setAnalysisLoading(true);

                    setTimeout(function () {
                        setAnalysisLoading(false);
                    }, 800);
                }
            });
        }

        var chartPalette = {
            primary: '#207FBF',
            success: '#0f9f6e',
            warning: '#f59e0b',
            danger: '#e05a47',
            accent: '#8b5cf6',
            text: '#0f172a',
            muted: '#64748b',
            grid: 'rgba(148, 163, 184, 0.12)',
            surface: '#ffffff',
        };

        var doughnutCenterTextPlugin = {
            id: 'analyticsCenterText',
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
                var center = meta.data[0];

                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = chartPalette.muted;
                ctx.font = '600 12px Inter, ui-sans-serif, system-ui, sans-serif';
                ctx.fillText('Total Sessions', center.x, center.y - 10);
                ctx.fillStyle = chartPalette.text;
                ctx.font = '800 24px Inter, ui-sans-serif, system-ui, sans-serif';
                ctx.fillText(total, center.x, center.y + 14);
                ctx.restore();
            },
        };

        var peakHoursLabelPlugin = {
            id: 'peakHoursLabel',
            afterDatasetsDraw: function (chart) {
                if (chart.canvas.id !== 'hoursChart') {
                    return;
                }

                var dataset = chart.data.datasets[0];
                var values = dataset.data;
                var peakValue = Math.max.apply(null, values);
                var peakIndex = values.indexOf(peakValue);
                var bar = chart.getDatasetMeta(0).data[peakIndex];

                if (!bar) {
                    return;
                }

                var ctx = chart.ctx;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.fillStyle = chartPalette.warning;
                ctx.font = '700 11px Inter, ui-sans-serif, system-ui, sans-serif';
                ctx.fillText('Peak', bar.x, bar.y - 10);
                ctx.restore();
            },
        };

        Chart.register(doughnutCenterTextPlugin, peakHoursLabelPlugin);

        var baseOptions = {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            animation: {
                duration: 700,
                easing: 'easeOutQuart',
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
                    backgroundColor: 'rgba(15, 23, 42, 0.95)',
                    titleColor: '#f8fafc',
                    bodyColor: '#e2e8f0',
                    padding: 12,
                    cornerRadius: 12,
                    displayColors: true,
                    boxPadding: 4,
                    caretPadding: 10,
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
                    },
                },
            },
        };

        new Chart(document.getElementById('sessionsChart'), {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Sessions',
                    data: [18, 22, 20, 24, 19, 12, 9],
                    borderColor: chartPalette.primary,
                    backgroundColor: 'rgba(32, 127, 191, 0.12)',
                    pointBackgroundColor: chartPalette.surface,
                    pointBorderColor: chartPalette.primary,
                    pointBorderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 6,
                    pointHoverBorderWidth: 3,
                    fill: true,
                    tension: 0.42,
                    cubicInterpolationMode: 'monotone',
                    borderWidth: 3,
                }],
            },
            options: {
                ...baseOptions,
                plugins: {
                    ...baseOptions.plugins,
                    tooltip: {
                        ...baseOptions.plugins.tooltip,
                        callbacks: {
                            label: function (context) {
                                return 'Sessions: ' + context.raw;
                            },
                        },
                    },
                },
            },
        });

        new Chart(document.getElementById('patientChart'), {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'New Patients',
                    data: [8, 10, 12, 9, 14, 12],
                    borderColor: chartPalette.success,
                    backgroundColor: 'rgba(15, 159, 110, 0.10)',
                    pointBackgroundColor: chartPalette.surface,
                    pointBorderColor: chartPalette.success,
                    pointBorderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 6,
                    pointHoverBorderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    cubicInterpolationMode: 'monotone',
                    borderWidth: 3,
                }],
            },
            options: {
                ...baseOptions,
                plugins: {
                    ...baseOptions.plugins,
                    tooltip: {
                        ...baseOptions.plugins.tooltip,
                        callbacks: {
                            label: function (context) {
                                return 'New Patients: ' + context.raw;
                            },
                        },
                    },
                },
            },
        });

        new Chart(document.getElementById('statusChart'), {
            type: 'doughnut',
            data: {
                labels: ['Completed', 'Cancelled', 'No-show', 'Rescheduled'],
                datasets: [{
                    data: [124, 6, 4, 8],
                    backgroundColor: ['#0f9f6e', '#e05a47', '#f59e0b', '#207FBF'],
                    borderColor: chartPalette.surface,
                    borderWidth: 6,
                    borderRadius: 8,
                    hoverOffset: 10,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        align: 'center',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 10,
                            boxHeight: 10,
                            padding: 18,
                            color: chartPalette.muted,
                            font: {
                                size: 12,
                                weight: '500',
                            },
                        },
                    },
                    tooltip: {
                        ...baseOptions.plugins.tooltip,
                        callbacks: {
                            label: function (context) {
                                var total = context.dataset.data.reduce(function (a, b) {
                                    return a + b;
                                }, 0);
                                var pct = ((context.raw / total) * 100).toFixed(1);
                                return context.label + ': ' + context.raw + ' (' + pct + '%)';
                            },
                        },
                    },
                },
            },
        });

        (function () {
            var hoursData = [4, 8, 12, 10, 6, 8, 14, 11, 7, 4];
            var peakValue = Math.max.apply(null, hoursData);

            new Chart(document.getElementById('hoursChart'), {
                type: 'bar',
                data: {
                    labels: ['8am', '9am', '10am', '11am', '12pm', '1pm', '2pm', '3pm', '4pm', '5pm'],
                    datasets: [{
                        label: 'Appointments',
                        data: hoursData,
                        backgroundColor: hoursData.map(function (value) {
                            return value === peakValue ? 'rgba(245, 158, 11, 0.9)' : 'rgba(26, 107, 158, 0.72)';
                        }),
                        borderColor: hoursData.map(function (value) {
                            return value === peakValue ? '#f59e0b' : '#1A6B9E';
                        }),
                        borderWidth: 1,
                        borderRadius: 10,
                        maxBarThickness: 34,
                    }],
                },
                options: {
                    ...baseOptions,
                    plugins: {
                        ...baseOptions.plugins,
                        tooltip: {
                            ...baseOptions.plugins.tooltip,
                            callbacks: {
                                label: function (context) {
                                    return 'Appointments: ' + context.raw;
                                },
                            },
                        },
                    },
                },
            });
        })();

        setAnalysisLoading(false);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAnalysisPage);
    } else {
        initAnalysisPage();
    }
})();
