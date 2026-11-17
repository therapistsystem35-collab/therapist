import type { ReactNode } from 'react';

/**
 * The plain page title of a physio patient record sub-page (Filament .si-title on Subjective Info: 22px, medium,
 * 20px above the next block counting the parent Stack's 16px gap). No subtitle line.
 */
export function RecordTitle({ children }: { children: ReactNode }) {
  return <h1 className="m-0 mb-1 text-[22px] font-medium text-foreground">{children}</h1>;
}
