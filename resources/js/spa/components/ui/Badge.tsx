import type { ReactNode } from 'react';

/** Status pills from the case header, and the patient page-header badge. */
export type BadgeTone = 'neutral' | 'success' | 'warning' | 'danger';

const TONE: Record<BadgeTone, string> = {
  neutral: 'admin-page-header__badge admin-page-header__badge--muted',
  success: 'admin-page-header__badge admin-page-header__badge--success',
  warning: 'pcd-badge pcd-badge--status-hold',
  danger: 'pcd-badge pcd-badge--status-closed',
};

/** Status pill. Tone is the only color choice. */
export function Badge({ tone = 'neutral', children }: { tone?: BadgeTone; children?: ReactNode }) {
  return <span className={TONE[tone]}>{children}</span>;
}
