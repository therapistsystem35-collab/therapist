import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { cssVar } from '@/lib/theme/cssVar';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';

/**
 * The Case completion ring (Filament's conic-gradient ring): a 178px doughnut filled to `value` percent in the volume
 * colour over the completion track, with a big `label` ("62.5%") and a `caption` ("Completion rate") in the middle.
 * A Chart.js doughnut, so it needs neither inline style nor hand-drawn SVG. The colours come from `--chart-volume` and
 * `--chart-completion-track` and are re-read on a theme switch.
 */
export function ProgressRing({ value, label, caption }: { value: number; label: ReactNode; caption: ReactNode }) {
  const box = useRef<HTMLDivElement>(null);
  const theme = useDocumentTheme();
  const [colors, setColors] = useState<{ fill: string; track: string } | null>(null);
  const percent = Math.max(0, Math.min(100, Number.isFinite(value) ? value : 0));

  useEffect(() => {
    setColors({ fill: cssVar('--chart-volume', box.current), track: cssVar('--chart-completion-track', box.current) });
  }, [theme]);

  const config = useMemo<ChartConfiguration | null>(() => {
    if (colors === null) {
      return null;
    }

    return {
      type: 'doughnut',
      data: { datasets: [{ data: [percent, 100 - percent], backgroundColor: [colors.fill, colors.track], borderWidth: 0 }] },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        animation: false,
        events: [],
        plugins: { legend: { display: false }, tooltip: { enabled: false }, title: { display: false } },
      },
    };
  }, [colors, percent]);

  return (
    <div ref={box} className="relative aspect-square w-full max-w-[178px]">
      {config !== null ? <ChartJs config={config} aria-hidden="true" className="block size-full" /> : null}
      <div className="absolute inset-0 grid place-content-center p-[26px] text-center">
        <p className="m-0 text-4xl leading-[1.1] font-semibold tracking-[-0.02em] text-(--chart-volume) tabular-nums">{label}</p>
        <p className="m-0 mt-1 text-[13px] font-medium text-muted-foreground">{caption}</p>
      </div>
    </div>
  );
}
