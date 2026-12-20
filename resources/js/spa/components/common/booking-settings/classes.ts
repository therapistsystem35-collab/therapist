/*
 * The Booking tab's sizes, one place. They follow the Filament sheet (booking-settings.css + .tm-input / .tm-btn):
 * 40px controls on a 0.6rem radius, 40px buttons on 0.65rem, 36px small buttons' height is still 40px there.
 */

/** A text, number or time box (Filament .tm-input). */
export const BOOKING_CONTROL =
    "h-10 rounded-[0.6rem] border-control-border bg-background px-[0.85rem] text-sm text-foreground shadow-none dark:bg-input/30 focus-visible:border-primary focus-visible:ring-[3px] focus-visible:ring-primary/20";

/** A dropdown (Filament select.tm-input). */
export const BOOKING_SELECT = `${BOOKING_CONTROL} pe-8`;

/** The shape of every button (Filament .tm-btn). */
export const BOOKING_BTN =
    "h-10 min-w-max gap-[0.45rem] rounded-[0.65rem] px-5 text-sm font-semibold";

/** The white outlined button (Filament .bkset__btn-quiet). */
export const BOOKING_BTN_QUIET =
    "border border-border bg-card text-foreground shadow-none hover:border-primary-border hover:bg-primary-soft hover:text-primary-ink";

/** The compact one (Filament .bkset__btn-small): same height, 0.75rem sides, 13px. */
export const BOOKING_BTN_SMALL = "px-3 text-[0.8125rem]";

/** A raw `<a>` or `<button>` that looks like BOOKING_BTN + BOOKING_BTN_QUIET (the kit's ButtonAnchor takes no classes). */
export const BOOKING_BTN_RAW = `inline-flex shrink-0 cursor-pointer items-center justify-center whitespace-nowrap no-underline transition-colors ${BOOKING_BTN} ${BOOKING_BTN_QUIET} [&_svg]:size-[1.0625rem] [&_svg]:shrink-0`;
