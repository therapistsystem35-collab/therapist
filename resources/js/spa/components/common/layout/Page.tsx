import type { ReactNode } from 'react';

/** Page column. Every portal page renders inside this. `fill` (lg and up) tightens the gap to 10px for a page that stretches to the window height. */
export function Page({ children, fill = false }: { children?: ReactNode; fill?: boolean }) {
  return <div className={`flex min-w-0 flex-1 flex-col gap-6${fill ? ' lg:gap-2.5' : ''}`}>{children}</div>;
}
