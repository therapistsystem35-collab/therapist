import { useEffect, useRef, type CanvasHTMLAttributes } from 'react';
import type { Chart, ChartConfiguration, ChartType, DefaultDataPoint } from 'chart.js';
import { intlLocale } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import type { Direction, Locale } from '@/lib/i18n/translator';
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
 * Arabic and French: number and date formatting through the app's Intl tag, and RTL tooltips in Arabic. English (and any
 * `options.locale` the page set itself) is passed through unchanged.
 */
function localized<TConfig extends { options?: unknown }>(config: TConfig, locale: Locale, dir: Direction): TConfig {
  if (locale === 'en') {
    return config;
  }
  const options = (config.options ?? {}) as { locale?: string; plugins?: { tooltip?: object } };
  const tooltip = options.plugins?.tooltip ?? {};

  return {
    ...config,
    options: {
      ...options,
      locale: options.locale ?? intlLocale(locale),
      plugins: { ...options.plugins, tooltip: dir === 'rtl' ? { rtl: true, textDirection: 'rtl', ...tooltip } : tooltip },
    },
  };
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
  const { locale, dir } = useLocale();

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
          chart = new ChartClass(canvas, localized(config, locale, dir));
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
  }, [config, lazy, theme, locale, dir]);

  return <canvas ref={canvasRef} {...canvasProps} />;
}
