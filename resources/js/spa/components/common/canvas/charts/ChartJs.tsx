import { useEffect, useRef, type CanvasHTMLAttributes } from 'react';
import type { Chart, ChartConfiguration, ChartType, DefaultDataPoint } from 'chart.js';
import { loadChart } from './loadChart';

/**
 * ChartJs — wrapper for Chart.js 4.4.1, loaded on the first chart (see loadChart).
 *
 * - The page supplies the full `config` (type, data, options).
 * - The chart is destroyed and rebuilt when `config` changes identity (memoize it in the page).
 * - `lazy`: build only when the canvas scrolls into view (IntersectionObserver, rootMargin 120px),
 *   like the case-detail pain chart.
 * - Theme colors: read CSS variables in the page before building the config (getComputedStyle),
 *   so the three Physio/Patient themes restyle charts.
 */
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
    let disposed = false;
    const build = () => {
      void loadChart().then((ChartClass) => {
        if (!disposed) {
          chart = new ChartClass(canvas, config);
        }
      });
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
      disposed = true;
      observer?.disconnect();
      chart?.destroy();
    };
  }, [config, lazy]);

  return <canvas ref={canvasRef} {...canvasProps} />;
}
