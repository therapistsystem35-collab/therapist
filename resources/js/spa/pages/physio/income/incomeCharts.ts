import { t } from '@/lib/i18n/t';
import type { ChartConfiguration } from 'chart.js';
import { formatStatementAmount } from '../../../lib/format/statementAmount';
import { cssVar, withHexAlpha } from '../../../lib/theme/cssVar';

const axisGrid = { display: false };
const xAxis = { grid: axisGrid, border: { display: false } };

/** The donut's ten colours, in the Filament order; the legend list reads the same tokens by index. */
export const INCOME_SERIES_TOKENS = [
  '--chart-series-0',
  '--chart-series-1',
  '--chart-series-2',
  '--chart-series-3',
  '--chart-series-4',
  '--chart-series-5',
  '--chart-series-6',
  '--chart-series-7',
  '--chart-series-8',
  '--chart-series-9',
] as const;

export type StatementMoney = { currency: string; lbpRate: number };

/** The Filament line chart: two filled series, no chart legend (the card draws its own), money on the ticks and tooltips. */
export function incomeSeriesChart(
  series: { label: string; income: number; expense: number }[],
  money: StatementMoney = { currency: 'USD', lbpRate: 1 },
): ChartConfiguration {
  const revenue = cssVar('--chart-series-0');
  const expense = cssVar('--chart-expense');
  const radius = series.length <= 12 ? 4 : 2;
  const format = (value: unknown) => formatStatementAmount(Number(value) || 0, money.currency, money.lbpRate);

  return {
    type: 'line',
    data: {
      labels: series.map((row) => row.label),
      datasets: [
        {
          label: t('physio.analysis_charts.revenue'),
          data: series.map((row) => Number(row.income) || 0),
          borderColor: revenue,
          backgroundColor: withHexAlpha(revenue, 0.1),
          fill: true,
          tension: 0.35,
          pointRadius: radius,
          pointHoverRadius: 6,
          borderWidth: 2,
        },
        {
          label: t('physio.analysis_charts.expenses'),
          data: series.map((row) => Number(row.expense) || 0),
          borderColor: expense,
          backgroundColor: withHexAlpha(expense, 0.08),
          fill: true,
          tension: 0.35,
          pointRadius: radius,
          pointHoverRadius: 6,
          borderWidth: 2,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        title: { display: false },
        tooltip: {
          position: 'nearest',
          caretPadding: 10,
          padding: 10,
          displayColors: true,
          callbacks: {
            label: (context) => ` ${context.dataset.label ?? ''}: ${format(context.parsed?.y ?? context.raw)}`,
          },
        },
      },
      scales: {
        x: xAxis,
        y: {
          beginAtZero: true,
          border: { display: false },
          grid: { color: cssVar('--chart-grid') },
          ticks: { padding: 6, callback: (value) => format(value) },
        },
      },
    },
  };
}

/** The Filament doughnut: 68% cutout, card-coloured borders, no chart legend (the panel lists the amounts). */
export function incomeBreakdownChart(
  rows: { category: string; total: number }[],
  money: StatementMoney = { currency: 'USD', lbpRate: 1 },
): ChartConfiguration {
  const config: ChartConfiguration<'doughnut'> = {
    type: 'doughnut',
    data: {
      labels: rows.map((row) => row.category),
      datasets: [{
        data: rows.map((row) => Number(row.total) || 0),
        backgroundColor: rows.map((_, index) => cssVar(INCOME_SERIES_TOKENS[index % INCOME_SERIES_TOKENS.length])),
        borderWidth: 2,
        borderColor: cssVar('--card'),
        hoverOffset: 4,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '68%',
      plugins: {
        legend: { display: false },
        title: { display: false },
        tooltip: {
          callbacks: {
            label: (context) => ` ${context.label}: ${formatStatementAmount(Number(context.parsed) || 0, money.currency, money.lbpRate)}`,
          },
        },
      },
    },
  };
  return config as unknown as ChartConfiguration;
}
