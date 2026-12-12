import { ChevronDownIcon, GlobeIcon } from '@/components/common/icons';

/**
 * The public site's language switcher, same values (home.css .tl-nav__locale*); a white ring on the gradient band.
 * The padding is physical (0.8rem right, 0.75rem left in both directions), as the site's rule is.
 */
const triggerClass =
  'tl-nav__locale-trigger group/locale inline-flex items-center gap-[0.45rem] h-11 [padding:0_0.8rem_0_0.75rem] border border-transparent rounded-full bg-tl-surface text-tl-text font-bold text-[0.75rem] leading-none font-(family-name:--tl-font) tracking-[0.06em] uppercase cursor-pointer [transition:background-color_160ms_ease,box-shadow_160ms_ease] focus-visible:outline-3 focus-visible:outline-white focus-visible:outline-offset-2 aria-expanded:shadow-tl-button-hover hover:shadow-tl-button-hover';

/** The language switcher's button on the booking band: globe, the current code and a chevron that turns when the menu is open. */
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
