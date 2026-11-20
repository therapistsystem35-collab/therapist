import type { ReactNode } from 'react';
import { Card as UiCard } from '@/components/ui/card';
import { Skeleton as UiSkeleton } from '@/components/ui/skeleton';

/**
 * KPI tile and the grid that holds it, on shadcn's Card and Skeleton.
 * Props: label, value, delta, hint, tone, icon, loading, accent, variant.
 * `delta` is a change value and takes the tone's color; `hint` is a muted caption ("All therapists on the platform").
 * `variant="split"` is a tile with icon + label on one row, large value, then a footer under a rule.
 * `variant="plain"` is the physio dashboard tile: uppercase label with a soft accent icon square, a bold tabular
 * value and the muted caption directly under it (no rule, no marks). Inside `<StatGrid variant="strip">` it turns
 * into one cell of a bordered three-column strip on phones (icon hidden, smaller value, a start-side divider between cells).
 * `variant="insight"` is the Analytics page card: a 38px tinted icon tile at the start (`iconTone`), a 13px label (it may hold an
 * `InfoTip`), a 24px value and a trend line coloured by `tone` (`delta`).
 * `variant="finance"` is the Income Statement card: a start accent bar and a bordered 44px icon tile in the `tone`, an uppercase
 * label, a large value (`valueTone` colours it) and a muted `hint`; it lifts on hover.
 * The loading state is the one stat placeholder, so a tile keeps its frame and size when the data arrives.
 */
export type StatTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

export type StatVariant = 'default' | 'split' | 'plain' | 'insight' | 'finance';

/** The leading icon tile of the `insight` variant (Filament's analytics stat icons). */
export type StatIconTone = 'primary' | 'success' | 'warning';

/** The value colour of the `finance` variant: the net profit is green, or red on a loss. */
export type StatValueTone = 'default' | 'success' | 'danger';

const INSIGHT_ICON: Record<StatIconTone, string> = {
  primary: 'bg-primary-soft text-primary-ink',
  success: 'bg-status-success text-status-success-foreground',
  warning: 'bg-status-warning text-status-warning-foreground',
};

const INSIGHT_DELTA: Record<StatTone, string> = {
  neutral: 'text-muted-foreground',
  primary: 'text-primary-ink',
  success: 'text-status-success-foreground',
  warning: 'text-status-warning-foreground',
  danger: 'text-status-danger-foreground',
};

/** `finance`: the start accent bar, and the bordered icon tile, per tone. */
const FINANCE_BAR: Record<StatTone, string> = {
  neutral: 'bg-border',
  primary: 'bg-primary',
  success: 'bg-status-success-dot',
  warning: 'bg-status-warning-dot',
  danger: 'bg-destructive',
};

const FINANCE_TILE: Record<StatTone, string> = {
  neutral: 'border-border bg-muted text-muted-foreground',
  primary: 'border-primary/28 bg-primary/12 text-primary-ink',
  success: 'border-status-success-dot/28 bg-status-success text-status-success-foreground',
  warning: 'border-status-warning-dot/28 bg-status-warning text-status-warning-foreground',
  danger: 'border-destructive/22 bg-destructive/10 text-destructive',
};

const FINANCE_VALUE: Record<StatValueTone, string> = {
  default: 'text-foreground',
  success: 'text-status-success-foreground',
  danger: 'text-destructive',
};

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
  /** `split`: icon beside the label, large value, footer under a divider. `plain`: caption under the value, no footer (physio dashboard KPIs). */
  variant?: StatVariant;
  /** `insight` only: the tint of the icon tile. */
  iconTone?: StatIconTone;
  /** `finance` only: the colour of the value. */
  valueTone?: StatValueTone;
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
  iconTone = 'primary',
  valueTone = 'default',
  children,
}: StatCardProps) {
  const showDelta = delta !== undefined && delta !== null && delta !== '';
  const showHint = hint !== undefined && hint !== null && hint !== '';
  const showFooter = showDelta || showHint;
  const split = variant === 'split';
  const hasIcon = icon !== undefined && icon !== null;

  if (variant === 'insight') {
    return (
      <UiCard className="flex-row items-start gap-3 p-4 shadow-card" aria-busy={loading ? true : undefined}>
        {loading ? (
          <>
            <span className="sr-only">{label}</span>
            {hasIcon ? <UiSkeleton className="size-[38px] shrink-0 rounded-sm" /> : null}
            <div className="grid min-w-0 flex-1 gap-2" aria-hidden="true">
              <UiSkeleton className="h-3 w-24" />
              <UiSkeleton className="h-7 w-16" />
              {showDelta ? <UiSkeleton className="h-3 w-12" /> : null}
            </div>
          </>
        ) : (
          <>
            {hasIcon ? (
              <span className={`inline-flex size-[38px] shrink-0 items-center justify-center rounded-sm [&_svg:not([class*='size-'])]:size-5 ${INSIGHT_ICON[iconTone]}`} aria-hidden="true">
                {icon}
              </span>
            ) : null}
            <div className="min-w-0">
              <p className="m-0 mb-0.5 flex items-center gap-1 text-[13px] text-muted-foreground">{label}</p>
              <p className="m-0 text-2xl leading-tight font-semibold text-foreground tabular-nums">{value}</p>
              {showDelta ? <p className={`m-0 mt-1 text-xs font-medium ${INSIGHT_DELTA[tone]}`}>{delta}</p> : null}
              {showHint ? <p className="m-0 mt-1 text-xs text-muted-foreground">{hint}</p> : null}
            </div>
          </>
        )}
      </UiCard>
    );
  }

  if (variant === 'finance') {
    return (
      <UiCard
        className="relative flex-row items-start gap-4 overflow-hidden rounded-[14px] px-[1.35rem] py-5 shadow-card transition-[border-color,box-shadow,transform] duration-200 hover:-translate-y-px hover:shadow-md motion-reduce:transition-none motion-reduce:hover:translate-y-0 max-lg:gap-3 max-lg:rounded-[10px] max-lg:p-4"
        aria-busy={loading ? true : undefined}
      >
        <span aria-hidden="true" className={`absolute inset-y-0 start-0 w-[3px] ${FINANCE_BAR[tone]}`} />
        {loading ? (
          <>
            <span className="sr-only">{label}</span>
            {hasIcon ? <UiSkeleton className="size-11 shrink-0 rounded-lg" /> : null}
            <div className="grid min-w-0 flex-1 gap-2" aria-hidden="true">
              <UiSkeleton className="h-3 w-24" />
              <UiSkeleton className="h-7 w-28" />
            </div>
          </>
        ) : (
          <>
            {hasIcon ? (
              <span className={`inline-flex size-11 shrink-0 items-center justify-center rounded-lg border max-[399px]:size-[38px] [&_svg:not([class*='size-'])]:size-[1.35rem] ${FINANCE_TILE[tone]}`} aria-hidden="true">
                {icon}
              </span>
            ) : null}
            <div className="min-w-0">
              <p className="m-0 mb-1.5 text-[0.72rem] font-semibold uppercase tracking-[0.08em] text-muted-foreground">{label}</p>
              <p className={`m-0 mb-0.5 text-[1.65rem] leading-[1.15] font-bold tracking-[-0.02em] tabular-nums max-lg:text-[1.375rem] max-[399px]:text-lg ${FINANCE_VALUE[valueTone]}`}>{value}</p>
              {showHint ? <p className="m-0 text-xs font-medium text-muted-foreground">{hint}</p> : null}
            </div>
          </>
        )}
      </UiCard>
    );
  }

  if (variant === 'plain') {
    return (
      <UiCard
        className="gap-1.5 px-5 py-4 shadow-card transition-[border-color,box-shadow] duration-200 hover:border-primary/40 hover:shadow-md motion-reduce:transition-none max-md:min-w-0 max-md:gap-1.5 max-md:rounded-none max-md:border-y-0 max-md:border-e-0 max-md:px-2 max-md:py-3 max-md:shadow-none max-md:first:border-s-0 max-md:hover:border-border max-md:hover:shadow-none"
        aria-busy={loading ? true : undefined}
      >
        {loading ? (
          <>
            <span className="sr-only">{label}</span>
            <div className="grid gap-2" aria-hidden="true">
              <div className="flex items-start justify-between gap-3">
                <UiSkeleton className="h-3 w-28" />
                {hasIcon ? <UiSkeleton className="size-8 shrink-0 rounded-md max-md:hidden" /> : null}
              </div>
              <UiSkeleton className="h-8 w-20" />
              {showFooter ? <UiSkeleton className="h-3 w-24" /> : null}
            </div>
          </>
        ) : (
          <>
            <div className="flex items-start justify-between gap-3 max-md:min-h-[34px]">
              <p className="m-0 text-xs font-medium uppercase leading-snug tracking-[0.06em] text-muted-foreground max-md:tracking-normal max-md:normal-case max-md:[overflow-wrap:anywhere]">{label}</p>
              {hasIcon ? (
                <span className="inline-flex shrink-0 items-center justify-center rounded-md bg-primary/12 p-2 text-primary-ink max-md:hidden [&_svg:not([class*='size-'])]:size-4" aria-hidden="true">
                  {icon}
                </span>
              ) : null}
            </div>
            <p className="mt-0.5 text-[clamp(1.5rem,2.5vw,1.875rem)] font-bold leading-tight tracking-[-0.02em] tabular-nums text-foreground max-md:text-[22px] max-md:[overflow-wrap:anywhere]">{value}</p>
            {showDelta ? <p className={`text-sm font-medium ${DELTA_TONE[tone]}`}>{delta}</p> : null}
            {showHint ? <p className="text-[0.8rem] text-muted-foreground max-md:text-xs">{hint}</p> : null}
          </>
        )}
        {!loading && children !== undefined && children !== null && children !== false ? <div className="mt-2 grid gap-2">{children}</div> : null}
      </UiCard>
    );
  }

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

/**
 * Responsive row of StatCards. The grid owns the columns.
 * `strip`: three equal columns; on phones (below md) the cards merge into one bordered strip with dividers
 * (pair it with `<StatCard variant="plain">`).
 */
export function StatGrid({ children, variant = 'default' }: { children?: ReactNode; variant?: 'default' | 'strip' }) {
  if (variant === 'strip') {
    return (
      <div className="grid grid-cols-3 gap-3 max-md:gap-0 max-md:overflow-hidden max-md:rounded-lg max-md:border max-md:border-border max-md:bg-card">
        {children}
      </div>
    );
  }

  return <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4">{children}</div>;
}
