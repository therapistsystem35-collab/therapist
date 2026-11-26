import type { AnchorHTMLAttributes, ButtonHTMLAttributes, ReactNode } from 'react';

type BookingButtonOwn = { variant?: 'primary' | 'secondary'; children: ReactNode };
type BookingButtonProps =
  | (BookingButtonOwn & Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style' | 'children'> & { href?: undefined })
  | (BookingButtonOwn & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'className' | 'style' | 'children'> & { href: string });

/** The public booking page's button (the tlb-btn skin): a button, or a link when it has an href. Full width on a phone. */
export function BookingButton({ variant = 'primary', children, ...rest }: BookingButtonProps) {
  const className = `tlb-btn tlb-btn--${variant} w-full sm:w-auto`;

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
