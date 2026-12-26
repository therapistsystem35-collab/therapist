import { cva } from 'class-variance-authority';
import { cn } from '@/lib/cn';

/**
 * The public booking pages' parts (was styles/booking-public.css, ported 1:1 to Tailwind in the CSS → Tailwind
 * track, batch 6). Colours are the --tl-* tokens of booking-public.css (`*-tl-*`). Hover rules sit behind
 * `hover:` (Tailwind wraps it in @media (hover: hover), as the old rules were). A few names stay as plain hooks
 * because tests or the server-rendered first paint read them: tlb-tap, tlb-chip, tlb-day*, tlb-cal-grid,
 * tlb-actionbar, tl-nav__locale-trigger.
 */

/** A text link that is its own tap target: 44px tall. */
export const bookingTapClass = 'tlb-tap inline-flex min-h-11 min-w-11 items-center';

/** The system's button blue: 6.3:1 on white. */
export const bookingLinkClass =
  'text-tl-primary underline decoration-1 underline-offset-3 focus-visible:rounded-[0.25rem] focus-visible:outline-3 focus-visible:outline-tl-focus-ring focus-visible:outline-offset-2 hover:text-tl-primary-hover';

/** A link that is its own tap target (most booking links). */
export const bookingTapLinkClass = cn(bookingLinkClass, bookingTapClass);

/** The public site's .tl-btn: 48px, 12px radius, bold 16px; it presses down 1px. */
const bookingButtonBase =
  'inline-flex min-h-12 cursor-pointer items-center justify-center gap-2 border border-transparent rounded-brand-control py-0 px-[22px] font-bold text-[1rem] leading-[1.2] font-(family-name:--tl-font) text-center no-underline wrap-anywhere [transition:transform_150ms_var(--tl-ease-out),box-shadow_150ms_ease,border-color_150ms_ease,background-color_150ms_ease,color_150ms_ease] active:[transform:translateY(1px)] motion-reduce:active:[transform:none] focus-visible:outline-3 focus-visible:outline-tl-focus-ring focus-visible:outline-offset-2 disabled:[transform:none] disabled:shadow-none disabled:cursor-not-allowed aria-disabled:[transform:none] aria-disabled:shadow-none aria-disabled:cursor-not-allowed aria-busy:relative aria-busy:text-transparent! aria-busy:pointer-events-none aria-busy:after:content-[""] aria-busy:after:absolute aria-busy:after:inset-0 aria-busy:after:w-5 aria-busy:after:h-5 aria-busy:after:m-auto aria-busy:after:border-2 aria-busy:after:border-tl-surface aria-busy:after:border-e-transparent aria-busy:after:rounded-full aria-busy:after:animate-[tlb-spin_0.7s_linear_infinite]';

/** The primary fill and its disabled face (also the "Checking…" face of a bot-checked submit). */
const bookingPrimaryClass =
  'w-full text-tl-surface bg-tl-primary shadow-tl-button active:bg-tl-primary-hover disabled:opacity-45 disabled:bg-tl-primary-disabled aria-disabled:opacity-45 aria-disabled:bg-tl-primary-disabled sm:w-auto sm:min-w-56 hover:not-disabled:not-aria-disabled:bg-tl-primary-hover hover:not-disabled:not-aria-disabled:shadow-tl-button-hover';

const bookingButtonVariants = cva(bookingButtonBase, {
  variants: {
    variant: {
      primary: bookingPrimaryClass,
      // The confirm of a cancel: filled red, the only red button in the flow.
      danger: cn(bookingPrimaryClass, 'bg-tl-danger active:bg-tl-danger-deep hover:not-disabled:not-aria-disabled:bg-tl-danger-ink'),
      // Quiet action next to a primary one: white, a grey edge, dark label.
      secondary:
        'border-tl-line bg-tl-surface text-tl-text active:bg-tl-page-soft hover:bg-tl-page-soft aria-busy:after:border-tl-blue aria-busy:after:border-e-transparent',
      // The way to a cancel: red text on white, quieter than every other button on the page.
      'danger-quiet':
        'border-tl-danger-edge bg-tl-surface text-tl-danger-ink active:bg-tl-pale-danger hover:border-tl-danger hover:bg-tl-pale-danger aria-busy:after:border-tl-danger aria-busy:after:border-e-transparent',
    },
  },
  defaultVariants: { variant: 'primary' },
});

export type BookingButtonVariant = 'primary' | 'danger' | 'secondary' | 'danger-quiet';

/** A booking button's classes; `className` (the call site's utilities) wins conflicts, as utilities always did over the old layer. */
export function bookingButtonClass(variant: BookingButtonVariant, className?: string): string {
  return cn(bookingButtonVariants({ variant }), className);
}

/**
 * The step's main action. Phone: a bar stuck to the bottom of the screen above the in-app browser's own bar, full
 * width, with the home-indicator safe area. Tablet and up: an ordinary inline button.
 */
export const bookingActionBarClass =
  'tlb-actionbar sticky bottom-0 z-10 mt-6 mx-[calc(-1*max(1rem,env(safe-area-inset-left),env(safe-area-inset-right)))] border-t border-tl-border bg-tl-surface pt-3 px-[max(1rem,env(safe-area-inset-left),env(safe-area-inset-right))] pb-[calc(0.75rem+env(safe-area-inset-bottom))] sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0';

export const bookingSpinnerClass = 'inline-block size-4 flex-none border-2 border-current border-e-transparent rounded-full animate-[tlb-spin_0.7s_linear_infinite]';

export const bookingLabelClass = 'block mt-4 mb-[0.375rem] text-tl-text text-[0.875rem] font-semibold leading-[1.3]';

/** A field: 48px, 16px text or more (below that iOS Safari zooms the page on focus). */
export const bookingInputClass =
  'block min-h-12 w-full max-w-full border border-tl-line [transition:border-color_150ms_ease,box-shadow_150ms_ease] rounded-brand-control bg-tl-surface py-[0.625rem] px-3 text-inherit text-[length:max(16px,1rem)] focus-visible:border-tl-primary focus-visible:outline-2 focus-visible:outline-transparent focus-visible:shadow-tl-input-focus aria-invalid:border-tl-danger aria-invalid:focus-visible:shadow-tl-input-danger';

/** Notices: the public site's .tl-notice, with a 4px edge on the start side in the tone's colour. */
const bookingAlertVariants = cva(
  'my-3 border border-tl-border border-s-4 rounded-brand-control py-3 px-4 text-tl-text [&_ul]:m-0 [&_ul]:ps-[1.125rem] [&_ul]:list-disc',
  {
    variants: {
      tone: {
        error: 'border-s-tl-danger bg-tl-pale-danger',
        warn: 'border-s-tl-warn bg-tl-pale-warn',
        ok: 'border-s-tl-green bg-tl-pale-green',
      },
    },
  },
);

/** Notices: the public site's .tl-notice, with a 4px edge on the start side in the tone's colour. */
export function bookingAlertClass(tone: 'error' | 'warn' | 'ok', className?: string): string {
  return cn(bookingAlertVariants({ tone }), className);
}

/** The pale green pill (next available, soonest). */
export const bookingPillClass =
  'inline-flex items-center gap-[0.375rem] border border-tl-pill-border rounded-full bg-tl-pale-green py-1 px-3 text-tl-green-dark text-[0.8125rem] font-semibold leading-[1.3]';

/** The step heading of every booking screen. Arabic is not tracked. */
export const bookingH1Class =
  'm-0 text-[1.5rem] leading-[1.25] font-bold tracking-[-0.01em] text-balance sm:text-[1.75rem] sm:leading-[1.2] rtl:tracking-[0]';

/** The legend of a part of the day (Morning, Afternoon...): sentence case, as the copy gives it. */
export const bookingPartClass = 'mt-0 mx-0 mb-2 p-0 text-tl-muted text-[0.875rem] font-semibold leading-[1.3]';

/** The meta lines under a heading: dot-separated on one line when they fit. */
export const bookingMetaClass = "flex flex-wrap gap-x-2 mt-0 mx-0 mb-4 text-tl-muted text-[0.875rem] [&>span+span]:before:content-['·'] [&>span+span]:before:me-2";

/** 3 time chips per row on a phone, 4 from tablet. Same width each. */
export const bookingChipsClass = 'grid grid-cols-3 gap-2 sm:grid-cols-4';

/** A time chip: the radio inside is hidden (bookingChipInputClass), the label is the target. */
export const bookingChipClass =
  'tlb-chip relative flex min-h-12 min-w-0 cursor-pointer items-center justify-center whitespace-nowrap tabular-nums border border-tl-line rounded-brand-control bg-tl-surface text-tl-text text-[0.9375rem] font-semibold [transition:background-color_150ms_ease,border-color_150ms_ease,color_150ms_ease] active:border-tl-primary active:bg-tl-tint has-checked:border-tl-primary has-checked:bg-tl-primary has-checked:text-tl-surface has-checked:shadow-tl-button has-focus-visible:outline-3 has-focus-visible:outline-tl-primary-ring-strong has-focus-visible:outline-offset-2 hover:not-has-checked:border-tl-primary hover:not-has-checked:bg-tl-tint';

export const bookingChipInputClass = 'absolute inset-0 cursor-pointer opacity-0';

/** A round status icon: Done, closed and inactive pages. `ok` is the green one. */
export function bookingStatusIconClass(ok = false): string {
  return cn('flex size-16 items-center justify-center mx-auto rounded-full', ok ? 'bg-tl-pale-green text-tl-green-dark' : 'bg-tl-tint text-tl-primary');
}

/** The private manage link: a quiet panel, no blue fill. */
export const bookingPanelClass = 'border border-tl-border rounded-brand-control bg-tl-page-soft p-4';

/**
 * Whole-card choice (a radio, a checkbox or a submit button). Selected (or `data-chosen`): the primary edge and the
 * 4% tint; hover is a step short of that (no tick). A busy [data-choices] list dims the cards not picked.
 * `invalid` (the consent row with an error) keeps the danger edge in every state.
 */
const bookingChoiceVariants = cva(
  'relative flex cursor-pointer gap-[0.875rem] border rounded-brand-card bg-tl-surface min-h-11 p-4 text-inherit text-start wrap-anywhere [transition:transform_150ms_var(--tl-ease-out),border-color_150ms_ease,background-color_150ms_ease,box-shadow_150ms_ease] not-has-disabled:active:bg-tl-primary-tint not-has-disabled:focus-within:bg-tl-primary-tint not-has-disabled:focus-within:shadow-tl-soft has-checked:bg-tl-primary-tint data-[chosen=true]:bg-tl-primary-tint focus-visible:outline-3 focus-visible:outline-tl-primary-ring focus-visible:outline-offset-2 has-focus-visible:outline-3 has-focus-visible:outline-tl-primary-ring has-focus-visible:outline-offset-2 has-disabled:cursor-not-allowed has-disabled:opacity-55 has-disabled:shadow-none hover:[&:not(:has(:checked),[data-chosen=true],:has(:disabled))]:bg-tl-primary-tint hover:[&:not(:has(:checked),[data-chosen=true],:has(:disabled))]:shadow-tl-soft [[data-choices][aria-busy=true]>&:not([data-picked])]:opacity-60 [[data-choices][aria-busy=true]>&:not([data-picked])]:pointer-events-none',
  {
    variants: {
      invalid: {
        true: 'border-tl-danger',
        false:
          'border-tl-line not-has-disabled:active:border-tl-primary not-has-disabled:focus-within:border-tl-primary has-checked:border-tl-primary data-[chosen=true]:border-tl-primary hover:[&:not(:has(:checked),[data-chosen=true],:has(:disabled))]:border-tl-primary',
      },
    },
    defaultVariants: { invalid: false },
  },
);

export function bookingChoiceClass(className?: string, invalid = false): string {
  return cn(bookingChoiceVariants({ invalid }), className);
}

/** The round icon of a choice card. */
export const bookingChoiceIconClass = 'flex size-12 flex-none items-center justify-center rounded-full bg-tl-tint text-tl-primary';

/** A choice's radio or checkbox. */
export const bookingChoiceInputClass = 'flex-none size-6 mt-0 accent-tl-blue';

/** A card whose button covers it; links inside stay clickable above it. */
export const bookingChoiceStretchClass = "after:content-[''] after:absolute after:inset-0 after:rounded-[inherit] focus-visible:outline-none";

/** The calendar's month arrows. */
export const bookingCalNavClass =
  'inline-flex size-11 items-center justify-center border border-tl-line rounded-full bg-tl-surface text-tl-text [transition:background-color_150ms_ease,border-color_150ms_ease] aria-disabled:opacity-40 aria-disabled:pointer-events-none active:bg-tl-page-soft focus-visible:outline-3 focus-visible:outline-tl-primary-ring focus-visible:outline-offset-2 hover:bg-tl-page-soft';

/**
 * Seven columns have to fit 288px (a 320px screen less the gutters), 41px each. Under 360px the table reaches 12px
 * into each gutter instead, 312px: 44.5px a day, the touch target minimum.
 */
export const bookingCalGridClass = 'tlb-cal-grid w-full below-360:w-[calc(100%+1.5rem)] below-360:max-w-none below-360:-mx-3';

const bookingDayBase =
  'relative flex w-full max-w-12 h-11 mx-auto items-center justify-center border-0 rounded-[12px] text-tl-text text-[0.9375rem] font-semibold tabular-nums no-underline [transition:background-color_150ms_ease,color_150ms_ease,box-shadow_150ms_ease]';

/** Today: a 1px primary ring, and a dot under the number. */
const bookingDayTodayClass = "shadow-tl-today after:content-[''] after:absolute after:bottom-[0.3125rem] after:size-1 after:rounded-full after:bg-current";

/**
 * A calendar day. `off`: not bookable (plain, light); `past` fainter still; `beyond`: past the booking horizon (a dashed
 * edge, so "not open yet" never reads as "closed"); `open`: a link with a light tint; the picked one (aria-current) is
 * the solid primary fill. The tlb-day* names stay as hooks (the tests read them).
 */
export function bookingDayClass(kind: 'blank' | 'open' | 'beyond' | 'off', { today = false, past = false }: { today?: boolean; past?: boolean } = {}): string {
  return cn(
    'tlb-day',
    kind === 'open' && 'tlb-day--open',
    kind === 'off' && 'tlb-day--off',
    bookingDayBase,
    kind === 'off' && 'text-tl-day-off font-normal',
    kind === 'off' && past && 'text-tl-day-past',
    kind === 'beyond' && 'border border-dashed border-tl-day-beyond-border text-tl-day-off font-normal',
    kind === 'open' &&
      'cursor-pointer bg-tl-day-open text-tl-green-dark font-extrabold active:bg-tl-day-open-active focus-visible:outline-3 focus-visible:outline-tl-primary-ring focus-visible:outline-offset-2 aria-[current=true]:bg-tl-primary aria-[current=true]:text-tl-surface aria-[current=true]:font-bold hover:not-aria-[current=true]:bg-tl-day-open-hover',
    today && bookingDayTodayClass,
  );
}

/** The legend's swatches are small copies of the day cells. */
export const bookingSwatchClass = {
  open: 'inline-block flex-none size-4 rounded-[5px] bg-tl-day-open shadow-tl-swatch-open',
  today: 'inline-block flex-none size-4 rounded-[5px] shadow-tl-today',
  beyond: 'inline-block flex-none size-4 rounded-[5px] border border-dashed border-tl-swatch-beyond-border',
} as const;

/** The booking summary (review, done, manage): label and value rows between hairlines. */
export const bookingSummaryRowClass =
  'grid grid-cols-[minmax(4.5rem,7rem)_minmax(0,1fr)] items-baseline gap-3 py-[0.875rem] border-b border-tl-border first:border-t';

export const bookingSummaryTermClass = 'text-tl-muted text-[0.8125rem] font-semibold leading-[1.4]';

export const bookingSummaryValueClass = 'm-0 text-tl-text text-[0.9375rem] font-semibold leading-[1.45]';

/** The chosen slot, kept in sight on the details and code steps. */
export const bookingSlotBarClass =
  'flex items-center justify-between gap-3 mt-5 mb-0 border border-tl-border rounded-brand-control bg-tl-page-soft py-[0.375rem] ps-4 pe-1';

/** One 6px segment per step, filled up to the step reached, each in the brand gradient. */
export const bookingProgressClass = 'flex gap-1 h-[6px] w-full';

export const bookingProgressSegmentClass = 'flex-[1_1_0] rounded-full bg-tl-border data-filled:bg-transparent data-filled:bg-(image:--tl-brand-gradient)';

/** The line above Continue: a hint before a pick, the chosen slot after; one row tall either way. */
export const bookingContinueNoteClass =
  'flex min-h-6 items-center justify-center gap-[0.375rem] mt-0 mx-0 mb-2 text-tl-muted text-[0.875rem] font-semibold leading-6 text-center data-picked:text-tl-text sm:justify-start';

/** Done and manage pages: the booking link, selectable when the clipboard is not available. */
export const bookingLinkFieldClass =
  'w-full min-h-12 border border-tl-line rounded-brand-control bg-tl-surface py-2 px-3 text-[length:max(16px,1rem)] [direction:ltr] text-start select-all';

/** The phone country: flag (or the country code when it cannot load) on a light button. */
export const bookingFlagClass =
  'inline-flex w-6 h-[1.125rem] flex-none items-center justify-center overflow-hidden rounded-[2px] bg-tl-flag-bg shadow-tl-flag text-tl-muted text-[0.625rem] font-bold leading-none [&>img]:size-full [&>img]:object-cover';

export const bookingCountryButtonClass = cn(bookingInputClass, 'flex items-center gap-2 w-auto min-w-[5.75rem] ps-3 pe-2 cursor-pointer text-start');

/** A booking form drops out of the layout, so the sticky action bar's containing block is the whole step, not the short form. */
export const bookingFormClass = 'contents';

/** The bot check never grows past its column (the compact size is chosen below 360px); Cloudflare's status line is muted. */
export const bookingTurnstileClass =
  'max-w-full overflow-hidden [&_iframe]:max-w-full my-2 [&_.turnstile-status-text]:block [&_.turnstile-status-text]:text-sm [&_.turnstile-status-text]:text-tl-muted';

/** The "Checking…" label of a held bot-checked submit: spinner and text. */
export const bookingCheckingLabelClass = 'inline-flex items-center gap-2';
