import type { MouseEvent, ReactNode } from 'react';
import { isBookingUrl, useBookingActions } from '@/lib/booking/BookingActions';
import { bookingTapLinkClass } from '@/lib/booking/classes';
import { cn } from '@/lib/cn';

const defaultClass = cn(bookingTapLinkClass, 'font-semibold');

/**
 * A text link inside the booking pages. Booking URLs open in place; a modified click keeps the browser's own.
 * Without `className` it is a bold tap-target link (bookingTapLinkClass); a `className` replaces that look.
 */
export function BookingLink({
  href,
  children,
  label,
  className,
  ...rest
}: {
  href: string;
  children: ReactNode;
  label?: string;
  className?: string;
  [dataAttribute: `data-${string}`]: string | undefined;
}) {
  const { go } = useBookingActions();
  const click = (event: MouseEvent<HTMLAnchorElement>) => {
    if (!isBookingUrl(href) || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
      return;
    }
    event.preventDefault();
    go(href);
  };

  return (
    <a className={className ?? defaultClass} href={href} aria-label={label} onClick={click} {...rest}>
      {children}
    </a>
  );
}
