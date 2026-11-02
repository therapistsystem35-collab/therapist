import type { ReactNode } from 'react';

/** A plain link inside text (tel:, mailto:, an outside page). */
export function InlineLink({ href, children }: { href: string; children?: ReactNode }) {
  return (
    <a className="text-primary underline-offset-2 hover:underline" href={href}>
      {children}
    </a>
  );
}
