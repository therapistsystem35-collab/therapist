import type { ChartConfiguration } from 'chart.js';
import { t } from '@/lib/i18n/t';
import { formatNumber } from '@/lib/format';
import { formatMonthDay } from '@/lib/dates/format';
import type { Locale } from '@/lib/i18n/translator';
import type { PainChartPoint as PainPoint } from '../../lib/api/patient/cases';

/** The case page's pain chart (Chart.js): its colours and config, at the production case-detail.blade.php values. */

export type ChartTheme = {
  before: string;
  after: string;
  beforeSoft: string;
  afterSoft: string;
  grid: string;
  tick: string;
  tickSoft: string;
  textMuted: string;
  tooltipBg: string;
  tooltipText: string;
  tooltipBorder: string;
};

/** The production `.cd-pain-chart-card` chart colours (patient-tokens.css, "Case detail"; dark values there). */
export function readChartTheme(root: Element): ChartTheme {
  const styles = getComputedStyle(root);
  const value = (prop: string) => styles.getPropertyValue(prop).trim();
  return {
    before: value('--pt-case-chart-before'),
    after: value('--pt-case-chart-after'),
    beforeSoft: value('--pt-case-chart-before-soft'),
    afterSoft: value('--pt-case-chart-after-soft'),
    grid: value('--pt-case-chart-grid'),
    tick: value('--pt-case-chart-tick'),
    tickSoft: value('--pt-case-chart-tick-soft'),
    textMuted: value('--pt-case-chart-text-muted'),
    tooltipBg: value('--pt-case-chart-tooltip-bg'),
    tooltipText: value('--pt-case-chart-tooltip-text'),
    tooltipBorder: value('--pt-case-chart-tooltip-border'),
  };
}

/** The API's `M j` label of a point ("Nov 1"), in the app locale. */
export function pointDay(label: string, locale: Locale): string {
  const match = /^([A-Za-z]{3}) (\d{1,2})$/.exec(label);
  const month = match === null ? -1 : ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'].indexOf(match[1].toLowerCase());
  if (locale !== 'ar' || match === null || month < 0) {
    return label;
  }
  return formatMonthDay(`2000-${String(month + 1).padStart(2, '0')}-${match[2].padStart(2, '0')}`, locale) ?? label;
}

export function painChartConfig(points: PainPoint[], theme: ChartTheme, locale: Locale): ChartConfiguration<'line'> {
  return {
    type: 'line',
    data: {
      labels: points.map((point) => (point.ordinal ? t('patient.case_detail_page.chart_ordinal', { ordinal: formatNumber(point.ordinal) }) : pointDay(point.label, locale))),
      datasets: [
        {
          label: t('patient.case_detail_page.pain_before'),
          data: points.map((point) => (point.before === null ? null : Number(point.before))),
          borderColor: theme.before,
          backgroundColor: theme.beforeSoft,
          pointBackgroundColor: theme.before,
          pointBorderColor: theme.before,
          pointHoverBackgroundColor: theme.before,
          pointHoverBorderColor: theme.before,
          pointRadius: 2.5,
          pointHoverRadius: 5,
          pointHitRadius: 12,
          tension: 0.3,
          spanGaps: false,
          borderWidth: 2,
        },
        {
          label: t('patient.case_detail_page.pain_after'),
          data: points.map((point) => (point.after === null ? null : Number(point.after))),
          borderColor: theme.after,
          backgroundColor: theme.afterSoft,
          pointBackgroundColor: theme.after,
          pointBorderColor: theme.after,
          pointHoverBackgroundColor: theme.after,
          pointHoverBorderColor: theme.after,
          pointRadius: 2.5,
          pointHoverRadius: 5,
          pointHitRadius: 12,
          tension: 0.3,
          spanGaps: false,
          borderWidth: 2,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      scales: {
        y: {
          beginAtZero: true,
          max: 10,
          ticks: { stepSize: 1, padding: 8, callback: (value) => formatNumber(Number(value)), color: theme.tickSoft, font: { size: 11, weight: 500 } },
          grid: { color: theme.grid, lineWidth: 1, drawTicks: false },
          border: { display: false },
        },
        x: {
          grid: { display: false },
          border: { display: false },
          ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8, color: theme.tick, font: { size: 11, weight: 600 }, padding: 6 },
        },
      },
      plugins: {
        legend: {
          display: true,
          position: 'bottom',
          align: 'start',
          labels: {
            boxWidth: 8,
            boxHeight: 8,
            padding: 18,
            usePointStyle: true,
            pointStyle: 'circle',
            color: theme.textMuted,
            font: { size: 12, weight: 500 },
          },
        },
        tooltip: {
          enabled: true,
          position: 'nearest',
          caretPadding: 8,
          padding: { top: 10, right: 12, bottom: 10, left: 12 },
          cornerRadius: 8,
          displayColors: true,
          usePointStyle: true,
          boxWidth: 8,
          boxHeight: 8,
          boxPadding: 4,
          backgroundColor: theme.tooltipBg,
          titleColor: theme.tooltipText,
          bodyColor: theme.textMuted,
          borderColor: theme.tooltipBorder,
          borderWidth: 1,
          titleFont: { size: 12, weight: 600 },
          bodyFont: { size: 12, weight: 500 },
          callbacks: {
            label: (item) => `${item.dataset.label ?? ''}: ${formatNumber(item.parsed.y ?? 0)}`,
            title(items) {
              const item = items[0];
              if (!item) {
                return '';
              }
              const point = points[item.dataIndex];
              return point ? (point.label ? pointDay(point.label, locale) : item.label) : item.label || '';
            },
            afterBody(items) {
              const item = items[0];
              if (!item) {
                return;
              }
              const point = points[item.dataIndex];
              if (point?.progression) {
                return t('patient.case_detail_page.progression_value', { value: point.progression });
              }
            },
          },
        },
      },
    },
  };
}
