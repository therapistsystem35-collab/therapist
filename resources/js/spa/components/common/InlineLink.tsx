import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

const VARIANT = {
  default: 'text-primary underline-offset-2 hover:underline',
  /** The record pages' value link (Filament .pp-info-link): accent, never underlined, deeper accent on hover. */
  info: 'text-primary no-underline transition-colors duration-150 ease-[ease] outline-none hover:text-primary-ink focus-visible:rounded-[2px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
  /** The appointment detail's phone value: 13px, accent, underlined only on hover. */
  detail: 'text-[13px] text-primary no-underline hover:underline',
} as const;

/**
 * A plain link inside text (tel:, mailto:, an outside page).
 * `variant="info"` is the record pages' value link. `truncate` keeps it on one line with an ellipsis and shows the
 * whole text as a tooltip (`title`, or the text itself when it is a string). `dir="ltr"` keeps a phone number or
 * address in reading order inside right-to-left text.
 */
export function InlineLink({
  href,
  variant = 'default',
  truncate = false,
  touchTarget = false,
  title,
  dir,
  newTab = false,
  children,
}: {
  href: string;
  dir?: 'ltr' | 'rtl' | 'auto';
  variant?: keyof typeof VARIANT;
  truncate?: boolean;
  /** A 44px tall tap target below 768px. */
  touchTarget?: boolean;
  title?: string;
  /** Open in a new tab (an outside service such as WhatsApp). */
  newTab?: boolean;
  children?: ReactNode;
}) {
  const tooltip = title ?? (truncate && typeof children === 'string' ? children : undefined);

  return (
    <a className={cn(VARIANT[variant], touchTarget && 'max-md:inline-flex max-md:min-h-11 max-md:items-center', truncate && 'inline-block max-w-full truncate align-bottom')} href={href} title={tooltip} dir={dir} target={newTab ? '_blank' : undefined} rel={newTab ? 'noopener noreferrer' : undefined}>
      {children}
    </a>
  );
}
