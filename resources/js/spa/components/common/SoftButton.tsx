import { useWriteLock } from '@/components/common/readOnly';
import type { ButtonHTMLAttributes, ReactNode, Ref } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/cn';

/*
 * The Filament physio buttons: the soft tinted actions of the record sections (`section`), the modal footer
 * pair (`modal`) and the appointment detail's status actions (`action`); `compact` is the small header button of a card (padding 5px 12px, 11px text). Colors: styles/tokens.css (--soft-*,
 * --status-*, --appt-complete*). Not a Button variant: these keep Filament's own sizes and radii.
 */
export type SoftButtonTone = 'info' | 'warning' | 'danger' | 'danger-status' | 'neutral' | 'primary' | 'success';
export type SoftButtonSize = 'section' | 'modal' | 'action' | 'compact';

const COMMON =
  'inline-flex items-center justify-center gap-1.5 border transition-colors disabled:cursor-not-allowed disabled:opacity-55 aria-disabled:cursor-not-allowed aria-disabled:opacity-55 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';

const SIZE: Record<SoftButtonSize, string> = {
  section: 'min-h-[2.125rem] rounded-sm px-3.5 py-[7px] text-[13px] leading-none font-medium max-md:min-h-11 @max-[51.9375rem]/insight:min-h-11 any-pointer-coarse:min-h-11',
  modal: 'h-10 gap-[0.45rem] rounded-[0.65rem] px-[1.2rem] text-sm font-semibold whitespace-nowrap',
  action: 'min-h-11 flex-1 rounded-sm p-3 text-sm font-semibold',
  compact: 'min-h-0 rounded-sm px-3 py-[5px] text-[11px] leading-none font-medium max-md:min-h-11 @max-[51.9375rem]/insight:min-h-11 any-pointer-coarse:min-h-11',
};

const TONE: Record<SoftButtonTone, string> = {
  info: 'border-soft-info-border bg-soft-info text-soft-info-foreground hover:border-soft-info-hover-border hover:bg-soft-info-hover hover:text-soft-info-hover-foreground',
  warning:
    'border-soft-warning-border bg-soft-warning text-soft-warning-foreground hover:border-soft-warning-hover-border hover:bg-soft-warning-hover hover:text-soft-warning-hover-foreground',
  danger:
    'border-soft-danger-border bg-soft-danger text-soft-danger-foreground hover:border-soft-danger-hover-border hover:bg-soft-danger-hover hover:text-soft-danger-hover-foreground',
  'danger-status': 'border-status-danger-dot/35 bg-status-danger text-status-danger-foreground hover:bg-status-danger-hover',
  neutral: 'border-control-border bg-background text-control-foreground hover:bg-band',
  primary: 'border-primary bg-primary text-primary-foreground hover:border-primary-hover hover:bg-primary-hover',
  success: 'border-transparent bg-appt-complete text-appt-complete-foreground hover:bg-appt-complete-hover',
};

export type SoftButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'> & {
  tone: SoftButtonTone;
  size?: SoftButtonSize;
  icon?: ReactNode;
  busy?: boolean;
  busyLabel?: ReactNode;
  /** It changes data: disabled, with the reason, once the account is read only. */
  writes?: boolean;
  /** React 19 passes `ref` as a prop: a Radix trigger (tooltip, popover) can wrap this button. */
  ref?: Ref<HTMLButtonElement>;
  /** Also 44px tall below 1024px (the income statement's header buttons); by default only below 768px. */
  touch?: boolean;
};

export function SoftButton({
  tone,
  size = 'section',
  icon,
  busy = false,
  busyLabel,
  type = 'button',
  disabled = false,
  touch = false,
  writes = false,
  children,
  ...rest
}: SoftButtonProps) {
  const lock = useWriteLock(writes, disabled || busy, rest.title);

  return (
    <button
      type={type}
      data-slot="soft-button"
      data-tone={tone}
      aria-busy={busy ? 'true' : undefined}
      className={cn(COMMON, SIZE[size], TONE[tone], size === 'modal' && tone === 'primary' && 'px-5', touch && 'max-lg:min-h-11')}
      {...rest}
      {...lock}
    >
      {busy ? <Spinner role="presentation" aria-label={undefined} aria-hidden="true" /> : icon}
      {busy && busyLabel !== undefined ? busyLabel : children}
    </button>
  );
}
