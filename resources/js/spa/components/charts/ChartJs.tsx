import { useEffect, useRef, type CanvasHTMLAttributes } from 'react';
import { Chart, registerables, type ChartConfiguration, type ChartType, type DefaultDataPoint } from 'chart.js';

/**
 * ChartJs — wrapper for Chart.js 4.4.1 (same version the Blade loads via <x-chart-js-script />
 * from public/js/vendor/chart.js/4.4.1). Replaces the per-page "create on canvas, wire:ignore" scripts.
 *
 * - The page supplies the full `config` (type, data, options) — keep page options identical to the Blade
 *   scripts (see each page spec, e.g. patient/05-case-detail.md §10 for the pain chart).
 * - The chart is destroyed and rebuilt when `config` changes identity (memoize it in the page).
 * - `lazy`: build only when the canvas scrolls into view (IntersectionObserver, rootMargin 120px),
 *   like the case-detail pain chart.
 * - Theme colors: read CSS variables in the page before building the config (getComputedStyle),
 *   as the Blade scripts do, so the three Physio/Patient themes restyle charts.
 */
Chart.register(...registerables);
Chart.defaults.font.family = 'Manrope, "Segoe UI", system-ui, sans-serif';

export interface ChartJsProps<TType extends ChartType = ChartType, TData = DefaultDataPoint<TType>, TLabel = unknown>
  extends Omit<CanvasHTMLAttributes<HTMLCanvasElement>, 'children'> {
  config: ChartConfiguration<TType, TData, TLabel>;
  lazy?: boolean;
}

export function ChartJs<TType extends ChartType = ChartType, TData = DefaultDataPoint<TType>, TLabel = unknown>({
  config,
  lazy = false,
  ...canvasProps
}: ChartJsProps<TType, TData, TLabel>) {
  const canvasRef = useRef<HTMLCanvasElement>(null);

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) {
      return;
    }

    let chart: Chart<TType, TData, TLabel> | null = null;
    let observer: IntersectionObserver | null = null;
    const build = () => {
      chart = new Chart(canvas, config);
    };

    if (lazy && 'IntersectionObserver' in window) {
      observer = new IntersectionObserver(
        (entries) => {
          if (entries.some((entry) => entry.isIntersecting)) {
            observer?.disconnect();
            build();
          }
        },
        { rootMargin: '120px 0px' },
      );
      observer.observe(canvas);
    } else {
      build();
    }

    return () => {
      observer?.disconnect();
      chart?.destroy();
    };
  }, [config, lazy]);

  return <canvas ref={canvasRef} {...canvasProps} />;
}
