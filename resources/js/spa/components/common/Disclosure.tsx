import type { ReactNode } from 'react';

/** A native details/summary for technical detail nobody needs by default. The summary's hit area grows to 44px without taller rows. */
export function Disclosure({ summary, children }: { summary: ReactNode; children?: ReactNode }) {
  return (
    <details>
      <summary className="relative cursor-pointer after:absolute after:inset-x-0 after:-inset-y-3 after:content-['']">{summary}</summary>
      {children}
    </details>
  );
}
