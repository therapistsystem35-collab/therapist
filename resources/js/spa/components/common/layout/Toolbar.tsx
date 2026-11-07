import type { ReactNode } from 'react';

/**
 * Search, filters, and actions on one row. Each slot is optional.
 * The row aligns on the bottom edge, so a filter with a label above it lines up with the search box.
 * `compact` tightens the gaps for a dense row (a card header, a drawer).
 */
export function Toolbar({ search, filters, actions, compact = false }: { search?: ReactNode; filters?: ReactNode; actions?: ReactNode; compact?: boolean }) {
  return (
    <div className={`flex flex-wrap items-end ${compact ? 'gap-2' : 'gap-3'}`}>
      {search !== undefined && search !== null ? <div className="w-full min-w-0 sm:w-72">{search}</div> : null}
      {filters !== undefined && filters !== null ? <div className="flex min-w-0 flex-wrap items-end gap-2">{filters}</div> : null}
      {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2 sm:ms-auto">{actions}</div> : null}
    </div>
  );
}
