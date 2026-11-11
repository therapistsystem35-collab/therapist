import type { ReactNode } from 'react';
import { Card as UiCard } from '@/components/ui/card';
import { Skeleton as UiSkeleton } from '@/components/ui/skeleton';

/**
 * KPI tile and the grid that holds it, on shadcn's Card and Skeleton.
 * Props: label, value, delta, hint, tone, icon, loading, accent, variant.
 * `delta` is a change value and takes the tone's color; `hint` is a muted caption ("All therapists on the platform").
 * `variant="split"` is the dashboard tile: icon + label on one row, large value, then a footer under a rule.
 * The loading state is the one stat placeholder, so a tile keeps its frame and size when the data arrives.
 */
export type StatTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

export type StatVariant = 'default' | 'split';

const ICON_TONE: Record<StatTone, string> = {
  neutral: 'bg-border text-inherit',
  primary: 'bg-primary/10 text-primary',
  success: 'bg-success/10 text-success',
  warning: 'bg-warning/10 text-warning',
  danger: 'bg-destructive/10 text-destructive',
};

const ACCENT_TONE: Record<StatTone, string> = {
  neutral: 'border-s-border',
  primary: 'border-s-primary',
  success: 'border-s-success',
  warning: 'border-s-warning',
  danger: 'border-s-destructive',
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
  hint?: ReactNode;
  tone?: StatTone;
  icon?: ReactNode;
  loading?: boolean;
  /** Draws a thick start-side border in the tone's color. */
  accent?: boolean;
  /** `split`: icon beside the label, large value, footer under a divider (physio dashboard KPIs). */
  variant?: StatVariant;
  /** Extra content inside the card under the numbers (a sparkline, a badge). */
  children?: ReactNode;
}

function FooterMark() {
  return <span className="size-1.5 shrink-0 rounded-full border border-dashed border-border" aria-hidden="true" />;
}

export function StatCard({
  label,
  value,
  delta,
  hint,
  tone = 'neutral',
  icon,
  loading = false,
  accent = false,
  variant = 'default',
  children,
}: StatCardProps) {
  const showDelta = delta !== undefined && delta !== null && delta !== '';
  const showHint = hint !== undefined && hint !== null && hint !== '';
  const showFooter = showDelta || showHint;
  const split = variant === 'split';

  if (split) {
    return (
      <UiCard className="gap-0 overflow-hidden py-0 shadow-card" aria-busy={loading ? true : undefined}>
        {loading ? (
          <>
            <span className="sr-only">{label}</span>
            <div className="grid gap-3 p-4" aria-hidden="true">
              <div className="flex items-center gap-3">
                {icon !== undefined && icon !== null ? <UiSkeleton className="size-9 shrink-0 rounded-md" /> : null}
                <UiSkeleton className="h-3 w-28" />
              </div>
              <UiSkeleton className="h-9 w-24" />
            </div>
            {showFooter ? (
              <div className="border-t border-border px-4 py-3" aria-hidden="true">
                <UiSkeleton className="h-3 w-32" />
              </div>
            ) : null}
          </>
        ) : (
          <>
            <div className="grid gap-3 p-4">
              <div className="flex items-center gap-3">
                {icon !== undefined && icon !== null ? (
                  <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-md border border-border bg-card text-foreground shadow-card [&_svg:not([class*='size-'])]:size-4" aria-hidden="true">
                    {icon}
                  </span>
                ) : null}
                <p className="min-w-0 truncate text-label text-muted-foreground">{label}</p>
              </div>
              <p className="text-3xl font-semibold tracking-tight">{value}</p>
            </div>
            {showFooter ? (
              <div className="flex items-center gap-2 border-t border-border px-4 py-3">
                <FooterMark />
                <p className="min-w-0 flex-1 truncate text-sm">
                  {showDelta ? <span className={`font-medium ${DELTA_TONE[tone]}`}>{delta}</span> : null}
                  {showDelta && showHint ? ' ' : null}
                  {showHint ? <span className="text-muted-foreground">{hint}</span> : null}
                </p>
                <FooterMark />
              </div>
            ) : null}
          </>
        )}
        {!loading && children !== undefined && children !== null && children !== false ? <div className="grid gap-2 border-t border-border p-4">{children}</div> : null}
      </UiCard>
    );
  }

  return (
    <UiCard className={accent ? `gap-0 border-s-4 p-4 ${ACCENT_TONE[tone]}` : 'gap-0 p-4'} aria-busy={loading ? true : undefined}>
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
            {showHint ? <p className="text-xs text-muted-foreground">{hint}</p> : null}
          </div>
          {icon !== undefined && icon !== null ? (
            <span className={`inline-flex size-10 shrink-0 items-center justify-center rounded-md [&_svg:not([class*='size-'])]:size-5 ${ICON_TONE[tone]}`} aria-hidden="true">
              {icon}
            </span>
          ) : null}
        </div>
      )}
      {!loading && children !== undefined && children !== null && children !== false ? <div className="mt-3 grid gap-2">{children}</div> : null}
    </UiCard>
  );
}

/** Responsive row of StatCards. The grid owns the columns. */
export function StatGrid({ children }: { children?: ReactNode }) {
  return <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4">{children}</div>;
}
