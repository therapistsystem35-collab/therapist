import type { ReactNode } from 'react';

export interface PageHeaderProps {
  title?: ReactNode;
  /** Replaces `title` inside the heading when the heading is not plain text. */
  heading?: ReactNode;
  subtitle?: ReactNode;
  leading?: ReactNode;
  meta?: ReactNode;
  actions?: ReactNode;
  breadcrumb?: ReactNode;
}

/** Page title row. Title, subtitle, actions, and an optional breadcrumb. */
export function PageHeader({ title = '', heading, subtitle, leading, meta, actions, breadcrumb }: PageHeaderProps) {
  const hasSubtitle = subtitle !== undefined && subtitle !== null && subtitle !== '';

  return (
    <header className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex min-w-0 items-start gap-3">
        {leading !== undefined && <div className="shrink-0">{leading}</div>}
        <div className="min-w-0">
          {breadcrumb !== undefined && <div className="mb-1">{breadcrumb}</div>}
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="text-page-title font-semibold text-foreground">{heading !== undefined ? heading : title}</h1>
            {meta !== undefined && <div className="flex flex-wrap items-center gap-2">{meta}</div>}
          </div>
          {hasSubtitle && <p className="mt-1 text-sm text-muted-foreground">{subtitle}</p>}
        </div>
      </div>
      {actions !== undefined && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </header>
  );
}
