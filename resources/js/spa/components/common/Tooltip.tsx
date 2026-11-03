import type { ReactNode } from 'react';

type Side = 'top' | 'right' | 'bottom' | 'left';

const SIDE: Record<Side, string> = {
  right: 'left-full top-1/2 ml-2 -translate-y-1/2',
  left: 'right-full top-1/2 mr-2 -translate-y-1/2',
  bottom: 'left-1/2 top-full mt-2 -translate-x-1/2',
  top: 'left-1/2 bottom-full mb-2 -translate-x-1/2',
};

/** Tooltip. Shown on hover and keyboard focus. */
export function Tooltip({ label, side = 'top', children }: { label: string; side?: Side; children: ReactNode }) {
  return (
    <span className="group relative inline-flex">
      {children}
      <span
        role="tooltip"
        className={`pointer-events-none absolute z-50 hidden w-fit whitespace-nowrap rounded-control bg-primary px-3 py-1.5 text-label text-primary-foreground group-hover:block group-focus-within:block ${SIDE[side]}`}
      >
        {label}
      </span>
    </span>
  );
}
