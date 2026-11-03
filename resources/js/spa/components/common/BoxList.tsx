import type { ReactNode } from 'react';

/** A short list of separate bordered rows (exercises, templates, assessments). */
export function BoxList({ children }: { children?: ReactNode }) {
  return <ul className="flex flex-col gap-2">{children}</ul>;
}

/** One bordered row. A trailing node (badge, action) sits on the right. */
export function BoxRow({ children, trailing }: { children?: ReactNode; trailing?: ReactNode }) {
  return (
    <li className="flex items-center justify-between gap-2 rounded-control border border-border px-3 py-2 text-control text-foreground">
      <span className="min-w-0">{children}</span>
      {trailing}
    </li>
  );
}
