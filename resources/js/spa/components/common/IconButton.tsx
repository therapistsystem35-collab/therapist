import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { Button, ButtonLink } from '@/components/common/Button';
import { Tooltip } from '@/components/common/Tooltip';

/**
 * The icon-only action. `label` is required: it is the tooltip and the accessible name, so an icon never
 * ships unnamed. The glyph box is 36px (`md`) or 32px (`sm`); a pseudo-element grows the hit area to 44px
 * without moving anything around it.
 */
interface IconButtonBase {
  /** The tooltip and the accessible name ("Copy email", "Edit: Ali Haddad"). */
  label: string;
  /** The glyph, as `<Icon icon={PencilIcon} />`. */
  icon: ReactNode;
  size?: 'sm' | 'md';
  tone?: 'default' | 'danger';
}

interface IconButtonBusy {
  /** The glyph becomes a spinner and the button is disabled while its action loads. Default false. */
  busy?: boolean;
  /** It changes data: disabled once the account is read only. */
  writes?: boolean;
}

const HIT_AREA: Record<'sm' | 'md', string> = {
  md: 'relative after:absolute after:-inset-1 after:content-[""]',
  sm: 'relative after:absolute after:-inset-1.5 after:content-[""]',
};

export type IconButtonProps = IconButtonBase & IconButtonBusy & Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style' | 'children' | 'aria-label' | 'title'>;

export function IconButton({ label, icon, size = 'md', tone = 'default', busy = false, ...rest }: IconButtonProps) {
  return (
    <Tooltip label={label}>
      <Button variant={tone === 'danger' ? 'danger-outline' : 'ghost'} size={size} iconOnly faceClassName={HIT_AREA[size]} icon={icon} busy={busy} {...rest}>
        {label}
      </Button>
    </Tooltip>
  );
}

/** An IconButton that opens a panel page. */
export function IconButtonLink({ label, icon, size = 'md', tone = 'default', to }: IconButtonBase & { to: string }) {
  return (
    <Tooltip label={label}>
      <ButtonLink to={to} variant={tone === 'danger' ? 'danger-outline' : 'ghost'} size={size} iconOnly faceClassName={HIT_AREA[size]} icon={icon}>
        {label}
      </ButtonLink>
    </Tooltip>
  );
}
