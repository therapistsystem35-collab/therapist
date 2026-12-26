import { ChevronDownIcon, GlobeIcon } from '@/components/common/icons';

/** Compact language control with a full-height tap target on the white booking header. */
const triggerClass =
  'tl-nav__locale-trigger group/locale inline-flex items-center justify-center gap-1.5 min-h-11 px-2.5 border border-tl-locale-menu-border rounded-full bg-tl-primary-tint text-tl-text font-bold text-xs leading-none font-(family-name:--tl-font) tracking-[0.06em] uppercase cursor-pointer transition-colors focus-visible:outline-3 focus-visible:outline-tl-primary focus-visible:outline-offset-2 aria-expanded:border-tl-primary aria-expanded:bg-tl-primary-tint-strong hover:bg-tl-primary-tint-strong';

export function BookingLocaleTrigger({ open, label, code, onToggle }: { open: boolean; label: string; code: string; onToggle: () => void }) {
  return (
    <button
      type="button"
      className={triggerClass}
      id="tl-booking-locale-menu-trigger"
      aria-expanded={open}
      aria-haspopup="listbox"
      aria-controls="tl-booking-locale-menu"
      aria-label={label}
      onClick={onToggle}
      data-locale-trigger
    >
      <GlobeIcon className="size-4 text-tl-locale-icon shrink-0" aria-hidden="true" />
      <span className="min-w-[1.35rem] text-center">{code.toUpperCase()}</span>
      <ChevronDownIcon
        className="size-[0.85rem] text-tl-muted shrink-0 [transition:transform_180ms_ease] group-aria-expanded/locale:[transform:rotate(180deg)]"
        aria-hidden="true"
      />
    </button>
  );
}
