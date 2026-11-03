import type { ReactNode } from 'react';

/** Search, filters, and actions on one row. Each slot is optional. */
export function Toolbar({ search, filters, actions }: { search?: ReactNode; filters?: ReactNode; actions?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center gap-3">
      {search !== undefined && search !== null ? <div className="w-full min-w-0 sm:w-72">{search}</div> : null}
      {filters !== undefined && filters !== null ? <div className="flex min-w-0 flex-wrap items-center gap-2">{filters}</div> : null}
      {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2 sm:ms-auto">{actions}</div> : null}
    </div>
  );
}
