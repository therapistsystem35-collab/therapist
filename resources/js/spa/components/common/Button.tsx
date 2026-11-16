import type { AnchorHTMLAttributes, ButtonHTMLAttributes, ReactNode } from 'react';
import { Button as UiButton, buttonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * The one button, on shadcn's Button. `sm` is the dense toolbar size. `iconOnly` is the bare icon action
 * (see ICON_ONLY_CLASS): its variant only picks the color, so pages never draw a box around an icon.
 */
export type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'warning' | 'violet' | 'ghost' | 'soft';
export type ButtonSize = 'sm' | 'md';

const VARIANT = {
  primary: 'default',
  secondary: 'outline',
  danger: 'destructive',
  warning: 'warning',
  violet: 'violet',
  ghost: 'ghost',
  soft: 'soft',
} as const satisfies Record<ButtonVariant, string>;

/**
 * Every icon-only action in the app looks the same: the bare glyph, no box, border, shadow or hover
 * fill, one glyph size and a light stroke, whatever icon or size the caller passed. Hover and the
 * pressed state (pin, show password) change only the color; the square keeps the hit area and focus ring.
 */
const ICON_ONLY_CLASS =
  'border-0 bg-transparent shadow-none hover:bg-transparent dark:bg-transparent dark:hover:bg-transparent text-muted-foreground hover:text-foreground aria-pressed:text-primary [&_svg]:size-5! [&_svg]:stroke-[1.5]';
const ICON_ONLY_DANGER_CLASS = 'text-destructive/80 hover:text-destructive';

function iconOnlyClass(variant: ButtonVariant) {
  return cn(ICON_ONLY_CLASS, variant === 'danger' && ICON_ONLY_DANGER_CLASS);
}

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
      className={iconOnly ? iconOnlyClass(variant) : undefined}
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
      className={cn(buttonVariants({ variant: VARIANT[variant], size: uiSize(size, iconOnly) }), iconOnly && iconOnlyClass(variant))}
      {...rest}
    >
      {icon}
      {iconOnly ? <span className="sr-only">{children}</span> : children}
    </PanelLink>
  );
}
