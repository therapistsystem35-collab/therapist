import type { ReactNode } from 'react';

/** Chart heights, swatches and heatmap cells. Chart tokens are spelled out so Tailwind generates them. */
const HEIGHT = { spark: 'h-9', sm: 'h-[150px]', md: 'h-[200px]', lg: 'h-[280px]', xl: 'h-80' } as const;
const HEAT = ['bg-(--chart-heat-0)', 'bg-(--chart-heat-1)', 'bg-(--chart-heat-2)', 'bg-(--chart-heat-3)', 'bg-(--chart-heat-4)', 'bg-(--chart-heat-5)'];
const COHORT = ['bg-(--chart-cohort-0)', 'bg-(--chart-cohort-1)', 'bg-(--chart-cohort-2)', 'bg-(--chart-cohort-3)', 'bg-(--chart-cohort-4)', 'bg-(--chart-cohort-5)'];
const SWATCH: Record<string, string> = {
  '--chart-teal': 'bg-(--chart-teal)',
  '--chart-teal-soft': 'bg-(--chart-teal-soft)',
  '--chart-teal-deep': 'bg-(--chart-teal-deep)',
  '--chart-slate': 'bg-(--chart-slate)',
  '--chart-slate-soft': 'bg-(--chart-slate-soft)',
  '--chart-amber': 'bg-(--chart-amber)',
  '--chart-amber-soft': 'bg-(--chart-amber-soft)',
  '--chart-danger': 'bg-(--chart-danger)',
};

export type ChartHeight = keyof typeof HEIGHT;

export function ChartFrame({ height = 'lg', children }: { height?: ChartHeight; children: ReactNode }) {
  return <div className={`w-full min-w-0 ${HEIGHT[height]}`}>{children}</div>;
}

export function ChartSwatch({ token }: { token: string }) {
  return <span aria-hidden="true" className={`size-2.5 rounded-xs ${SWATCH[token] ?? SWATCH['--chart-slate']}`} />;
}

export function HeatCell({ level, title }: { level: number; title: string }) {
  return <span title={title} className={`size-[18px] rounded-xs ${HEAT[level]}`} />;
}

export function HeatHourLabel({ children }: { children: ReactNode }) {
  return <span className="w-[18px] text-[10px]">{children}</span>;
}

export function HeatDayLabel({ children }: { children?: ReactNode }) {
  return <span className="w-10 text-[11px]">{children}</span>;
}

/** The fill of a paid-cohort table cell, level 0 to 5. */
export function cohortFill(level: number): string {
  return COHORT[level];
}
