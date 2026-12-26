import type { ReactNode } from 'react';

/**
 * Search, filters, and actions on one row. Each slot is optional.
 * The row aligns on the bottom edge, so a filter with a label above it lines up with the search box.
 * `compact` tightens the gaps for a dense row (a card header, a drawer).
 * A second search box among the filters (e.g. "therapist") is capped like the main one, so it shares the row
 * instead of stretching onto a line of its own.
 */
export function Toolbar({ search, filters, actions, compact = false, stretch = false, searchWide = false, align = 'end' }: { search?: ReactNode; filters?: ReactNode; actions?: ReactNode; compact?: boolean; stretch?: boolean; searchWide?: boolean; /** `end` lines filters up with labelled controls; `center` for a single-height search row (notifications). */ align?: 'end' | 'center' }) {
  const searchWidth = stretch ? 'sm:flex-[1.5_1_15rem]' : searchWide ? 'sm:w-[min(32rem,38vw)]' : 'sm:w-72';
  const filterWidth = stretch ? 'sm:contents' : '';
  const cross = align === 'center' ? 'items-center' : 'items-end';
  return (
    <div className={`flex flex-wrap ${cross} ${compact ? 'gap-2' : 'gap-3'}`}>
      {search !== undefined && search !== null ? <div className={`w-full min-w-0 ${searchWidth}`}>{search}</div> : null}
      {filters !== undefined && filters !== null ? <div className={`flex min-w-0 flex-wrap ${filterWidth} ${cross} gap-2 [&>[data-slot=input-group]]:w-full sm:[&>[data-slot=input-group]]:w-64`}>{filters}</div> : null}
      {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2 sm:ms-auto">{actions}</div> : null}
    </div>
  );
}
