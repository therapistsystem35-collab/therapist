import type { ReactNode } from 'react';
import { SettingsCard } from '@/components/common/SettingsCard';

/** One full-width card of the Booking tab; `id` is the anchor the page status links to. */
export function BookingCard({ id, title, tip, headerActions, children }: { id?: string; title: ReactNode; tip?: ReactNode; headerActions?: ReactNode; children?: ReactNode }) {
  return (
    <div id={id} className="scroll-mt-4">
      <SettingsCard layout="stacked" title={title} tip={tip} headerActions={headerActions}>
        {children}
      </SettingsCard>
    </div>
  );
}

/** A muted line (an empty list, a reason). */
export function BookingNote({ children }: { children?: ReactNode }) {
  return <p className="text-small leading-[1.45] text-muted-foreground">{children}</p>;
}

/** An inline error under a control. */
export function BookingError({ children }: { children?: ReactNode }) {
  return (
    <p role="alert" className="text-small text-destructive">
      {children}
    </p>
  );
}
