import type { ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';

export interface PageHeaderProps {
  title?: ReactNode;
  /** Replaces `title` inside the heading when the heading is not plain text. */
  heading?: ReactNode;
  subtitle?: ReactNode;
  leading?: ReactNode;
  meta?: ReactNode;
  actions?: ReactNode;
  breadcrumb?: ReactNode;
  /**
   * Keeps the heading for screen readers but does not draw it, for pages whose title already shows in the
   * top-bar breadcrumb. Actions stay in place.
   */
  hideTitle?: boolean;
  /** Names the subtitle for a screen reader when it is a line of totals ("Caseload summary"). */
  subtitleLabel?: string;
  /** The subtitle's numbers are not here yet: a placeholder bar shows in its place, never a zero. */
  subtitleLoading?: boolean;
}

/** Page title row. Title, subtitle, actions, and an optional breadcrumb. */
export function PageHeader({ title = '', heading, subtitle, leading, meta, actions, breadcrumb, hideTitle = false, subtitleLabel, subtitleLoading = false }: PageHeaderProps) {
  const hasSubtitle = subtitleLoading || (subtitle !== undefined && subtitle !== null && subtitle !== '');
  const subtitleA11y = subtitleLabel !== undefined ? { role: 'group' as const, 'aria-label': subtitleLabel } : {};

  return (
    <header className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex min-w-0 items-start gap-3">
        {leading !== undefined && <div className="shrink-0">{leading}</div>}
        <div className="min-w-0">
          {breadcrumb !== undefined && <div className="mb-1">{breadcrumb}</div>}
          <div className="flex flex-wrap items-center gap-2">
            <h1 className={hideTitle ? 'sr-only' : 'text-page-title font-semibold text-foreground'}>{heading !== undefined ? heading : title}</h1>
            {meta !== undefined && <div className="flex flex-wrap items-center gap-2">{meta}</div>}
          </div>
          {hasSubtitle &&
            (subtitleLoading ? (
              <div className="mt-1" aria-busy="true" {...subtitleA11y}>
                <Skeleton className="h-5 w-56" aria-hidden="true" />
              </div>
            ) : (
              // A string subtitle stays a <p>; a node (chips) goes in a <div> so block children stay valid.
              typeof subtitle === 'string' ? (
                <p className="mt-1 text-sm text-muted-foreground" {...subtitleA11y}>
                  {subtitle}
                </p>
              ) : (
                <div className="mt-1 text-sm text-muted-foreground" {...subtitleA11y}>
                  {subtitle}
                </div>
              )
            ))}
        </div>
      </div>
      {actions !== undefined && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </header>
  );
}
