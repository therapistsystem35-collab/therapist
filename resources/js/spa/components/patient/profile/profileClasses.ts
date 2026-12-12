import { cn } from '@/lib/cn';

/**
 * The profile page's Tailwind classes (was styles/patient/profile.css; CSS → Tailwind track, batch 4). Colours are the
 * --pt-prof-* variables in patient-tokens.css; their dark values carry production's dark-overrides.css. The dark copy
 * stays white through the blanket on the page frame (production's `.pt-prof-page :is(h1, … button)` rule).
 */

/** The frame's descendants (and their ::before / ::after) under reduced motion: production's `.pt-prof-page *` rule. */
const reducedMotion = 'motion-reduce:[&_*,&_*::before,&_*::after]:scroll-auto! motion-reduce:[&_*,&_*::before,&_*::after]:animate-none! motion-reduce:[&_*,&_*::before,&_*::after]:transition-none!';

/** In dark every heading, paragraph, label, span, strong, button and icon of the page is white (dark-overrides.css). */
const darkCopy = 'dark:[&_:is(h1,h2,h3,p,span,label,strong,button)]:text-white dark:[&_svg]:text-white';

/** Page frame. `pt-prof-page` is the screenshot harness's hook (no rule reads it). */
export const profilePageClass = `pt-prof-page flex flex-col gap-5 w-full max-w-none m-0 pt-1 px-0 pb-4 md:max-w-[1200px] md:mx-auto upto-767:gap-4 ${darkCopy} ${reducedMotion}`;

export const profileHeaderClass = 'flex flex-col gap-[0.6rem] mb-1 md:flex-row md:items-start md:justify-between md:gap-4';

export const profileTitleClass = 'm-0 text-[28px] font-bold tracking-[-0.03em] leading-[1.3] wrap-anywhere text-pt-text upto-767:text-[1.5rem]';

export const profileSubtitleClass = 'mt-[0.35rem] mx-0 mb-0 text-[1rem] leading-[1.5] text-pt-text-secondary max-w-[70ch]';

/* ---- collapsible card ---- */
export const profileCardClass =
  'w-full overflow-hidden rounded-[1.25rem] border border-pt-prof-card-border bg-pt-prof-card-bg shadow-[0_1px_4px_rgba(15,23,42,0.05)] dark:shadow-none dark:text-white';

export const profileCardToggleClass =
  'flex items-center gap-4 w-full py-5 px-6 border-0 bg-pt-prof-card-bg cursor-pointer text-start text-inherit [&:hover]:bg-pt-prof-card-hover';

export const profileCardIconClass =
  'flex items-center justify-center size-11 shrink-0 rounded-[0.75rem] border border-pt-prof-icon-border bg-pt-prof-icon-bg text-pt-prof-icon';

export const profileCardTitleClass = 'mt-0 mx-0 mb-[3px] text-[1.0625rem] font-bold tracking-[-0.01em] text-pt-prof-title';

export const profileCardSubtitleClass = 'm-0 text-[0.8125rem] text-pt-prof-text-muted';

/** The chevron turns a quarter while open; in Arabic the glyph is mirrored. */
export const profileChevronClass =
  'inline-flex items-center justify-center shrink-0 text-pt-prof-text-faint [transition:transform_200ms_ease] rtl:[&_svg]:[transform:scaleX(-1)]';

export const profileChevronOpenClass = '[transform:rotate(90deg)] text-pt-prof-chevron-open';

/* ---- form ---- */
export const profileFormClass = 'flex flex-col gap-5 p-6';

export const profileGridClass = 'grid grid-cols-4 gap-x-5 gap-y-4 upto-1100:grid-cols-2 upto-640:grid-cols-[1fr]';

export const profileLabelClass = 'text-[0.78rem] font-semibold text-pt-prof-label';

/** The small grey note after a label ("Optional", the address format). */
export const profileLabelNoteClass = 'text-[0.6875rem] font-normal tracking-[0] normal-case text-pt-prof-text-faint';

export const profileFieldErrorClass = 'm-0 text-[0.75rem] font-medium text-pt-prof-error';

/** Text input, select and textarea. Hover leaves the focus border alone, as production's later :focus rule did. */
export const profileInputClass =
  'w-full h-11 min-h-[44px] px-[0.85rem] text-[0.875rem] text-pt-prof-input-text bg-pt-prof-input-bg border border-pt-prof-input-border rounded-[0.6rem] outline-none [transition:border-color_0.15s_ease,box-shadow_0.15s_ease] placeholder:text-pt-prof-placeholder [&:hover:not(:focus)]:border-pt-prof-input-border-hover focus:border-pt-prof-input-border-focus focus:shadow-[0_0_0_3px_var(--pt-primary-ring)] upto-767:text-[16px]';

/** Invalid field: production marks it with !important, over focus and the dark field colours. */
export const profileInputErrorClass = 'border-pt-prof-invalid! shadow-[0_0_0_3px_rgba(239,68,68,0.12)]!';

export const profileSelectClass =
  'cursor-pointer pe-8 appearance-none bg-(image:--pt-prof-select-arrow) bg-no-repeat bg-[position:right_0.75rem_center] rtl:bg-[position:left_0.75rem_center] bg-size-[1rem]';

/** A select still on its disabled placeholder option: grey, while the real options keep the field colour. */
export const profileSelectEmptyClass = 'text-pt-prof-select-empty [&_option:not([disabled])]:text-pt-prof-option-text';

export const profileTextareaClass = 'h-auto min-h-[5.5rem] py-[0.65rem] resize-y leading-[1.5] upto-640:min-h-[44px]';

export const profileDateClass =
  '[&::-webkit-calendar-picker-indicator]:opacity-80 [&::-webkit-calendar-picker-indicator]:cursor-pointer dark:[&::-webkit-calendar-picker-indicator]:[filter:invert(1)_brightness(1.15)]';

export const profileActionsClass = 'flex items-center justify-end gap-3 mt-1 pt-4 border-t border-pt-prof-divider';

/** The sky primary submit button (production's .pt-prof-actions .pt-prof-btn--primary); full width on phones. */
export const profileSubmitClass =
  'inline-flex items-center justify-center gap-[0.45rem] h-10 min-h-[48px] w-auto min-w-[10rem] shrink-0 px-5 rounded-[0.65rem] border border-pt-prof-btn-border bg-pt-prof-btn-bg text-white text-[0.875rem] font-semibold whitespace-nowrap no-underline cursor-pointer touch-manipulation [transition:background-color_0.15s_ease,color_0.15s_ease,border-color_0.15s_ease] [&:hover]:bg-pt-prof-btn-hover-bg [&:hover]:border-pt-prof-btn-hover-border disabled:opacity-[0.55] disabled:cursor-not-allowed disabled:pointer-events-none upto-767:w-full';

/* ---- reminders and appearance ---- */
const preferenceCardClass = 'flex items-center justify-between gap-4 p-4 border border-pt-border rounded-[14px] bg-pt-surface';

export const profileRemindersCardClass = cn(preferenceCardClass, 'mb-4 upto-640:p-3.5');

/** Phones: the card stacks, and rises over the reminders card while the theme menu is open. */
export const profileAppearanceCardClass = cn(
  preferenceCardClass,
  'relative flex-wrap overflow-visible upto-767:flex-col upto-767:items-stretch upto-767:gap-3 upto-767:has-[[aria-expanded=true]]:z-50',
);

export const profileSectionTitleClass = 'flex items-center gap-2 m-0 text-[0.9375rem] font-bold tracking-[-0.01em] text-pt-prof-section-title';

export const profileSwitchClass =
  'relative shrink-0 w-12 h-7 p-0 border-0 rounded-[999px] bg-pt-prof-switch-off cursor-pointer [transition:background_0.15s] aria-checked:bg-pt-primary disabled:opacity-60 disabled:cursor-wait upto-640:w-[3.25rem] upto-640:h-8';

export const profileSwitchKnobClass =
  'absolute top-[0.1875rem] start-[0.1875rem] size-[1.375rem] rounded-[50%] bg-white [transition:transform_0.15s] ltr:[[aria-checked=true]_&]:[transform:translateX(1.25rem)] rtl:[[aria-checked=true]_&]:[transform:translateX(-1.25rem)] upto-640:size-[1.625rem]';

/** The password field's eye button, over the input's end edge. */
export const profileEyeClass =
  'pt-eye-btn absolute top-1/2 end-1 flex items-center justify-center w-11 h-11 p-0 border-0 bg-transparent cursor-pointer text-pt-prof-text-faint [transform:translateY(-50%)] [transition:color_0.12s] [&:hover]:text-(color:--pt-prof-eye-hover)';

/** The grey line under a section title (reminders, appearance); dark keeps its own colour over the white blanket. */
export const profileHintClass = 'mt-1 mx-0 mb-0 text-[0.875rem] leading-[1.5] text-pt-text-secondary dark:text-(color:--pt-prof-hint-dark)!';

