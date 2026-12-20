import type { Chart } from 'chart.js';

let pending: Promise<typeof Chart> | null = null;

/**
 * Chart.js loads on the first chart, not with the app shell. Registered once with the Manrope default font.
 *
 * Only what the app draws is registered (bar, line and doughnut charts on category/linear axes), so the radar, polar,
 * bubble, scatter, pie, time and logarithmic code tree-shakes out. Every plugin `registerables` registers stays,
 * Colors included (it colours datasets that set none), so the charts look the same. A chart of another type or a
 * `time`/`logarithmic` axis needs its controller, element or scale added here.
 */
export function loadChart(): Promise<typeof Chart> {
  pending ??= import('chart.js').then(({
    Chart: ChartClass,
    BarController, LineController, DoughnutController,
    BarElement, LineElement, PointElement, ArcElement,
    CategoryScale, LinearScale,
    Colors, Decimation, Filler, Legend, SubTitle, Title, Tooltip,
  }) => {
    ChartClass.register(
      BarController, LineController, DoughnutController,
      BarElement, LineElement, PointElement, ArcElement,
      CategoryScale, LinearScale,
      Colors, Decimation, Filler, Legend, SubTitle, Title, Tooltip,
    );
    ChartClass.defaults.font.family = 'Manrope, "Segoe UI", system-ui, sans-serif';

    return ChartClass;
  });

  return pending;
}
