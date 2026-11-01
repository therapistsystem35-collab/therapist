import type { ButtonHTMLAttributes, ReactNode } from 'react';

/**
 * The one button. Height, padding, radius, and focus come from tokens.css.
 * The busy spinner used to be a separate BusyButton label. It lives here now.
 */
export type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost';

const VARIANT_CLASS: Record<ButtonVariant, string> = {
  primary: 'tm-btn tm-btn--primary',
  secondary: 'tm-btn tm-btn--secondary',
  danger: 'tm-btn tm-btn--danger',
  ghost: 'tm-btn tm-btn--ghost',
};

type ButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'> & {
  variant?: ButtonVariant;
  busy?: boolean;
  busyLabel?: ReactNode;
  icon?: ReactNode;
};

export function Button({
  variant = 'primary',
  type = 'button',
  disabled = false,
  busy = false,
  busyLabel = 'Loading…',
  icon,
  children,
  ...rest
}: ButtonProps) {
  return (
    <button type={type} className={VARIANT_CLASS[variant]} disabled={disabled || busy} aria-busy={busy ? 'true' : undefined} {...rest}>
      {icon}
      <span className={busy ? 'tl-loading-busy is-busy' : 'tl-loading-busy'} aria-busy={busy ? 'true' : 'false'}>
        {busy && <span className="tl-loading-spinner tl-loading-spinner--btn" aria-hidden="true" />}
        <span className="tl-loading-busy-label" hidden={busy}>
          {children}
        </span>
        {busy && <span className="tl-loading-busy-label">{busyLabel}</span>}
      </span>
    </button>
  );
}
