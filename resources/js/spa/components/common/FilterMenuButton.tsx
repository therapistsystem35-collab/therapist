import type { ButtonHTMLAttributes, ReactNode, Ref } from 'react';
import { FunnelIcon } from '@/components/common/icons';

export type FilterMenuButtonProps = Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style' | 'children'> & {
  /** The visible label: the period summary ("Monthly", "Custom range"). */
  children: ReactNode;
  /** A custom range is applied: the button wears the soft primary tint. */
  active?: boolean;
  /** React 19 passes `ref` as a prop, so a `Popover` or Radix trigger can wrap this button. */
  ref?: Ref<HTMLButtonElement>;
};

/**
 * The 36px filter trigger of the income statement view bar (Filament's `is-filter-btn`): a funnel and a label.
 * Below 1024px it is full width with the label at the start and the icon at the end, and 44px tall.
 * Pass `title` and `aria-label` for the long name ("Period, date range, and currency"); extra props (the popover's
 * `onClick`, `aria-expanded`) go to the button.
 */
export function FilterMenuButton({ children, active = false, type = 'button', ...rest }: FilterMenuButtonProps) {
  return (
    <button
      type={type}
      data-slot="filter-menu-button"
      data-active={active ? 'true' : undefined}
      className={`inline-flex h-9 items-center gap-2 rounded-sm border px-3 text-[13px] font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-lg:min-h-11 max-lg:w-full max-lg:flex-row-reverse max-lg:justify-between ${
        active ? 'border-primary/28 bg-primary-soft text-primary-ink' : 'border-border bg-card text-control-foreground hover:bg-band'
      }`}
      {...rest}
    >
      <FunnelIcon className="size-4 shrink-0" aria-hidden="true" />
      <span>{children}</span>
    </button>
  );
}
