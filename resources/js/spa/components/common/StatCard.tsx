import type { ReactNode } from 'react';
import { Card as UiCard } from '@/components/ui/card';
import { Skeleton as UiSkeleton } from '@/components/ui/skeleton';

/**
 * KPI tile and the grid that holds it, on shadcn's Card and Skeleton.
 * Props: label, value, delta, tone, icon, loading.
 * The loading state is the one stat placeholder (StatCardSkeleton renders it too),
 * so a tile keeps its frame and size when the data arrives.
 */
export type StatTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

const ICON_TONE: Record<StatTone, string> = {
  neutral: 'bg-border text-inherit',
  primary: 'bg-primary/10 text-primary',
  success: 'bg-success/10 text-success',
  warning: 'bg-warning/10 text-warning',
  danger: 'bg-destructive/10 text-destructive',
};

const DELTA_TONE: Record<StatTone, string> = {
  neutral: 'text-muted-foreground',
  primary: 'text-primary',
  success: 'text-success',
  warning: 'text-warning',
  danger: 'text-destructive',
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
    <UiCard className="gap-0 p-4" aria-busy={loading ? true : undefined}>
      {loading ? (
        <>
          <span className="sr-only">{label}</span>
          <div className="flex items-start justify-between gap-3" aria-hidden="true">
            <div className="grid min-w-0 flex-1 gap-2">
              <UiSkeleton className="h-3 w-24" />
              <UiSkeleton className="h-8 w-20" />
              <UiSkeleton className="h-3 w-16" />
            </div>
            {icon !== undefined && icon !== null ? <UiSkeleton className="size-10 shrink-0 rounded-md" /> : null}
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
            <span className={`inline-flex size-10 shrink-0 items-center justify-center rounded-md [&_svg:not([class*='size-'])]:size-5 ${ICON_TONE[tone]}`} aria-hidden="true">
              {icon}
            </span>
          ) : null}
        </div>
      )}
    </UiCard>
  );
}

/** Responsive row of StatCards. The grid owns the columns. */
export function StatGrid({ children }: { children?: ReactNode }) {
  return <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4">{children}</div>;
}
