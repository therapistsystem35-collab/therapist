import type { ReactNode } from 'react';
import { Icon, type IconComponent } from './icons';

/** An icon and a short muted fact (duration, location, case). */
export function MetaItem({ icon, children }: { icon: IconComponent; children?: ReactNode }) {
  return (
    <span className="inline-flex items-center gap-1 text-control text-muted-foreground">
      <Icon icon={icon} />
      {children}
    </span>
  );
}
