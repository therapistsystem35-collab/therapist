import type { ReactNode } from 'react';

/** Page column. Every portal page renders inside this. */
export function Page({ children }: { children?: ReactNode }) {
  return <div className="flex min-w-0 flex-1 flex-col gap-6">{children}</div>;
}
