import type { AnchorHTMLAttributes, ButtonHTMLAttributes, ReactNode } from 'react';
import { bookingButtonClass } from '@/lib/booking/classes';

type BookingButtonOwn = { variant?: 'primary' | 'secondary'; children: ReactNode };
type BookingButtonProps =
  | (BookingButtonOwn & Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style' | 'children'> & { href?: undefined })
  | (BookingButtonOwn & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'className' | 'style' | 'children'> & { href: string });

/** The public booking page's button (the public site's .tl-btn look): a button, or a link when it has an href. Full width on a phone. */
export function BookingButton({ variant = 'primary', children, ...rest }: BookingButtonProps) {
  const className = bookingButtonClass(variant, 'w-full sm:w-auto');

  if (rest.href !== undefined) {
    return (
      <a className={className} {...(rest as AnchorHTMLAttributes<HTMLAnchorElement>)}>
        {children}
      </a>
    );
  }

  return (
    <button type="button" className={className} {...(rest as ButtonHTMLAttributes<HTMLButtonElement>)}>
      {children}
    </button>
  );
}
