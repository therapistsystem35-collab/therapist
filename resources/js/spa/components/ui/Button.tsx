import type { ButtonHTMLAttributes, ReactNode } from 'react';

/**
 * The one button. Height, padding, radius, and focus come from the theme tokens.
 * `sm` is the dense toolbar size. `iconOnly` is the square icon button.
 */
export type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost';
export type ButtonSize = 'sm' | 'md';

const VARIANT_CLASS: Record<ButtonVariant, string> = {
  primary: 'border-primary bg-primary text-white hover:bg-[color-mix(in_srgb,var(--color-primary)_82%,black)]',
  secondary: 'border-[var(--tl-control-border-color)] bg-surface text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,var(--color-surface))]',
  danger: 'border-danger bg-danger text-white hover:bg-[color-mix(in_srgb,var(--color-danger)_88%,black)]',
  ghost: 'border-transparent bg-transparent text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,transparent)]',
};

type ButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'> & {
  variant?: ButtonVariant;
  size?: ButtonSize;
  iconOnly?: boolean;
  busy?: boolean;
  busyLabel?: ReactNode;
  icon?: ReactNode;
};

export function Button({
  variant = 'primary',
  size = 'md',
  iconOnly = false,
  type = 'button',
  disabled = false,
  busy = false,
  busyLabel = 'Loading…',
  icon,
  children,
  ...rest
}: ButtonProps) {
  const sizeClass = iconOnly
    ? size === 'sm'
      ? 'size-8 p-0'
      : 'size-control p-0'
    : size === 'sm'
      ? 'h-8 px-3 text-label'
      : 'h-control px-[0.85rem] text-control';

  return (
    <button
      type={type}
      className={`inline-flex items-center justify-center gap-2 rounded-control border font-medium outline-none focus-visible:shadow-focus disabled:cursor-not-allowed disabled:opacity-60 ${sizeClass} ${VARIANT_CLASS[variant]}`}
      disabled={disabled || busy}
      aria-busy={busy ? 'true' : undefined}
      {...rest}
    >
      {busy ? <span className="size-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" /> : icon}
      {iconOnly ? <span className="sr-only">{busy ? busyLabel : children}</span> : busy ? busyLabel : children}
    </button>
  );
}
