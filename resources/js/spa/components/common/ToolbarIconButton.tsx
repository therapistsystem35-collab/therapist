import type { ButtonHTMLAttributes, Ref } from 'react';
import { Button as UiButton } from '@/components/ui/button';
import { Icon } from '@/components/common/icons';
import type { IconComponent } from '@/components/common/icons/registry';
import { Tooltip } from '@/components/common/Tooltip';
import { useWriteLock } from '@/components/common/readOnly';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/cn';

/** Where a button sits when the toolbar wraps below md (flex order); the class names are spelled out so Tailwind sees them. */
const MOBILE_ORDER = { 2: 'max-md:order-2', 3: 'max-md:order-3' } as const;

/**
 * How the button looks. `default`: muted fill, 12px radius, 16px muted glyph. `calendar`: the Appointments toolbar's tool button (8px radius,
 * near-white fill, muted border, 14px glyph in the text colour). `calendar-nav`: the same with the border colour and a 16px glyph (previous, next).
 */
const LOOK = {
  default: 'rounded-lg border border-border bg-muted text-muted-foreground',
  calendar: 'rounded-sm border border-muted bg-band text-foreground [&_svg]:size-3.5',
  'calendar-nav': 'rounded-sm border border-border bg-band text-foreground',
  // Notifications toolbar (Filament .notif-controls__filter-trigger): 40px, white surface, 12px radius, 18.4px glyph.
  notif: 'size-10 rounded-xl border border-[#e5e7eb] bg-card text-[#6b7280] dark:border-border dark:text-muted-foreground [&_svg]:size-[1.15rem]!',
} as const;

const DEFAULT_STATE = 'hover:border-primary/35 hover:bg-muted hover:text-primary data-[active=true]:border-primary data-[active=true]:bg-primary-soft data-[active=true]:text-primary';
// notif: hover or open = primary border (22%), 8% tint, primary glyph and a 3px 8% ring; an active filter shows a dot instead of a tint.
const NOTIF_STATE = 'hover:border-primary/22 hover:bg-primary/8 hover:text-primary hover:shadow-[0_0_0_3px_color-mix(in_srgb,var(--color-primary)_6.4%,transparent)] aria-expanded:border-primary/22 aria-expanded:bg-primary/8 aria-expanded:text-primary aria-expanded:shadow-[0_0_0_3px_color-mix(in_srgb,var(--color-primary)_6.4%,transparent)] dark:hover:border-primary/28 dark:hover:bg-primary/18 dark:hover:text-primary dark:hover:shadow-none dark:aria-expanded:border-primary/28 dark:aria-expanded:bg-primary/18 dark:aria-expanded:text-primary dark:aria-expanded:shadow-none dark:[[data-portal=patient]_&]:bg-[#111c34] dark:[[data-portal=patient]_&]:border-[rgba(255,255,255,0.28)] dark:[[data-portal=patient]_&]:text-white';

export type ToolbarIconLook = keyof typeof LOOK;

/** The small busy indicator beside a toolbar's period label. */
export function ToolbarSpinner() {
  return <Spinner className="size-4 shrink-0 text-muted-foreground" />;
}

/**
 * A square icon button for a dense toolbar (32px; 44px below lg for touch), with its label as the accessible name and a tooltip.
 * `active` tints it (a filter is on); `count` adds a small badge. It forwards its ref and props, so a Popover can use it as the trigger.
 */
export function ToolbarIconButton({
  label,
  icon,
  active = false,
  count = 0,
  mirrored = false,
  mobileOrder,
  look = 'default',
  ref,
  writes = false,
  disabled = false,
  title,
  ...rest
}: Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style' | 'children' | 'aria-label'> & {
  label: string;
  icon: IconComponent;
  active?: boolean;
  count?: number;
  /** A directional glyph (previous, next) that flips under dir="rtl". */
  mirrored?: boolean;
  /** Flex order below md, when the toolbar wraps. */
  mobileOrder?: keyof typeof MOBILE_ORDER;
  look?: ToolbarIconLook;
  ref?: Ref<HTMLButtonElement>;
  /** It changes data: disabled once the account is read only. */
  writes?: boolean;
}) {
  const lock = useWriteLock(writes, disabled, title);

  return (
    <Tooltip label={label}>
      <UiButton
        ref={ref}
        type="button"
        variant="ghost"
        size="icon-sm"
        aria-label={label}
        data-active={active ? 'true' : undefined}
        className={cn('relative size-8 shrink-0', LOOK[look], 'shadow-none', look === 'notif' ? NOTIF_STATE : DEFAULT_STATE, 'max-lg:size-11', mobileOrder !== undefined && MOBILE_ORDER[mobileOrder])}
        {...rest}
        {...lock}
      >
        <Icon icon={icon} mirrored={mirrored} />
        {count > 0 && look === 'notif' ? (
          <span aria-hidden="true" className="absolute end-[0.45rem] top-[0.45rem] size-[0.4rem] rounded-full bg-primary ring-2 ring-card" />
        ) : count > 0 ? (
          <span aria-hidden="true" className="absolute -end-1.5 -top-1.5 grid min-w-4 place-items-center rounded-full bg-primary px-1 text-[10px] font-semibold leading-4 text-primary-foreground">{count}</span>
        ) : null}
      </UiButton>
    </Tooltip>
  );
}
