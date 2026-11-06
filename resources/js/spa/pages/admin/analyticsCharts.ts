import type { ChartConfiguration, ChartType, Plugin, TooltipItem } from 'chart.js';
import { t } from '@/lib/i18n/t';
import { cssVar, withHexAlpha } from '../../lib/theme/cssVar';
import { formatCount, formatMoney } from './analyticsFormat';
import type * as Payload from '@/lib/api/admin/analytics';

/** Chart.js configs for the Admin Analytics page, one builder per chart, from the section payloads. */
export type AnalyticsChartConfig = ChartConfiguration<ChartType, (number | null)[], string>;

type Tooltip = TooltipItem<ChartType>;
type Slice = Payload.Slice;

const NARROW_WIDTH = 480;
const LEGEND = { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } } as const;
const SLICE_TOKENS: Record<string, string> = { red: '--chart-danger' };

function colors() {
  return {
    teal: cssVar('--chart-teal'),
    tealSoft: cssVar('--chart-teal-soft'),
    tealDeep: cssVar('--chart-teal-deep'),
    slate: cssVar('--chart-slate'),
    slateSoft: cssVar('--chart-slate-soft'),
    amber: cssVar('--chart-amber'),
    red: cssVar('--chart-danger'),
    muted: cssVar('--chart-tick'),
    grid: cssVar('--chart-track'),
    text: cssVar('--foreground'),
    surface: cssVar('--background'),
  };
}

type Colors = ReturnType<typeof colors>;

/** The chart token behind a slice color the server names. Legend swatches and donuts share it. */
export function sliceToken(color: string): string {
  return SLICE_TOKENS[color] ?? `--chart-${color}`;
}

function valueOf(item: Tooltip): number {
  return Number((item.parsed as { y: number | null }).y);
}

function maxOf(...lists: Array<ReadonlyArray<number | null> | undefined>): number {
  return Math.max(0, ...lists.flatMap((list) => (list ?? []).map((value) => Number(value ?? 0))));
}

/** Integer ticks for count axes; step 1 while the largest value is under 10. */
function countTicks(c: Colors, max: number) {
  return { precision: 0, color: c.muted, ...(max < 10 ? { stepSize: 1 } : {}) };
}

function countScales(c: Colors, max: number) {
  return {
    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, color: c.muted } },
    // A single event should not fill the whole chart height.
    y: { beginAtZero: true, ticks: countTicks(c, max), grid: { color: c.grid }, ...(max < 4 ? { suggestedMax: 4 } : {}) },
  };
}

function finish(config: AnalyticsChartConfig, c: Colors): AnalyticsChartConfig {
  const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  const options = config.options ?? {};

  return {
    ...config,
    options: {
      ...options,
      color: c.muted,
      responsive: true,
      maintainAspectRatio: false,
      ...(reducedMotion ? { animation: false } : {}),
      plugins: {
        ...options.plugins,
        tooltip: {
          backgroundColor: c.text,
          titleColor: c.surface,
          bodyColor: c.surface,
          footerColor: c.surface,
          padding: 10,
          cornerRadius: 8,
          boxPadding: 4,
          animation: { duration: 0 },
          ...options.plugins?.tooltip,
        },
      },
    },
  };
}

function centerText(total: number, caption: string, c: Colors): Plugin {
  return {
    id: 'analyticsCenter',
    afterDraw(chart) {
      const arc = chart.getDatasetMeta(0).data[0];
      if (!arc) return;
      const { ctx } = chart;
      ctx.save();
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillStyle = c.text;
      ctx.font = '700 22px Manrope, sans-serif';
      ctx.fillText(formatCount(total), arc.x, arc.y - 6);
      ctx.fillStyle = c.muted;
      ctx.font = '500 11px Manrope, sans-serif';
      ctx.fillText(caption, arc.x, arc.y + 14);
      ctx.restore();
    },
  };
}

function donut(data: { slices: Slice[]; total: number }, onSlice?: (slice: Slice) => void): AnalyticsChartConfig {
  const c = colors();
  const options: ChartConfiguration<'doughnut'>['options'] = {
    cutout: '65%',
    plugins: {
      legend: { display: false },
      tooltip: { callbacks: { label: (item) => {
        const slice = data.slices[item.dataIndex];
        return `${slice.label}: ${formatCount(slice.value)} (${slice.percent.toFixed(1)}%)`;
      } } },
    },
    onClick: (_event, elements) => {
      if (onSlice && elements.length > 0) onSlice(data.slices[elements[0].index]);
    },
  };

  return finish({
    type: 'doughnut',
    data: {
      labels: data.slices.map((slice) => slice.label),
      datasets: [{ data: data.slices.map((slice) => slice.value), backgroundColor: data.slices.map((slice) => cssVar(sliceToken(slice.color)) || c.slate), borderWidth: 0 }],
    },
    options: options as AnalyticsChartConfig['options'],
    plugins: [centerText(data.total, t('admin.analytics_charts.subscribed'), c)],
  }, c);
}

export function statusChart(status: Payload.GrowthSection['status'], onSlice: (slice: Slice) => void): AnalyticsChartConfig {
  return donut(status, onSlice);
}

export function segmentsChart(segments: Payload.EngagementSection['segments']): AnalyticsChartConfig {
  return donut(segments);
}

/** Rounds up to 1, 2, 2.5 or 5 times a power of ten, so axis ticks land on round amounts. */
export function niceCeil(value: number): number {
  const power = 10 ** Math.floor(Math.log10(value));

  return ([1, 2, 2.5, 5, 10].find((step) => step * power >= value) ?? 10) * power;
}

export function mrrChart(revenue: Payload.RevenueSection): AnalyticsChartConfig {
  const c = colors();
  const moves = revenue.movements;
  const currency = revenue.currency ?? 'USD';
  const money = (value: number, signed = false) => formatMoney(value, currency, signed);
  const mrr = t('admin.analytics_charts.mrr');
  const gains = [...moves.new, ...moves.expansion, ...moves.reactivation];
  const losses = [...moves.contraction, ...moves.churn];
  const span = niceCeil(Math.max(1, maxOf(gains), Math.abs(Math.min(0, ...losses))) * 1.1);
  const bar = (label: string, data: number[], backgroundColor: string) => ({ type: 'bar' as const, label, data, backgroundColor, stack: 'moves', yAxisID: 'y', borderRadius: 3, maxBarThickness: 28, order: 2 });
  // Axis titles only while the chart is wide enough to spare the room.
  const axisTitles: Plugin = {
    id: 'analyticsAxisTitles',
    beforeLayout(chart) {
      for (const scale of ['y', 'y1']) {
        const title = (chart.options.scales?.[scale] as { title?: { display?: boolean } } | undefined)?.title;
        if (title) title.display = chart.width >= NARROW_WIDTH;
      }
    },
  };

  return finish({
    type: 'bar',
    data: {
      labels: moves.labels,
      datasets: [
        { type: 'line', label: mrr, data: moves.mrr, yAxisID: 'y1', borderColor: c.text, backgroundColor: c.text, borderWidth: 2, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 1 },
        bar(t('admin.analytics_charts.new'), moves.new, c.teal),
        bar(t('admin.analytics_charts.expansion'), moves.expansion, c.tealSoft),
        bar(t('admin.analytics_charts.reactivation'), moves.reactivation, c.slateSoft),
        bar(t('admin.analytics_charts.contraction'), moves.contraction, c.amber),
        bar(t('admin.analytics_charts.churn'), moves.churn, withHexAlpha(c.red, 0.85)),
      ],
    },
    options: {
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: LEGEND,
        tooltip: {
          filter: (item) => item.dataset.label === mrr || valueOf(item) !== 0,
          callbacks: {
            label: (item) => `${item.dataset.label}: ${money(valueOf(item), item.dataset.label !== mrr)}`,
            footer: (items) => t('admin.analytics_charts.net_change', {
              value: money(items.filter((item) => item.dataset.label !== mrr).reduce((sum, item) => sum + valueOf(item), 0), true),
            }),
          },
        },
      },
      scales: {
        x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, color: c.muted } },
        y: {
          stacked: true,
          min: -span,
          max: span,
          grid: { color: (context) => (context.tick?.value === 0 ? c.muted : c.grid) },
          ticks: { color: c.muted, stepSize: span / 2, callback: (value) => money(Number(value)) },
          title: { display: true, text: t('admin.analytics_charts.movement'), color: c.muted },
        },
        y1: {
          position: 'right',
          beginAtZero: true,
          suggestedMax: Math.max(1, maxOf(moves.mrr)) * 1.2,
          grid: { drawOnChartArea: false },
          ticks: { color: c.muted, maxTicksLimit: 6, callback: (value) => money(Number(value)) },
          title: { display: true, text: mrr, color: c.muted },
        },
      },
    },
    plugins: [axisTitles],
  }, c);
}

/**
 * Event metrics draw their running total over the period: a few isolated events read as steps
 * rather than as stray bars. State metrics draw their level.
 */
export function sparkValues(card: Pick<Payload.SparkCard, 'kind'> & { spark: Payload.Spark }): number[] {
  if (card.kind === 'state') return card.spark.values.map((value) => Number(value ?? 0));
  let running = 0;

  return card.spark.values.map((value) => {
    running += Number(value ?? 0);
    return running;
  });
}

export function sparkChart(card: Payload.SparkCard & { spark: Payload.Spark }): AnalyticsChartConfig {
  const c = colors();

  return finish({
    type: 'line',
    data: {
      labels: card.spark.labels,
      datasets: [{ data: sparkValues(card), borderColor: c.teal, backgroundColor: withHexAlpha(c.teal, 0.12), fill: true, stepped: card.kind !== 'state', tension: 0, pointRadius: 0, borderWidth: 1.5, spanGaps: true }],
    },
    options: { events: [], scales: { x: { display: false }, y: { display: false, beginAtZero: true } }, plugins: { legend: { display: false }, tooltip: { enabled: false } } },
  }, c);
}

export function growthChart(growth: Payload.GrowthSeries): AnalyticsChartConfig {
  const c = colors();
  const newMax = maxOf(growth.new_patients);

  return finish({
    type: 'bar',
    data: {
      labels: growth.labels,
      datasets: [
        { type: 'bar', label: t('admin.analytics_charts.new_patients'), data: growth.new_patients, yAxisID: 'y1', backgroundColor: withHexAlpha(c.teal, 0.3), borderRadius: 4, maxBarThickness: 26, order: 3 },
        { type: 'line', label: t('admin.analytics_charts.cumulative_therapists'), data: growth.cumulative_therapists, yAxisID: 'y', borderColor: c.teal, backgroundColor: c.teal, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 1 },
        { type: 'line', label: t('admin.analytics_charts.cumulative_patients'), data: growth.cumulative_patients, yAxisID: 'y', borderColor: c.slate, backgroundColor: c.slate, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 2 },
      ],
    },
    options: {
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: LEGEND, tooltip: { callbacks: { label: (item) => `${item.dataset.label}: ${formatCount(valueOf(item))}` } } },
      scales: (() => {
        const scales = countScales(c, maxOf(growth.cumulative_therapists, growth.cumulative_patients));
        return {
          ...scales,
          y: { ...scales.y, position: 'left' as const, title: { display: true, text: t('admin.analytics_charts.cumulative'), color: c.muted } },
          y1: { position: 'right' as const, beginAtZero: true, suggestedMax: Math.max(1, newMax) * 2.5, grid: { drawOnChartArea: false }, ticks: countTicks(c, newMax * 2.5), title: { display: true, text: t('admin.analytics_charts.new_patients_per_bucket'), color: c.muted } },
        };
      })(),
    },
  }, c);
}

/** The text beside a funnel bar; a narrow chart keeps only the count and the step's conversion. */
export function funnelText(steps: Payload.FunnelStep[], index: number, narrow: boolean): string {
  const step = steps[index];
  const parts = [formatCount(step.value)];
  if (step.conversion !== null) {
    parts.push(narrow ? `${step.conversion.toFixed(0)}%` : t('admin.analytics_charts.of_previous', { value: step.conversion.toFixed(1) }));
  }
  if (!narrow && step.of_first !== null && index > 1) {
    parts.push(t('admin.analytics_charts.of_first', { value: step.of_first.toFixed(1), first: steps[0].label.toLowerCase() }));
  }

  return parts.join('  ·  ');
}

export function funnelChart(funnel: Payload.Funnel): AnalyticsChartConfig {
  const c = colors();
  const values = funnel.steps.map((step) => step.value);
  const endLabels: Plugin = {
    id: 'analyticsEndLabels',
    afterDatasetsDraw(chart) {
      const { ctx } = chart;
      ctx.save();
      ctx.fillStyle = c.text;
      ctx.font = '600 11px Manrope, sans-serif';
      ctx.textBaseline = 'middle';
      chart.getDatasetMeta(0).data.forEach((bar, index) => {
        ctx.fillText(funnelText(funnel.steps, index, chart.width < NARROW_WIDTH), bar.x + 8, bar.y);
      });
      ctx.restore();
    },
  };

  return finish({
    type: 'bar',
    data: {
      labels: funnel.steps.map((step) => step.label),
      datasets: [{ label: t('admin.analytics_charts.therapists'), data: values, backgroundColor: [1, 0.78, 0.58, 0.4].slice(0, values.length).map((alpha) => withHexAlpha(c.teal, alpha)), borderRadius: 6, barPercentage: 0.82 }],
    },
    options: {
      indexAxis: 'y',
      layout: { padding: { right: 12 } },
      plugins: { legend: LEGEND, tooltip: { callbacks: { label: (item) => funnelText(funnel.steps, item.dataIndex, item.chart.width < NARROW_WIDTH) } } },
      scales: { x: { display: false, beginAtZero: true, max: Math.max(1, ...values) * 2.2 }, y: { grid: { display: false }, ticks: { color: c.text } } },
    },
    plugins: [endLabels],
  }, c);
}

export function weeklyChart(weekly: Payload.EngagementSection['weekly']): AnalyticsChartConfig {
  const c = colors();

  return finish({
    type: 'line',
    data: {
      labels: weekly.labels,
      datasets: [{ label: t('admin.analytics_charts.active_per_week'), data: weekly.values, borderColor: c.teal, backgroundColor: withHexAlpha(c.teal, 0.15), fill: 'origin', cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4 }],
    },
    options: {
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: LEGEND,
        tooltip: { callbacks: {
          title: (items) => t('admin.analytics_charts.week_of', { label: items[0].label }),
          label: (item) => t('admin.analytics_charts.active_therapists', { count: formatCount(valueOf(item)) }),
        } },
      },
      scales: countScales(c, maxOf(weekly.values)),
    },
  }, c);
}

export function sessionsChart(series: Payload.SessionSeries): AnalyticsChartConfig {
  const c = colors();
  const scales = countScales(c, maxOf(series.confirmed, series.auto, series.missed, series.cancelled) * 2);
  const marker = series.marker;
  const markerLine: Plugin = {
    id: 'analyticsMarker',
    afterDatasetsDraw(chart) {
      if (!marker) return;
      const { ctx, chartArea: area } = chart;
      const x = chart.scales.x.getPixelForValue(marker.index);
      ctx.save();
      ctx.setLineDash([5, 4]);
      ctx.strokeStyle = c.muted;
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(x, area.top);
      ctx.lineTo(x, area.bottom);
      ctx.stroke();
      ctx.setLineDash([]);
      ctx.fillStyle = c.muted;
      ctx.font = '600 10px Manrope, sans-serif';
      ctx.textAlign = x > area.right - 110 ? 'right' : 'left';
      ctx.fillText(marker.label, x + (ctx.textAlign === 'right' ? -4 : 4), area.top + 10);
      ctx.restore();
    },
  };

  return finish({
    type: 'bar',
    data: {
      labels: series.labels,
      datasets: [
        { label: t('admin.analytics_charts.confirmed'), data: series.confirmed, backgroundColor: c.teal, maxBarThickness: 28 },
        { label: t('admin.analytics_charts.auto_completed'), data: series.auto, backgroundColor: c.tealSoft, maxBarThickness: 28 },
        { label: t('admin.analytics_charts.missed'), data: series.missed, backgroundColor: c.amber, maxBarThickness: 28 },
        { label: t('admin.analytics_charts.cancelled'), data: series.cancelled, backgroundColor: withHexAlpha(c.red, 0.7), maxBarThickness: 28 },
      ],
    },
    options: {
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: LEGEND,
        tooltip: { callbacks: { footer: (items) => t('admin.analytics_charts.total', { value: formatCount(items.reduce((sum, item) => sum + valueOf(item), 0)) }) } },
      },
      scales: { x: { ...scales.x, stacked: true }, y: { ...scales.y, stacked: true } },
    },
    plugins: [markerLine],
  }, c);
}

export function histogramChart(histogram: Payload.Histogram): AnalyticsChartConfig {
  const c = colors();
  const scales = countScales(c, maxOf(histogram.values));

  return finish({
    type: 'bar',
    data: {
      labels: histogram.labels,
      datasets: [{ label: t('admin.analytics_charts.therapists'), data: histogram.values, backgroundColor: withHexAlpha(c.teal, 0.78), hoverBackgroundColor: c.teal, categoryPercentage: 1, barPercentage: 0.95, borderRadius: 3 }],
    },
    options: {
      layout: { padding: { bottom: 14 } },
      plugins: {
        legend: LEGEND,
        tooltip: { callbacks: {
          title: () => '',
          label: (item) => {
            const replace = { count: formatCount(valueOf(item)), bucket: histogram.labels[item.dataIndex], unit: histogram.unit };
            return valueOf(item) === 1 ? t('admin.analytics_charts.histogram_one', replace) : t('admin.analytics_charts.histogram_many', replace);
          },
        } },
      },
      scales: {
        ...scales,
        x: {
          ...scales.x,
          ticks: { maxRotation: 0, minRotation: 0, autoSkip: false, color: c.muted, padding: 6 },
          title: { display: true, text: histogram.unit === 'patients' ? t('admin.analytics_charts.patients') : t('admin.analytics_charts.sessions_in_period'), color: c.muted, padding: { top: 4 } },
        },
      },
    },
  }, c);
}

export function whatsappChart(whatsapp: Payload.WhatsAppSeries, groupKey: string): AnalyticsChartConfig {
  const c = colors();
  const group = whatsapp.groups[groupKey] ?? whatsapp.groups.all;
  const asBars = whatsapp.unit === 'day';
  // Delivery receipts are optional: no legend entry for a series that is never tracked.
  const series = [
    { label: t('admin.analytics_charts.sent'), data: group.sent, color: c.teal },
    ...(whatsapp.delivery_tracked ? [{ label: t('admin.analytics_charts.delivered'), data: group.delivered, color: c.tealDeep }] : []),
    { label: t('admin.analytics_charts.failed'), data: group.failed, color: c.red },
  ];

  return finish({
    type: asBars ? 'bar' : 'line',
    data: {
      labels: whatsapp.labels,
      datasets: series.map(({ label, data, color }) => (asBars
        ? { label, data, backgroundColor: color, borderRadius: 3, maxBarThickness: 18 }
        : { label, data, borderColor: color, backgroundColor: color, tension: 0, pointRadius: 3, pointHoverRadius: 5, spanGaps: false })),
    },
    options: {
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: LEGEND,
        tooltip: { callbacks: { label: (item) => {
          const raw = (item.parsed as { y: number | null }).y;
          return `${item.dataset.label}: ${raw === null ? t('admin.analytics_charts.not_tracked') : formatCount(raw)}`;
        } } },
      },
      scales: countScales(c, maxOf(group.sent, group.delivered, group.failed)),
    },
  }, c);
}

export function aiChart(ai: Payload.AiSeries): AnalyticsChartConfig {
  const c = colors();
  const scales = countScales(c, maxOf(ai.success, ai.failed) * 2);

  return finish({
    type: 'bar',
    data: {
      labels: ai.labels,
      datasets: [
        { type: 'bar', label: t('admin.analytics_charts.successful_requests'), data: ai.success, yAxisID: 'y', stack: 'requests', backgroundColor: c.teal, maxBarThickness: 28, order: 2 },
        { type: 'bar', label: t('admin.analytics_charts.failed_requests'), data: ai.failed, yAxisID: 'y', stack: 'requests', backgroundColor: c.red, maxBarThickness: 28, order: 2 },
        { type: 'line', label: t('admin.analytics_charts.total_tokens'), data: ai.tokens, yAxisID: 'y1', borderColor: c.slate, backgroundColor: c.slate, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, order: 1 },
      ],
    },
    options: {
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: LEGEND, tooltip: { callbacks: { label: (item) => `${item.dataset.label}: ${formatCount(valueOf(item))}` } } },
      scales: {
        x: { ...scales.x, stacked: true },
        y: { ...scales.y, stacked: true, title: { display: true, text: t('admin.analytics_charts.requests'), color: c.muted } },
        y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: { color: c.muted }, title: { display: true, text: t('admin.analytics_charts.tokens'), color: c.muted } },
      },
    },
  }, c);
}

export function usageHoursChart(usage: Payload.UsageSection): AnalyticsChartConfig {
  const c = colors();
  const scales = countScales(c, maxOf(usage.by_hour));

  return finish({
    type: 'bar',
    data: {
      labels: usage.hour_labels,
      datasets: [{ label: t('admin.analytics_charts.therapist_hours'), data: usage.by_hour, backgroundColor: usage.by_hour.map((_, index) => (index === usage.peak_hour ? c.tealDeep : c.teal)), borderRadius: 2, maxBarThickness: 14 }],
    },
    options: {
      layout: { padding: { bottom: 6 } },
      plugins: {
        legend: { display: false },
        tooltip: { callbacks: {
          title: (items) => `${items[0].label}:00`,
          label: (item) => (valueOf(item) === 1 ? t('admin.analytics_charts.hour_one', { count: formatCount(1) }) : t('admin.analytics_charts.hour_many', { count: formatCount(valueOf(item)) })),
        } },
      },
      scales: { ...scales, x: { ...scales.x, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12, color: c.muted } } },
    },
  }, c);
}

export function usageDaysChart(usage: Payload.UsageSection): AnalyticsChartConfig {
  const c = colors();
  const scales = countScales(c, maxOf(usage.by_day));

  return finish({
    type: 'bar',
    data: {
      labels: usage.day_labels,
      datasets: [{ label: usage.single ? t('admin.analytics_charts.days_active') : t('admin.analytics_charts.therapist_days'), data: usage.by_day, backgroundColor: usage.by_day.map((_, index) => (index === usage.peak_day_index ? c.tealDeep : c.teal)), borderRadius: 3, maxBarThickness: 28 }],
    },
    options: {
      plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (item) => {
          const count = formatCount(valueOf(item));
          return usage.single ? t('admin.analytics_charts.days_active_count', { count }) : t('admin.analytics_charts.therapists_active_summed', { count });
        } } },
      },
      scales: { ...scales, x: { ...scales.x, ticks: { maxRotation: 0, autoSkip: false, color: c.muted } } },
    },
  }, c);
}
