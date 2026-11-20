import { useEffect, useRef, type CanvasHTMLAttributes } from 'react';
import type { Chart, ChartConfiguration, ChartType, DefaultDataPoint } from 'chart.js';
import { cssVar } from '@/lib/theme/cssVar';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import { loadChart } from './loadChart';

/** Axis text and grid lines for every chart that does not set its own, from the current theme's chart tokens. */
function applyThemeDefaults(ChartClass: typeof Chart): void {
  const tick = cssVar('--chart-tick');
  const grid = cssVar('--chart-grid');
  if (tick !== '') {
    ChartClass.defaults.color = tick;
  }
  if (grid !== '') {
    ChartClass.defaults.borderColor = grid;
  }
  const fontFamily = getComputedStyle(document.body).fontFamily;
  if (fontFamily !== '') {
    ChartClass.defaults.font.family = fontFamily;
  }
}

/**
 * ChartJs — wrapper for Chart.js 4.4.1, loaded on the first chart (see loadChart).
 *
 * - The page supplies the full `config` (type, data, options).
 * - The chart is destroyed and rebuilt when `config` changes identity (memoize it in the page).
 * - `lazy`: build only when the canvas scrolls into view (IntersectionObserver, rootMargin 120px),
 *   like the case-detail pain chart.
 * - Theme colors: read CSS variables in the page before building the config (getComputedStyle),
 *   so the three Physio/Patient themes restyle charts. A theme switch (html[data-theme]) rebuilds the
 *   chart; a page that bakes token colors into `config` re-reads them on the same switch (useDocumentTheme).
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
  const theme = useDocumentTheme();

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
          applyThemeDefaults(ChartClass);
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
  }, [config, lazy, theme]);

  return <canvas ref={canvasRef} {...canvasProps} />;
}
