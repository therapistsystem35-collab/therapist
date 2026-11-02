import type { ReactNode } from 'react';

/** A tinted square that holds one icon (template kind, stat kind). */
export function IconTile({ children }: { children: ReactNode }) {
  return (
    <span className="flex size-10 shrink-0 items-center justify-center rounded-control bg-[color-mix(in_srgb,var(--color-primary)_12%,var(--color-surface))] text-primary">
      {children}
    </span>
  );
}
