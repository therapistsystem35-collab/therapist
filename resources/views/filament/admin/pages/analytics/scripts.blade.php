(function () {
    var A = window.__adminAnalytics = window.__adminAnalytics || { charts: {}, switches: { whatsapp: 'all', top: 'sessions' }, filter: null, expanded: false, bound: false };
    var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function root() { return document.querySelector('.admin-analytics'); }

    function token(name) {
        var el = root();
        return el ? getComputedStyle(el).getPropertyValue('--aa-' + name).trim() : '';
    }

    function theme() {
        var names = ['teal', 'teal-soft', 'teal-deep', 'slate', 'slate-soft', 'amber', 'amber-soft', 'red', 'muted', 'grid', 'text', 'bg'];
        var out = {};
        names.forEach(function (n) { out[n] = token(n) || '#888888'; });
        return out;
    }

    function alpha(color, a) {
        var m = /^#([0-9a-f]{6})$/i.exec(color);
        if (!m) { return color; }
        var v = parseInt(m[1], 16);
        return 'rgba(' + ((v >> 16) & 255) + ',' + ((v >> 8) & 255) + ',' + (v & 255) + ',' + a + ')';
    }

    function num(v) { return Number(v).toLocaleString(); }

    function data(section) {
        var node = document.getElementById('admin-analytics-data-' + section);
        if (!node || !node.textContent) { return null; }
        try { return JSON.parse(node.textContent); } catch (e) { return null; }
    }

    function urls() {
        var node = document.getElementById('admin-analytics-urls');
        try { return node ? JSON.parse(node.textContent) : {}; } catch (e) { return {}; }
    }

    function destroyAll() {
        Object.keys(A.charts).forEach(function (k) { if (A.charts[k]) { A.charts[k].destroy(); } });
        A.charts = {};
        // Charts whose canvas Livewire already replaced are not in A.charts any more; sweep the registry too.
        if (typeof Chart !== 'undefined' && Chart.instances) {
            Object.keys(Chart.instances).forEach(function (id) {
                var chart = Chart.instances[id];
                if (chart && chart.canvas && chart.canvas.closest && (chart.canvas.dataset.aaChart || chart.canvas.dataset.aaSpark !== undefined || !chart.canvas.isConnected)) { chart.destroy(); }
            });
        }
    }

    function maxOf() {
        var m = 0;
        Array.prototype.slice.call(arguments).forEach(function (list) { (list || []).forEach(function (v) { if (v !== null && Number(v) > m) { m = Number(v); } }); });
        return m;
    }

    /** Integer ticks for count axes; step 1 while the largest value is under 10. */
    function countTicks(t, max) {
        var ticks = { precision: 0, color: t.muted };
        if (max < 10) { ticks.stepSize = 1; }
        return ticks;
    }

    var legend = { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 }, usePointStyle: false } };

    function baseScales(t, extra) {
        var scales = {
            x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, color: t.muted } },
            y: { beginAtZero: true, ticks: countTicks(t, extra && extra.__max !== undefined ? extra.__max : 0), grid: { color: t.grid } }
        };
        // A single event should not fill the whole chart height.
        if (extra && extra.__max !== undefined && extra.__max < 4) { scales.y.suggestedMax = 4; }
        if (extra) { extra = Object.assign({}, extra); delete extra.__max; }
        Object.keys(extra || {}).forEach(function (k) { scales[k] = Object.assign({}, scales[k] || {}, extra[k]); });
        return scales;
    }

    function make(canvas, key, config) {
        // One chart (and so one tooltip) per canvas: destroy whatever is still attached.
        if (typeof Chart.getChart === 'function') { var previous = Chart.getChart(canvas); if (previous) { previous.destroy(); } }
        if (A.charts[key]) { A.charts[key].destroy(); delete A.charts[key]; }
        config.options = config.options || {};
        config.options.responsive = true;
        config.options.maintainAspectRatio = false;
        config.options.animation = reducedMotion ? false : undefined;
        A.charts[key] = new Chart(canvas, config);
        return A.charts[key];
    }

    function centerText(total, caption, t) {
        return {
            id: 'aaCenter',
            afterDraw: function (chart) {
                var arc = chart.getDatasetMeta(0).data[0];
                if (!arc) { return; }
                var ctx = chart.ctx;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = t.text;
                ctx.font = '700 22px Manrope, system-ui, sans-serif';
                ctx.fillText(num(total), arc.x, arc.y - 6);
                ctx.fillStyle = t.muted;
                ctx.font = '500 11px Manrope, system-ui, sans-serif';
                ctx.fillText(caption, arc.x, arc.y + 14);
                ctx.restore();
            }
        };
    }

    function endLabels(texts, t) {
        return {
            id: 'aaEndLabels',
            afterDatasetsDraw: function (chart) {
                var meta = chart.getDatasetMeta(0);
                var ctx = chart.ctx;
                ctx.save();
                ctx.fillStyle = t.text;
                ctx.font = '600 11px Manrope, system-ui, sans-serif';
                ctx.textBaseline = 'middle';
                meta.data.forEach(function (bar, i) {
                    if (texts[i] !== undefined && texts[i] !== '') { ctx.fillText(texts[i], bar.x + 8, bar.y); }
                });
                ctx.restore();
            }
        };
    }

    function donut(canvas, key, slices, total, caption, t, onClick) {
        return make(canvas, key, {
            type: 'doughnut',
            data: {
                labels: slices.map(function (s) { return s.label; }),
                datasets: [{ data: slices.map(function (s) { return s.value; }), backgroundColor: slices.map(function (s) { return t[s.color] || t.slate; }), borderWidth: 0 }]
            },
            options: {
                cutout: '65%',
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: function (c) { var s = slices[c.dataIndex]; return s.label + ': ' + num(s.value) + ' (' + s.percent.toFixed(1) + '%)'; } } }
                },
                onClick: function (evt, els) { if (onClick && els.length) { onClick(slices[els[0].index]); } }
            },
            plugins: [centerText(total, caption, t)]
        });
    }

    /** Rounds up to 1, 2, 2.5 or 5 times a power of ten, so axis ticks land on round amounts. */
    function niceCeil(v) {
        var power = Math.pow(10, Math.floor(Math.log10(v)));
        var steps = [1, 2, 2.5, 5, 10];
        for (var i = 0; i < steps.length; i++) { if (steps[i] * power >= v) { return steps[i] * power; } }
        return 10 * power;
    }

    function money(currency, v, signed) {
        var symbols = { USD: '$', EUR: '€', GBP: '£' };
        var abs = Math.abs(Number(v));
        var text = abs.toLocaleString(undefined, { maximumFractionDigits: abs >= 1000 || abs % 1 === 0 ? 0 : 2, minimumFractionDigits: abs >= 1000 || abs % 1 === 0 ? 0 : 2 });
        text = symbols[currency] ? symbols[currency] + text : text + ' ' + currency;
        return (Number(v) < 0 ? '−' : (signed && Number(v) > 0 ? '+' : '')) + text;
    }

    var builders = {
        mrr: function (canvas, t) {
            var d = data('revenue'); if (!d || d.empty || d.movements.empty) { return; }
            var cur = d.currency; var m = d.movements;
            var bar = function (label, values, color) { return { type: 'bar', label: label, data: values, backgroundColor: color, stack: 'moves', yAxisID: 'y', borderRadius: 3, maxBarThickness: 28, order: 2 }; };
            var gains = [].concat(m['new'], m.expansion, m.reactivation);
            var losses = [].concat(m.contraction, m.churn);
            var wide = canvas.clientWidth >= 480;
            var span = niceCeil(Math.max(1, maxOf(gains), Math.abs(Math.min.apply(null, losses.concat([0])))) * 1.1);
            make(canvas, 'mrr', {
                data: {
                    labels: m.labels,
                    datasets: [
                        { type: 'line', label: 'MRR', data: m.mrr, yAxisID: 'y1', borderColor: t.text, backgroundColor: t.text, borderWidth: 2, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 1 },
                        bar('New', m['new'], t.teal),
                        bar('Expansion', m.expansion, t['teal-soft']),
                        bar('Reactivation', m.reactivation, t['slate-soft']),
                        bar('Contraction', m.contraction, t.amber),
                        bar('Churn', m.churn, alpha(t.red, 0.85))
                    ]
                },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: legend,
                        tooltip: {
                            filter: function (item) { return item.dataset.label === 'MRR' || Number(item.parsed.y) !== 0; },
                            callbacks: {
                                label: function (c) { return c.dataset.label + ': ' + money(cur, c.parsed.y, c.dataset.label !== 'MRR'); },
                                footer: function (items) {
                                    var net = 0;
                                    items.forEach(function (i) { if (i.dataset.label !== 'MRR') { net += Number(i.parsed.y); } });
                                    return 'Net change: ' + money(cur, net, true);
                                }
                            }
                        }
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, color: t.muted } },
                        y: { stacked: true, min: -span, max: span, grid: { color: function (ctx) { return ctx.tick && ctx.tick.value === 0 ? t.muted : t.grid; } }, ticks: { color: t.muted, stepSize: span / 2, callback: function (v) { return money(cur, v, false); } }, title: { display: wide, text: 'Movement', color: t.muted } },
                        y1: { position: 'right', beginAtZero: true, suggestedMax: Math.max(1, maxOf(m.mrr)) * 1.2, grid: { drawOnChartArea: false }, ticks: { color: t.muted, maxTicksLimit: 6, callback: function (v) { return money(cur, v, false); } }, title: { display: wide, text: 'MRR', color: t.muted } }
                    }
                }
            });
        },

        spark: function (canvas, t) {
            var payload = data(canvas.dataset.section);
            if (!payload) { return; }
            var card = (payload.cards || []).filter(function (c) { return c.key === canvas.dataset.card; })[0];
            if (!card || !card.spark) { return; }
            // Event metrics draw their running total over the period: a few isolated events read as
            // steps rather than as stray bars. State metrics draw their level.
            var values = card.spark.values;
            if (card.kind !== 'state') {
                var running = 0;
                values = values.map(function (v) { running += Number(v || 0); return running; });
            }
            var dataset = { data: values, borderColor: t.teal, backgroundColor: alpha(t.teal, 0.12), fill: true, stepped: card.kind !== 'state', tension: 0, pointRadius: 0, borderWidth: 1.5, spanGaps: true };
            make(canvas, 'spark-' + canvas.dataset.section + '-' + card.key, {
                type: 'line',
                data: { labels: card.spark.labels, datasets: [dataset] },
                options: { events: [], scales: { x: { display: false }, y: { display: false, beginAtZero: true } }, plugins: { legend: { display: false }, tooltip: { enabled: false } } }
            });
        },

        growth: function (canvas, t) {
            var d = data('growth'); if (!d || d.growth.empty) { return; } d = d.growth;
            make(canvas, 'growth', {
                data: {
                    labels: d.labels,
                    datasets: [
                        { type: 'bar', label: 'New patients', data: d.new_patients, yAxisID: 'y1', backgroundColor: alpha(t.teal, 0.3), borderRadius: 4, maxBarThickness: 26, order: 3 },
                        { type: 'line', label: 'Cumulative therapists', data: d.cumulative_therapists, yAxisID: 'y', borderColor: t.teal, backgroundColor: t.teal, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 1 },
                        { type: 'line', label: 'Cumulative patients', data: d.cumulative_patients, yAxisID: 'y', borderColor: t.slate, backgroundColor: t.slate, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 2 }
                    ]
                },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: legend, tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + num(c.parsed.y); } } } },
                    scales: baseScales(t, { __max: maxOf(d.cumulative_therapists, d.cumulative_patients), y: { position: 'left', title: { display: true, text: 'Cumulative', color: t.muted } }, y1: { position: 'right', beginAtZero: true, suggestedMax: Math.max(1, maxOf(d.new_patients)) * 2.5, grid: { drawOnChartArea: false }, ticks: countTicks(t, maxOf(d.new_patients) * 2.5), title: { display: true, text: 'New patients per bucket', color: t.muted } } })
                }
            });
        },

        status: function (canvas, t) {
            var d = data('growth'); if (!d || d.status.empty) { return; } d = d.status;
            donut(canvas, 'status', d.slices, d.total, 'subscribed', t, function (slice) { setFilter(slice.key); });
        },

        funnel: function (canvas, t) {
            var d = data('engagement'); if (!d || d.funnel.empty) { return; } d = d.funnel;
            var values = d.steps.map(function (s) { return s.value; });
            var max = Math.max.apply(null, values.concat([1]));
            var narrow = canvas.clientWidth < 480;
            var texts = d.steps.map(function (s, i) {
                var out = num(s.value);
                if (s.conversion !== null) { out += narrow ? '  ·  ' + s.conversion.toFixed(0) + '%' : '  ·  ' + s.conversion.toFixed(1) + '% of previous'; }
                if (!narrow && s.of_first !== null && i > 1) { out += '  ·  ' + s.of_first.toFixed(1) + '% of ' + d.steps[0].label.toLowerCase(); }
                return out;
            });
            make(canvas, 'funnel', {
                type: 'bar',
                data: { labels: d.steps.map(function (s) { return s.label; }), datasets: [{ label: 'Therapists', data: values, backgroundColor: [alpha(t.teal, 1), alpha(t.teal, 0.78), alpha(t.teal, 0.58), alpha(t.teal, 0.4)].slice(0, d.steps.length), borderRadius: 6, barPercentage: 0.82 }] },
                options: {
                    indexAxis: 'y',
                    layout: { padding: { right: 12 } },
                    plugins: { legend: legend, tooltip: { callbacks: { label: function (c) { return texts[c.dataIndex]; } } } },
                    scales: { x: { display: false, beginAtZero: true, max: max * 2.2 }, y: { grid: { display: false }, ticks: { color: t.text } } }
                },
                plugins: [endLabels(texts, t)]
            });
        },

        segments: function (canvas, t) {
            var d = data('engagement'); if (!d || d.segments.empty) { return; } d = d.segments;
            donut(canvas, 'segments', d.slices, d.total, 'subscribed', t, null);
        },

        weekly: function (canvas, t) {
            var d = data('engagement'); if (!d || d.weekly.empty) { return; } d = d.weekly;
            make(canvas, 'weekly', {
                type: 'line',
                data: { labels: d.labels, datasets: [{ label: 'Active therapists per week', data: d.values, borderColor: t.teal, backgroundColor: alpha(t.teal, 0.15), fill: 'origin', cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4 }] },
                options: { interaction: { mode: 'index', intersect: false }, plugins: { legend: legend, tooltip: { callbacks: { title: function (items) { return 'Week of ' + items[0].label; }, label: function (c) { return num(c.parsed.y) + ' active therapists'; } } } }, scales: baseScales(t, { __max: maxOf(d.values) }) }
            });
        },

        sessions: function (canvas, t) {
            var d = data('sessions'); if (!d || d.series.empty) { return; } d = d.series;
            var marker = d.marker ? {
                id: 'aaMarker',
                afterDatasetsDraw: function (chart) {
                    var x = chart.scales.x.getPixelForValue(d.marker.index);
                    var area = chart.chartArea; var ctx = chart.ctx;
                    ctx.save();
                    ctx.setLineDash([5, 4]); ctx.strokeStyle = t.muted; ctx.lineWidth = 1;
                    ctx.beginPath(); ctx.moveTo(x, area.top); ctx.lineTo(x, area.bottom); ctx.stroke();
                    ctx.setLineDash([]); ctx.fillStyle = t.muted; ctx.font = '600 10px Manrope, system-ui, sans-serif';
                    ctx.textAlign = x > area.right - 110 ? 'right' : 'left';
                    ctx.fillText(d.marker.label, x + (ctx.textAlign === 'right' ? -4 : 4), area.top + 10);
                    ctx.restore();
                }
            } : { id: 'aaNoMarker' };
            make(canvas, 'sessions', {
                type: 'bar',
                data: {
                    labels: d.labels,
                    datasets: [
                        { label: 'Therapist-confirmed', data: d.confirmed, backgroundColor: t.teal, maxBarThickness: 28 },
                        { label: 'Auto-completed', data: d.auto, backgroundColor: t['teal-soft'], maxBarThickness: 28 },
                        { label: 'Missed', data: d.missed, backgroundColor: t.amber, maxBarThickness: 28 },
                        { label: 'Cancelled', data: d.cancelled, backgroundColor: alpha(t.red, 0.7), maxBarThickness: 28 }
                    ]
                },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: legend,
                        tooltip: { callbacks: { footer: function (items) { var s = 0; items.forEach(function (i) { s += i.parsed.y; }); return 'Total: ' + num(s); } } }
                    },
                    scales: baseScales(t, { __max: maxOf(d.confirmed, d.auto, d.missed, d.cancelled) * 2, x: { stacked: true }, y: { stacked: true } })
                },
                plugins: [marker]
            });
        },

        histogram: function (canvas, key, section, field, t) {
            var d = data(section); if (!d) { return; } d = d[field];
            if (!d || d.total === 0) { return; }
            make(canvas, key, {
                type: 'bar',
                data: { labels: d.labels, datasets: [{ label: 'Therapists', data: d.values, backgroundColor: alpha(t.teal, 0.78), hoverBackgroundColor: t.teal, categoryPercentage: 1.0, barPercentage: 0.95, borderRadius: 3 }] },
                options: {
                    layout: { padding: { bottom: 14 } },
                    plugins: {
                        legend: legend,
                        tooltip: { callbacks: { title: function () { return ''; }, label: function (c) { var v = c.parsed.y; return num(v) + (v === 1 ? ' therapist has ' : ' therapists have ') + d.labels[c.dataIndex] + ' ' + d.unit; } } }
                    },
                    scales: baseScales(t, { __max: maxOf(d.values), x: { ticks: { maxRotation: 0, minRotation: 0, autoSkip: false, color: t.muted, padding: 6 }, title: { display: true, text: d.unit === 'patients' ? 'Patients' : 'Sessions in period', color: t.muted, padding: { top: 4 } } } })
                }
            });
        },

        whatsapp: function (canvas, t) {
            var d = data('usage'); if (!d || d.whatsapp.empty) { return; } d = d.whatsapp;
            var group = d.groups[A.switches.whatsapp] || d.groups.all;
            var asBars = d.unit === 'day';
            var series = [{ label: 'Sent', data: group.sent, color: t.teal }];
            // Delivery receipts are optional: no legend entry for a series that is never tracked.
            if (d.delivery_tracked) { series.push({ label: 'Delivered', data: group.delivered, color: t['teal-deep'] }); }
            series.push({ label: 'Failed', data: group.failed, color: t.red });
            make(canvas, 'whatsapp', {
                type: asBars ? 'bar' : 'line',
                data: {
                    labels: d.labels,
                    datasets: series.map(function (s) {
                        return asBars
                            ? { label: s.label, data: s.data, backgroundColor: s.color, borderRadius: 3, maxBarThickness: 18 }
                            : { label: s.label, data: s.data, borderColor: s.color, backgroundColor: s.color, tension: 0, pointRadius: 3, pointHoverRadius: 5, spanGaps: false };
                    })
                },
                options: { interaction: { mode: 'index', intersect: false }, plugins: { legend: legend, tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + (c.parsed.y === null ? 'not tracked' : num(c.parsed.y)); } } } }, scales: baseScales(t, { __max: maxOf(group.sent, group.delivered, group.failed) }) }
            });
        },

        ai: function (canvas, t) {
            var d = data('usage'); if (!d || d.ai.empty) { return; } d = d.ai;
            make(canvas, 'ai', {
                data: {
                    labels: d.labels,
                    datasets: [
                        { type: 'bar', label: 'Successful requests', data: d.success, yAxisID: 'y', stack: 'requests', backgroundColor: t.teal, maxBarThickness: 28, order: 2 },
                        { type: 'bar', label: 'Failed requests', data: d.failed, yAxisID: 'y', stack: 'requests', backgroundColor: t.red, maxBarThickness: 28, order: 2 },
                        { type: 'line', label: 'Total tokens', data: d.tokens, yAxisID: 'y1', borderColor: t.slate, backgroundColor: t.slate, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 1 }
                    ]
                },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: legend, tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + num(c.parsed.y); } } } },
                    scales: baseScales(t, { __max: maxOf(d.success, d.failed) * 2, x: { stacked: true }, y: { stacked: true, title: { display: true, text: 'Requests', color: t.muted } }, y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: { color: t.muted }, title: { display: true, text: 'Tokens', color: t.muted } } })
                }
            });
        },

        'usage-hours': function (canvas, t) {
            var d = data('therapist_usage'); if (!d || d.empty) { return; }
            make(canvas, 'usage-hours', {
                type: 'bar',
                data: { labels: d.hour_labels, datasets: [{ label: 'Therapist-hours', data: d.by_hour, backgroundColor: d.by_hour.map(function (v, i) { return i === d.peak_hour ? t['teal-deep'] : t.teal; }), borderRadius: 2, maxBarThickness: 14 }] },
                options: {
                    layout: { padding: { bottom: 6 } },
                    plugins: { legend: { display: false }, tooltip: { callbacks: { title: function (items) { return items[0].label + ':00'; }, label: function (c) { return num(c.parsed.y) + (c.parsed.y === 1 ? ' therapist-hour' : ' therapist-hours'); } } } },
                    scales: baseScales(t, { __max: maxOf(d.by_hour), x: { ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12, color: t.muted } } })
                }
            });
        },

        'usage-days': function (canvas, t) {
            var d = data('therapist_usage'); if (!d || d.empty) { return; }
            make(canvas, 'usage-days', {
                type: 'bar',
                data: { labels: d.day_labels, datasets: [{ label: d.single ? 'Days active' : 'Therapist-days', data: d.by_day, backgroundColor: d.by_day.map(function (v, i) { return i === d.peak_day_index ? t['teal-deep'] : t.teal; }), borderRadius: 3, maxBarThickness: 28 }] },
                options: {
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return num(c.parsed.y) + (d.single ? ' days active' : ' therapists active (summed over dates)'); } } } },
                    scales: baseScales(t, { __max: maxOf(d.by_day), x: { ticks: { maxRotation: 0, autoSkip: false, color: t.muted } } })
                }
            });
        }
    };

    function configureChartJs() {
        var t = theme();
        Chart.defaults.color = t.muted;
        Chart.defaults.font.family = 'Manrope, system-ui, sans-serif';
        Chart.defaults.font.size = 12;
        Chart.defaults.plugins.tooltip.backgroundColor = t.text;
        Chart.defaults.plugins.tooltip.titleColor = t.bg;
        Chart.defaults.plugins.tooltip.bodyColor = t.bg;
        Chart.defaults.plugins.tooltip.footerColor = t.bg;
        Chart.defaults.plugins.tooltip.padding = 10;
        Chart.defaults.plugins.tooltip.cornerRadius = 8;
        Chart.defaults.plugins.tooltip.boxPadding = 4;
        Chart.defaults.plugins.tooltip.animation = { duration: 0 };

        return t;
    }

    function renderCanvas(c, t) {
        var kind = c.dataset.aaChart;
        if (kind === 'hist-patients') { builders.histogram(c, 'hist-patients', 'distributions', 'patients', t); }
        else if (kind === 'hist-sessions') { builders.histogram(c, 'hist-sessions', 'distributions', 'sessions', t); }
        else if (builders[kind]) { builders[kind](c, t); }
    }

    function renderAll() {
        if (typeof Chart === 'undefined' || !root()) { return; }
        destroyAll();
        var t = configureChartJs();

        root().querySelectorAll('canvas[data-aa-spark]').forEach(function (c) { builders.spark(c, t); });
        root().querySelectorAll('canvas[data-aa-chart]').forEach(function (c) { renderCanvas(c, t); });
        applyFilter();
        document.querySelectorAll('[data-aa-top-metric]').forEach(function (table) { table.hidden = table.dataset.aaTopMetric !== A.switches.top; });
        trackSections();
    }

    /** Render only the deferred section that just arrived, leaving existing charts untouched. */
    function renderSection(section) {
        if (typeof Chart === 'undefined' || !root() || !section) { return; }
        var t = configureChartJs();
        var selector = '[data-section="' + String(section).replace(/"/g, '\\"') + '"]';

        root().querySelectorAll('canvas[data-aa-spark]' + selector).forEach(function (c) { builders.spark(c, t); });
        root().querySelectorAll('canvas[data-aa-chart]' + selector).forEach(function (c) { renderCanvas(c, t); });

        if (section === 'attention' || section === 'growth') { applyFilter(); }
        if (section === 'top') {
            document.querySelectorAll('[data-aa-top-metric]').forEach(function (table) { table.hidden = table.dataset.aaTopMetric !== A.switches.top; });
        }
        trackSections();
    }

    /** Sticks the section nav under the panel top bar and marks the section in view. */
    function trackSections() {
        var nav = document.querySelector('.admin-analytics__nav');
        if (!nav) { return; }
        var bar = document.querySelector('.fi-topbar, header.sticky, [data-sidebar-header]');
        var top = bar ? Math.max(0, Math.round(bar.getBoundingClientRect().bottom)) : 0;
        root().style.setProperty('--aa-sticky-top', top + 'px');
        if (A.sectionObserver) { A.sectionObserver.disconnect(); }
        if (!window.IntersectionObserver) { return; }
        A.sectionObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) { return; }
                nav.querySelectorAll('a').forEach(function (a) { a.classList.toggle('is-current', a.dataset.aaNav === entry.target.id); });
            });
        }, { rootMargin: '-' + (top + 60) + 'px 0px -60% 0px' });
        root().querySelectorAll('.admin-analytics__section[id]').forEach(function (section) { A.sectionObserver.observe(section); });
    }

    function setSwitch(name, key) {
        A.switches[name] = key;
        document.querySelectorAll('[data-aa-switch="' + name + '"]').forEach(function (box) {
            box.querySelectorAll('.admin-analytics__switch-button').forEach(function (b) {
                var on = b.dataset.key === key;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            var select = box.querySelector('select');
            if (select) { select.value = key; }
        });
        if (name === 'top') {
            document.querySelectorAll('[data-aa-top-metric]').forEach(function (table) { table.hidden = table.dataset.aaTopMetric !== key; });
            return;
        }
        var t = theme();
        var canvas = root() && root().querySelector('canvas[data-aa-chart="' + name + '"]');
        if (!canvas) { return; }
        if (A.charts[name]) { A.charts[name].destroy(); delete A.charts[name]; }
        builders[name](canvas, t);
    }

    function setFilter(sliceKey) {
        A.filter = A.filter === sliceKey ? null : sliceKey;
        applyFilter();
    }

    function applyFilter() {
        var box = document.querySelector('[data-aa-attention]');
        document.querySelectorAll('[data-aa-slice]').forEach(function (b) { b.classList.toggle('is-selected', b.dataset.aaSlice === A.filter); });
        if (!box) { return; }
        var wanted = [];
        if (A.filter) {
            var btn = document.querySelector('[data-aa-slice="' + A.filter + '"]');
            wanted = btn && btn.dataset.filters ? btn.dataset.filters.split(',').filter(Boolean) : [];
        }
        var rows = box.querySelectorAll('tbody tr');
        var shown = 0;
        rows.forEach(function (row, index) {
            var reasons = (row.dataset.reasons || '').split(',');
            var match = wanted.length === 0 || wanted.some(function (w) { return reasons.indexOf(w) !== -1; });
            var visible = A.filter && wanted.length ? match : (A.expanded || index < 8);
            row.hidden = !visible;
            if (visible) { shown++; }
        });
        var count = document.querySelector('[data-aa-attention-count]');
        if (count) { count.textContent = 'Showing ' + shown + ' of ' + (count.dataset.total || rows.length); }
        var clear = document.querySelector('[data-aa-attention-clear]');
        if (clear) { clear.hidden = !(A.filter && wanted.length); }
        var toggle = document.querySelector('[data-aa-attention-toggle]');
        if (toggle) { toggle.textContent = A.expanded ? 'Show fewer' : 'View all'; toggle.hidden = !!(A.filter && wanted.length); }
    }

    function ensureChartJs(cb) {
        if (typeof Chart !== 'undefined') { cb(); return; }
        var script = document.querySelector('script[data-admin-analytics-chartjs="1"]');
        if (!script) { return; }
        script.addEventListener('load', cb, { once: true });
    }

    A.render = renderAll;
    A.renderSection = renderSection;
    A.destroy = destroyAll;
    A.resize = function () { Object.keys(A.charts).forEach(function (k) { if (A.charts[k]) { A.charts[k].resize(); } }); };
    A.setSwitch = setSwitch;
    A.setFilter = setFilter;
    A.applyFilter = applyFilter;

    if (!A.bound) {
        A.bound = true;

        document.addEventListener('click', function (event) {
            var button = event.target.closest('.admin-analytics__switch-button');
            if (button) { var box = button.closest('[data-aa-switch]'); window.__adminAnalytics.setSwitch(box.dataset.aaSwitch, button.dataset.key); return; }

            var slice = event.target.closest('[data-aa-slice]');
            if (slice) { window.__adminAnalytics.setFilter(slice.dataset.aaSlice); return; }

            if (event.target.closest('[data-aa-attention-toggle]')) { window.__adminAnalytics.expanded = !window.__adminAnalytics.expanded; window.__adminAnalytics.applyFilter(); return; }
            if (event.target.closest('[data-aa-attention-clear]')) { window.__adminAnalytics.filter = null; window.__adminAnalytics.applyFilter(); }
        });

        document.addEventListener('change', function (event) {
            var select = event.target.closest('.admin-analytics__switch-select');
            if (select) { window.__adminAnalytics.setSwitch(select.closest('[data-aa-switch]').dataset.aaSwitch, select.value); }
        });

        // Destroy charts before Livewire swaps the page so no orphaned instance (or its tooltip) survives navigation.
        ['livewire:navigate', 'livewire:navigating'].forEach(function (name) {
            document.addEventListener(name, function () { window.__adminAnalytics.destroy(); });
        });

        // Sidebar open/collapse and viewport changes resize the page container: resize every chart with it.
        var resizeTimer = null;
        function resizeCharts() {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () {
                Object.keys(window.__adminAnalytics.charts).forEach(function (k) {
                    var chart = window.__adminAnalytics.charts[k];
                    if (chart && chart.canvas && chart.canvas.isConnected) { chart.resize(); }
                });
            }, 80);
        }
        window.addEventListener('resize', resizeCharts);
        if (window.ResizeObserver && root()) { new ResizeObserver(resizeCharts).observe(root()); }
        document.addEventListener('transitionend', function (event) { if (event.target.closest && event.target.closest('.fi-sidebar')) { resizeCharts(); } });

        new MutationObserver(function () { window.clearTimeout(window.__adminAnalyticsTheme); window.__adminAnalyticsTheme = window.setTimeout(function () { window.__adminAnalytics.render(); }, 60); })
            .observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });
    }

    $wire.on('admin-analytics-updated', function (event) {
        var payload = Array.isArray(event) ? event[0] : event;
        var section = payload && (payload.section || (payload.detail && payload.detail.section));
        ensureChartJs(function () { renderSection(section); });
    });
    ensureChartJs(renderAll);
})();
