import type { ReactNode } from 'react';

/**
 * KPI tile and the grid that holds it.
 * Props: label, value, delta, tone, icon, loading.
 */
export type StatTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

const ICON_TONE: Record<StatTone, string> = {
  neutral: 'bg-border text-inherit',
  primary: 'bg-primary/10 text-primary',
  success: 'bg-success/10 text-success',
  warning: 'bg-warning/10 text-warning',
  danger: 'bg-danger/10 text-danger',
};

const DELTA_TONE: Record<StatTone, string> = {
  neutral: 'text-muted-foreground',
  primary: 'text-primary',
  success: 'text-success',
  warning: 'text-warning',
  danger: 'text-danger',
};

export interface StatCardProps {
  label: ReactNode;
  value: ReactNode;
  delta?: ReactNode;
  tone?: StatTone;
  icon?: ReactNode;
  loading?: boolean;
}

export function StatCard({ label, value, delta, tone = 'neutral', icon, loading = false }: StatCardProps) {
  const showDelta = delta !== undefined && delta !== null && delta !== '';

  return (
    <article className="rounded-card border border-border bg-surface p-4 shadow-card" aria-busy={loading ? true : undefined}>
      {loading ? (
        <>
          <span className="sr-only">{label}</span>
          <div className="grid gap-3" aria-hidden="true">
            <span className="block h-3 w-24 animate-pulse rounded bg-border" />
            <span className="block h-8 w-20 animate-pulse rounded bg-border" />
            <span className="block h-3 w-16 animate-pulse rounded bg-border" />
          </div>
        </>
      ) : (
        <div className="flex items-start justify-between gap-3">
          <div className="grid min-w-0 gap-1">
            <p className="text-label text-muted-foreground">{label}</p>
            <p className="text-2xl font-semibold tracking-tight">{value}</p>
            {showDelta ? <p className={`text-sm font-medium ${DELTA_TONE[tone]}`}>{delta}</p> : null}
          </div>
          {icon !== undefined && icon !== null ? (
            <span className={`inline-flex size-10 shrink-0 items-center justify-center rounded-control ${ICON_TONE[tone]}`} aria-hidden="true">
              {icon}
            </span>
          ) : null}
        </div>
      )}
    </article>
  );
}

/** Responsive row of StatCards. The grid owns the columns. */
export function StatGrid({ children }: { children?: ReactNode }) {
  return <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4">{children}</div>;
}
