import type { Chart } from 'chart.js';

let pending: Promise<typeof Chart> | null = null;

/** Chart.js loads on the first chart, not with the app shell. Registered once with the Manrope default font. */
export function loadChart(): Promise<typeof Chart> {
  pending ??= import('chart.js').then(({ Chart: ChartClass, registerables }) => {
    ChartClass.register(...registerables);
    ChartClass.defaults.font.family = 'Manrope, "Segoe UI", system-ui, sans-serif';

    return ChartClass;
  });

  return pending;
}
