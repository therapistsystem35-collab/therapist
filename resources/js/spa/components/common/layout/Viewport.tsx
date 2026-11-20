import type { ReactNode } from 'react';

/**
 * Shows its children from 1024px up (`wide`) or only below it (`narrow`), without adding a box of its own
 * (`display: contents`). The content stays in the DOM either way; only the display changes. For a control that has a
 * phone twin, such as an inline form on a desktop and a button that opens the same form in a modal on a phone.
 */
export function Viewport({ only, children }: { only: 'wide' | 'narrow'; children: ReactNode }) {
  return <div className={only === 'wide' ? 'hidden lg:contents' : 'contents lg:hidden'}>{children}</div>;
}
