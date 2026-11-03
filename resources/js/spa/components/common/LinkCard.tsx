import type { ReactNode } from 'react';
import { PanelLink } from '@/lib/navigation/PanelLink';

/** A small bordered card that is one link (record folders). */
export function LinkCard({ to, title, badge, description }: { to: string; title: ReactNode; badge?: ReactNode; description?: ReactNode }) {
  return (
    <PanelLink to={to} className="flex flex-col gap-1 rounded-card border border-border bg-surface p-3 hover:border-primary">
      <span className="flex items-center justify-between gap-2">
        <span className="font-medium text-foreground">{title}</span>
        {badge}
      </span>
      {description !== undefined && description !== null && description !== '' ? <span className="text-label text-muted-foreground">{description}</span> : null}
    </PanelLink>
  );
}
