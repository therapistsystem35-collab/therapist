/**
 * TableOverlay — React port of resources/views/components/loading/table-overlay.blade.php.
 * Loading case "Filter / search / paginate": a progress bar + dim layer over the table while refetching.
 * Pass React Query's `isFetching` (not `isLoading`) so it shows on filter changes too.
 *
 *   div.tl-loading-table-bar > div.tl-loading-table-bar__inner  +  div.tl-loading-table-dim
 */
export function TableOverlay({ show }: { show: boolean }) {
  if (!show) {
    return null;
  }

  return (
    <>
      <div className="tl-loading-table-bar" aria-hidden="true">
        <div className="tl-loading-table-bar__inner" />
      </div>
      <div className="tl-loading-table-dim" aria-hidden="true" />
    </>
  );
}
