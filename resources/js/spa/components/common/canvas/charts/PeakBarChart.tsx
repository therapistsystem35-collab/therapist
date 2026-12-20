import { useMemo, useRef } from 'react';
import type { Chart, ChartConfiguration, Plugin } from 'chart.js';
import { ChartJs } from './ChartJs';

/** Puts the "Peak" label centred over a bar, 8px above its top. Left to right, so the glyphs never flip in RTL. */
export function placePeakLabel(label: HTMLElement | null, chart: Chart, peakIndex: number): void {
  if (label === null) {
    return;
  }
  const bar = peakIndex >= 0 ? chart.getDatasetMeta(0).data[peakIndex] : undefined;
  if (bar === undefined) {
    label.hidden = true;
    return;
  }
  label.hidden = false;
  const canvas = chart.canvas;
  label.style.left = `${Math.round(canvas.offsetLeft + bar.x - label.offsetWidth / 2)}px`;
  label.style.top = `${Math.round(canvas.offsetTop + bar.y - 8 - label.offsetHeight)}px`;
}

/**
 * A bar chart with a "Peak" text above one bar (Filament's peak-hours chart). `config` is the page's bar chart,
 * `peakIndex` the bar to mark (the API's `peak_index`; -1 marks none) and `label` the translated "Peak".
 * The label is an HTML overlay positioned from an `afterDatasetsDraw` plugin, not canvas text, so it follows
 * resizes and theme redraws and reads left to right in RTL. Fill the parent: wrap it in a `ChartSlot`.
 */
export function PeakBarChart({ config, peakIndex, label, lazy = true }: { config: ChartConfiguration; peakIndex: number; label: string; lazy?: boolean }) {
  const labelRef = useRef<HTMLSpanElement>(null);

  const withLabel = useMemo<ChartConfiguration>(() => {
    const plugin: Plugin = {
      id: 'peakLabel',
      afterDatasetsDraw: (chart) => placePeakLabel(labelRef.current, chart, peakIndex),
      beforeDestroy: () => {
        if (labelRef.current !== null) {
          labelRef.current.hidden = true;
        }
      },
    };

    return { ...config, plugins: [...(config.plugins ?? []), plugin] };
  }, [config, peakIndex]);

  return (
    <div className="relative size-full touch-pan-y">
      <ChartJs config={withLabel} lazy={lazy} className="block size-full" />
      <span ref={labelRef} dir="ltr" hidden aria-hidden="true" className="pointer-events-none absolute z-[1] text-[11px] leading-none font-semibold whitespace-nowrap text-(--chart-peak-label) [writing-mode:horizontal-tb]">
        {label}
      </span>
    </div>
  );
}
