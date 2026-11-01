import { PaginationNumbered } from './PaginationNumbered';

/** Page control. The page passes the current page, the last page, and the change handler. */
export function Pagination({
  page,
  lastPage,
  onPage,
}: {
  page: number;
  lastPage: number;
  onPage: (page: number) => void;
}) {
  return (
    <PaginationNumbered
      total={lastPage}
      perPage={1}
      currentPage={page}
      lastPage={lastPage}
      onPage={onPage}
      showSummary={false}
    />
  );
}
