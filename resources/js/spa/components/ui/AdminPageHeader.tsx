import type { ReactNode } from 'react';
import { cn } from '../../lib/cn';

/**
 * AdminPageHeader — React port of resources/views/components/ui/admin-page-header.blade.php
 * (used on Admin AND Physio/Patient pages despite the name).
 *
 *   header.admin-page-header
 *     div.admin-page-header__main
 *       [leading] div.admin-page-header__leading
 *       div.admin-page-header__copy
 *         div.admin-page-header__title-row > h1.admin-page-header__title (heading || title) + [meta] div.admin-page-header__meta
 *         [subtitle] p.admin-page-header__subtitle
 *     [actions] div.admin-page-header__actions
 *
 * Meta badges use span.admin-page-header__badge[--success|--muted].
 */
export interface AdminPageHeaderProps {
  title?: ReactNode;
  /** Blade `<x-slot:heading>` — replaces `title` inside the h1. */
  heading?: ReactNode;
  subtitle?: ReactNode;
  leading?: ReactNode;
  meta?: ReactNode;
  actions?: ReactNode;
  className?: string;
}

export function AdminPageHeader({ title = '', heading, subtitle, leading, meta, actions, className }: AdminPageHeaderProps) {
  const hasSubtitle = subtitle !== undefined && subtitle !== null && subtitle !== '';

  return (
    <header className={cn('admin-page-header', className)}>
      <div className="admin-page-header__main">
        {leading !== undefined && <div className="admin-page-header__leading">{leading}</div>}
        <div className="admin-page-header__copy">
          <div className="admin-page-header__title-row">
            <h1 className="admin-page-header__title">{heading !== undefined ? heading : title}</h1>
            {meta !== undefined && <div className="admin-page-header__meta">{meta}</div>}
          </div>
          {hasSubtitle && <p className="admin-page-header__subtitle">{subtitle}</p>}
        </div>
      </div>
      {actions !== undefined && <div className="admin-page-header__actions">{actions}</div>}
    </header>
  );
}
