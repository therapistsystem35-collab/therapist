import type { ReactNode } from 'react';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';

/** A part of a booking step that reloads in place (the times of a day): covered while it loads. */
export function BusySection({ busy, label, children }: { busy: boolean; label: string; children: ReactNode }) {
  return (
    <div className="relative" aria-busy={busy ? 'true' : undefined} data-times-slot>
      {children}
      <SectionOverlay show={busy} variant="skeleton" message={label} />
    </div>
  );
}
