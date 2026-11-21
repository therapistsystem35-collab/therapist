import type { ReactNode } from 'react';

/**
 * Page column. Every portal page renders inside this. `fill` (lg and up) tightens the gap to 10px for a page that stretches to the window height.
 * `srTitle` gives a page with no visible header its level-one heading for screen readers.
 */
export function Page({ children, fill = false, srTitle }: { children?: ReactNode; fill?: boolean; srTitle?: string }) {
  return (
    <div className={`flex min-w-0 flex-1 flex-col gap-6${fill ? ' lg:gap-2.5' : ''}`}>
      {srTitle ? <h1 className="sr-only">{srTitle}</h1> : null}
      {children}
    </div>
  );
}
