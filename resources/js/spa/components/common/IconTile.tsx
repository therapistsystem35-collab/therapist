import type { ReactNode } from 'react';

/** A tinted square that holds one icon (template kind, stat kind). */
export function IconTile({ children }: { children: ReactNode }) {
  return (
    <span className="flex size-10 shrink-0 items-center justify-center rounded-md bg-primary/12 text-primary">
      {children}
    </span>
  );
}
