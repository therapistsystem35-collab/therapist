import type { AnchorHTMLAttributes, ButtonHTMLAttributes, ReactNode } from 'react';
import { Button as UiButton, buttonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * The one button, on shadcn's Button. `sm` is the dense toolbar size. `iconOnly` is the square icon button.
 */
export type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost';
export type ButtonSize = 'sm' | 'md';

const VARIANT = {
  primary: 'default',
  secondary: 'outline',
  danger: 'destructive',
  ghost: 'ghost',
} as const satisfies Record<ButtonVariant, string>;

function uiSize(size: ButtonSize, iconOnly: boolean) {
  if (iconOnly) {
    return size === 'sm' ? 'icon-sm' : 'icon';
  }

  return size === 'sm' ? 'sm' : 'default';
}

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
  busyLabel,
  icon,
  children,
  ...rest
}: ButtonProps) {
  const { t } = useT();
  busyLabel ??= t('kit.loading_ellipsis');

  return (
    <UiButton
      type={type}
      variant={VARIANT[variant]}
      size={uiSize(size, iconOnly)}
      disabled={disabled || busy}
      aria-busy={busy ? 'true' : undefined}
      {...rest}
    >
      {busy ? <Spinner role="presentation" aria-label={undefined} aria-hidden="true" /> : icon}
      {iconOnly ? <span className="sr-only">{busy ? busyLabel : children}</span> : busy ? busyLabel : children}
    </UiButton>
  );
}

/** A button that reads as an inline link (open a file, show more). */
export function TextButton({ type = 'button', children, ...rest }: Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'>) {
  return (
    <button type={type} className="truncate text-start font-medium text-primary underline-offset-2 hover:underline focus-visible:shadow-focus" {...rest}>
      {children}
    </button>
  );
}

type ButtonLinkProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'className' | 'style' | 'href'> & {
  to: string;
  variant?: ButtonVariant;
  size?: ButtonSize;
  iconOnly?: boolean;
  icon?: ReactNode;
};

type ButtonAnchorProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'className' | 'style' | 'href'> & {
  href: string;
  variant?: ButtonVariant;
  size?: ButtonSize;
  icon?: ReactNode;
};

/**
 * A plain link that looks like Button. No router: it works in the server render and with no
 * JavaScript (site pages, the prerendered error pages). Inside a panel use ButtonLink.
 */
export function ButtonAnchor({ href, variant = 'primary', size = 'md', icon, children, ...rest }: ButtonAnchorProps) {
  return (
    <a href={href} data-slot="button" className={buttonVariants({ variant: VARIANT[variant], size: uiSize(size, false) })} {...rest}>
      {icon}
      {children}
    </a>
  );
}

/** A panel link that looks like Button (create, view). */
export function ButtonLink({ to, variant = 'primary', size = 'md', iconOnly = false, icon, children, ...rest }: ButtonLinkProps) {
  return (
    <PanelLink
      to={to}
      data-slot="button"
      className={buttonVariants({ variant: VARIANT[variant], size: uiSize(size, iconOnly) })}
      {...rest}
    >
      {icon}
      {iconOnly ? <span className="sr-only">{children}</span> : children}
    </PanelLink>
  );
}
