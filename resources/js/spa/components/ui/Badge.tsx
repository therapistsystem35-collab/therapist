import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '../../lib/cn';

/** Status pills from the case header, and the patient page-header badge. */
export type BadgeTone = 'active' | 'hold' | 'closed' | 'info' | 'severe' | 'moderate' | 'mild' | 'header' | 'header-success' | 'header-muted';

const TONE: Record<BadgeTone, string> = {
  active: 'pcd-badge pcd-badge--status-active',
  hold: 'pcd-badge pcd-badge--status-hold',
  closed: 'pcd-badge pcd-badge--status-closed',
  info: 'pcd-badge pcd-badge--body',
  severe: 'pcd-badge pcd-badge--sev-severe',
  moderate: 'pcd-badge pcd-badge--sev-moderate',
  mild: 'pcd-badge pcd-badge--sev-mild',
  header: 'admin-page-header__badge',
  'header-success': 'admin-page-header__badge admin-page-header__badge--success',
  'header-muted': 'admin-page-header__badge admin-page-header__badge--muted',
};

/** Badge — existing status and page-header pills. No new colors. */
export function Badge({ tone = 'active', className, children, ...rest }: HTMLAttributes<HTMLSpanElement> & { tone?: BadgeTone; children?: ReactNode }) {
  return (
    <span className={cn(TONE[tone], className)} {...rest}>
      {children}
    </span>
  );
}
