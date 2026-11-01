import type { ReactNode } from 'react';

/** Vertical rhythm. Gap is a token step. */
export function Stack({ gap = '4', children }: { gap?: '2' | '3' | '4' | '6'; children?: ReactNode }) {
  return <div className={`tl-stack tl-stack--${gap}`}>{children}</div>;
}

/**
 * Two columns from the `4` spacing step, one column below 639px.
 * A child Field with `full` spans both columns.
 */
export function Grid({ children }: { children?: ReactNode }) {
  return <div className="tm-grid">{children}</div>;
}

/** A wrapping row of actions. The row owns the gap. */
export function Cluster({ children }: { children?: ReactNode }) {
  return <div className="tl-cluster">{children}</div>;
}
