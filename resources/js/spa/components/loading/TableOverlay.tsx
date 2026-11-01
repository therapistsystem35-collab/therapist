/** Dims the nearest relative parent and shows a sliding bar while a table refetches. */
export function TableOverlay({ show }: { show: boolean }) {
  if (!show) {
    return null;
  }

  return (
    <>
      <div className="absolute inset-x-0 top-0 z-10 h-0.5 overflow-hidden rounded-full bg-[color-mix(in_srgb,var(--color-primary)_25%,var(--color-surface))]" aria-hidden="true">
        <div className="h-full w-2/5 animate-[loading-table-slide_1s_ease-in-out_infinite] rounded-full bg-primary" />
      </div>
      <div className="pointer-events-none absolute inset-0 z-[5] bg-surface/45" aria-hidden="true" />
    </>
  );
}
