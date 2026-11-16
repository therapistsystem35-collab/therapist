import type { ReactNode } from 'react';

const GAP = { '2': 'gap-2', '3': 'gap-3', '4': 'gap-4', '6': 'gap-6' } as const;

/** Vertical rhythm. Gap is a token step. */
export function Stack({ gap = '4', children }: { gap?: '2' | '3' | '4' | '6'; children?: ReactNode }) {
  return <div className={`flex flex-col ${GAP[gap]}`}>{children}</div>;
}

/**
 * Two columns (or three with `columns={3}`) from the `4` spacing step, one column below 640px.
 * A child Field with `full` spans both columns of the two-column grid.
 */
export function Grid({ columns = 2, children }: { columns?: 2 | 3; children?: ReactNode }) {
  return <div className={`grid grid-cols-1 gap-4 ${columns === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}>{children}</div>;
}

/** A wrapping row. The row owns the gap. */
export function Cluster({ children }: { children?: ReactNode }) {
  return <div className="flex flex-wrap items-center gap-2">{children}</div>;
}
