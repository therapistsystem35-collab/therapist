import type { AnchorHTMLAttributes, ButtonHTMLAttributes, ReactNode } from 'react';
import { Button as UiButton, buttonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useWriteLock } from '@/components/common/readOnly';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { useT } from '@/lib/i18n/I18nProvider';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_TOUCH_HEIGHT } from '@/components/ui/adminLooks';

/**
 * The one button, on shadcn's Button. `sm` is the dense toolbar size. The admin uses three sizes: `sm` 32, `md` 36 (default) and `lg` 44
 * (phones), and the kinds primary, secondary, ghost and danger-outline (the in-page destructive action; solid `danger` is for the confirm dialog). `iconOnly` is the bare icon action
 * (see ICON_ONLY_CLASS): its variant only picks the color, so pages never draw a box around an icon.
 */
export type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'danger-outline' | 'warning' | 'violet' | 'ghost' | 'soft' | 'tinted' | 'outlined';
/** `record` is the physio record pages' 13px button on an 8px radius (with `primary`, `tinted` or `outlined`). */
/** `section` is the Health Profile card's "+ Add" header button (7px 16px). */
export type ButtonSize = 'sm' | 'md' | 'lg' | 'record' | 'section';

const VARIANT = {
  primary: 'default',
  secondary: 'outline',
  danger: 'destructive',
  'danger-outline': 'destructive-outline',
  warning: 'warning',
  violet: 'violet',
  ghost: 'ghost',
  soft: 'soft',
  tinted: 'tinted',
  outlined: 'outlined',
} as const satisfies Record<ButtonVariant, string>;

/**
 * Every icon-only action in the app looks the same: the bare glyph, no box, border, shadow or hover
 * fill, one glyph size and a light stroke, whatever icon or size the caller passed. Hover and the
 * pressed state (pin, show password) change only the color; the square keeps the hit area and focus ring.
 */
const ICON_ONLY_CLASS =
  'border-0 bg-transparent shadow-none hover:bg-transparent dark:bg-transparent dark:hover:bg-transparent text-muted-foreground hover:text-foreground aria-pressed:text-primary [&_svg]:size-5! [&_svg]:stroke-[1.5]';
const ICON_ONLY_DANGER_CLASS = 'text-destructive/80 hover:text-destructive';

const TOUCH_CLASS = 'max-lg:min-h-11 max-lg:min-w-11';
const TRAILING_CLASS = 'pe-4 -me-4';
/** The 44px target for a 32px (`sm`) or 36px (`md`) button: a pseudo-element grows the hit area, not the layout. */
const HIT_AREA_CLASS = {
  sm: 'relative after:absolute after:-inset-1.5 after:content-[""]',
  md: 'relative after:absolute after:-inset-1 after:content-[""]',
} as const;

function iconOnlyClass(variant: ButtonVariant) {
  return cn(ICON_ONLY_CLASS, (variant === 'danger' || variant === 'danger-outline') && ICON_ONLY_DANGER_CLASS);
}

function uiSize(size: ButtonSize, iconOnly: boolean) {
  if (size === 'record') {
    return iconOnly ? 'icon-record' : 'record';
  }

  if (size === 'section') {
    return iconOnly ? 'icon-record' : 'section';
  }

  if (iconOnly) {
    return size === 'sm' ? 'icon-sm' : size === 'lg' ? 'icon-touch' : 'icon';
  }

  if (size === 'lg') {
    return 'touch';
  }

  return size === 'sm' ? 'sm' : 'default';
}

/**
 * The record size keeps its box when icon-only: the overflow button (`outlined`) is an outlined square by design,
 * so ICON_ONLY_CLASS (the bare glyph) does not apply to it.
 */
function iconOnlyBare(size: ButtonSize, iconOnly: boolean) {
  return iconOnly && size !== 'record' && size !== 'section';
}

type ButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'> & {
  variant?: ButtonVariant;
  size?: ButtonSize;
  iconOnly?: boolean;
  busy?: boolean;
  busyLabel?: ReactNode;
  icon?: ReactNode;
  /** Touch target: at least 44px tall and wide below lg (the default is unchanged). */
  touch?: boolean;
  /**
   * The last ghost `record` button of a card header: its inline-end padding is pulled out to the card's edge (`pe-4 -me-4`,
   * the card's 16px padding) so the visible text lines up with the content edge. The 44px target is kept.
   */
  trailing?: boolean;
  /** Grows the hit area to 44px with a pseudo-element, without moving anything (`sm` for a 32px button, `md` for 36px). Default: none. */
  hitArea?: keyof typeof HIT_AREA_CLASS;
  /** Extra classes on the button face, merged last (they win over the variant). Opt-in; unset adds nothing. */
  faceClassName?: string;
  /** It adds, edits, deletes, uploads or saves: disabled, with the reason, once the account is read only. */
  writes?: boolean;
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
  touch = false,
  trailing = false,
  hitArea,
  faceClassName,
  writes = false,
  children,
  ...rest
}: ButtonProps) {
  const { t } = useT();
  busyLabel ??= t('kit.loading_ellipsis');
  const lock = useWriteLock(writes, disabled || busy, rest.title);

  return (
    <UiButton
      type={type}
      variant={VARIANT[variant]}
      size={uiSize(size, iconOnly)}
      aria-busy={busy ? 'true' : undefined}
      className={cn(iconOnlyBare(size, iconOnly) && iconOnlyClass(variant), touch && TOUCH_CLASS, trailing && variant === 'ghost' && size === 'record' && TRAILING_CLASS, hitArea && HIT_AREA_CLASS[hitArea], faceClassName) || undefined}
      {...rest}
      {...lock}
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
  /** Extra classes on the link face, merged last (the icon button's hit area). Opt-in; unset adds nothing. */
  faceClassName?: string;
  /** It opens a create screen: a disabled button, with the reason, once the account is read only. */
  writes?: boolean;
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
  const admin = useAdminKit();

  return (
    <a href={href} data-slot="button" className={cn(buttonVariants({ variant: VARIANT[variant], size: uiSize(size, false) }), admin && !('data-slot' in rest) && ADMIN_TOUCH_HEIGHT)} {...rest}>
      {icon}
      {children}
    </a>
  );
}

/** A panel link that looks like Button (create, view). */
export function ButtonLink({ to, variant = 'primary', size = 'md', iconOnly = false, icon, faceClassName, writes = false, children, ...rest }: ButtonLinkProps) {
  const admin = useAdminKit();
  const lock = useWriteLock(writes);

  if (lock.disabled) {
    return <Button writes variant={variant} size={size} iconOnly={iconOnly} icon={icon} faceClassName={faceClassName}>{children}</Button>;
  }

  return (
    <PanelLink
      to={to}
      data-slot="button"
      className={cn(buttonVariants({ variant: VARIANT[variant], size: uiSize(size, iconOnly) }), iconOnlyBare(size, iconOnly) && iconOnlyClass(variant), faceClassName, admin && !('data-slot' in rest) && ADMIN_TOUCH_HEIGHT)}
      {...rest}
    >
      {icon}
      {iconOnly ? <span className="sr-only">{children}</span> : children}
    </PanelLink>
  );
}
