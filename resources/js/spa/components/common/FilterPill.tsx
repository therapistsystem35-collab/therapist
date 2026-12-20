import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Icon, type IconComponent } from './icons';

/*
 * A one-value filter drawn as an outlined pill (Filament .pac-filter__btn on the physio appointment chain): grey
 * outline on the page, the accent tint while a value is picked or its picker is open, an optional count bubble.
 * Pass it as a Popover trigger (it forwards the ref and the Radix aria props).
 */
export function FilterPill({
  icon,
  active = false,
  count,
  children,
  ...rest
}: Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'> & {
  icon?: IconComponent;
  /** A value is picked: keep the accent tint. */
  active?: boolean;
  /** Rows the picked value matches; hidden when absent or 0. */
  count?: number;
  children?: ReactNode;
}) {
  return (
    <button
      type="button"
      data-active={active ? 'true' : undefined}
      className={cn(
        'inline-flex min-h-9 cursor-pointer items-center gap-[0.45rem] rounded-full border border-control-border bg-background px-[0.9rem] py-[0.4rem] text-[0.8125rem] font-semibold text-control-foreground outline-none transition-[background-color,border-color,color] duration-150',
        'hover:border-primary-border-strong hover:bg-primary-soft hover:text-primary focus-visible:shadow-focus aria-expanded:border-primary-border-strong aria-expanded:bg-primary-soft aria-expanded:text-primary',
        'data-[active=true]:border-primary-border-strong data-[active=true]:bg-primary-soft data-[active=true]:text-primary',
        'max-lg:min-h-11 max-sm:min-w-0 max-sm:flex-auto max-sm:justify-center [&_svg]:size-[13px]',
      )}
      {...rest}
    >
      {icon !== undefined ? <Icon icon={icon} /> : null}
      <span className="max-sm:truncate">{children}</span>
      {count !== undefined && count > 0 ? (
        <span className="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-[0.35rem] text-[0.6875rem] leading-none font-bold text-primary-foreground">
          {count}
        </span>
      ) : null}
    </button>
  );
}

/** The pill and its "Clear" text button (.pac-filter__bar); the bar takes the full width below 640px. */
export function FilterPillGroup({ clear, children }: { clear?: { label: string; onClick: () => void }; children?: ReactNode }) {
  return (
    <div className="inline-flex items-center gap-2 max-sm:w-full max-sm:min-w-0">
      {children}
      {clear !== undefined ? (
        <button
          type="button"
          onClick={clear.onClick}
          className="flex-none cursor-pointer border-0 bg-transparent px-[0.35rem] py-1 text-xs font-semibold text-muted-foreground outline-none hover:text-foreground hover:underline focus-visible:shadow-focus"
        >
          {clear.label}
        </button>
      ) : null}
    </div>
  );
}
