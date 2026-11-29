import { cn } from '@/lib/cn';

/**
 * The profile page's Tailwind classes (was styles/patient/profile.css; CSS → Tailwind track, batch 4). Colours are the
 * --pt-prof-* variables in patient-tokens.css; their dark values carry production's dark-overrides.css. The dark copy
 * stays white through the profile.css rules that remain (the `.pt-prof-page :is(h1, … button)` blanket).
 */

/** Page frame. `pt-prof-page` stays as the hook of the remaining profile.css rules (dark copy, pickers, theme menu). */
export const profilePageClass = 'pt-prof-page flex flex-col gap-5 w-full max-w-none m-0 pt-1 px-0 pb-4 md:max-w-[1200px] md:mx-auto upto-767:gap-4';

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
  'w-full h-11 min-h-[44px] px-[0.85rem] text-[0.875rem] text-pt-prof-input-text bg-pt-prof-input-bg border border-pt-prof-input-border rounded-[0.6rem] outline-none [transition:border-color_0.15s_ease,box-shadow_0.15s_ease] placeholder:text-pt-prof-placeholder [&:hover:not(:focus)]:border-pt-prof-input-border-hover focus:border-pt-prof-input-border-focus focus:shadow-[0_0_0_3px_rgba(14,165,233,0.16)] upto-767:text-[16px]';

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

/* ---- theme selector (the menu keeps its profile.css rules) ---- */
export const themeSelectorClass = 'inline-flex items-center gap-[0.625rem] shrink-0 min-w-0 upto-767:w-full upto-767:items-stretch';

export const themeLabelClass = 'text-[0.75rem] font-semibold tracking-[0.04em] uppercase whitespace-nowrap text-pt-prof-theme-muted upto-960:hidden';

export const themeDropdownClass = 'relative shrink-0 upto-767:w-full';

/** Open or keyboard-focused wins over hover, as production's later rule did. */
export const themeTriggerClass = cn(
  'inline-flex items-center justify-between gap-2 min-w-[8.5rem] h-10 min-h-[44px] ps-[0.875rem] pe-3',
  'border border-pt-panel-input-border rounded-[0.75rem] bg-(image:--pt-prof-theme-trigger-bg) shadow-pt-prof-theme-trigger',
  'text-pt-prof-theme-text text-[0.875rem] font-semibold leading-none cursor-pointer',
  '[transition:border-color_0.15s_ease,box-shadow_0.15s_ease,background-color_0.15s_ease]',
  '[&:hover:not([aria-expanded=true]):not(:focus-visible)]:border-pt-prof-theme-trigger-border-hover',
  '[&:hover:not([aria-expanded=true]):not(:focus-visible)]:shadow-pt-prof-theme-trigger-hover',
  'aria-expanded:outline-none aria-expanded:border-pt-prof-theme-trigger-border-active aria-expanded:shadow-pt-prof-theme-trigger-ring',
  'focus-visible:outline-none focus-visible:border-pt-prof-theme-trigger-border-active focus-visible:shadow-pt-prof-theme-trigger-ring',
  'upto-960:min-w-[7.75rem] upto-767:w-full upto-767:min-w-0 upto-640:h-9 upto-640:px-[0.65rem] upto-640:text-[0.75rem]',
);

export const themeChevronClass =
  'inline-flex flex-none text-pt-prof-theme-muted [transition:transform_0.15s_ease] [[aria-expanded=true]_&]:[transform:rotate(180deg)]';

/* ---- phone and nationality pickers (the open panel keeps its profile.css rules) ---- */
const pickerFocusClass = 'focus:outline-none! focus:border-pt-prof-input-border-focus focus:shadow-[0_0_0_3px_rgba(14,165,233,0.16)]';

/** The dial-code button beside the phone number; full width above it on small phones. */
export const phoneTriggerClass = cn(
  'inline-flex items-center justify-center min-w-[7.25rem] h-full min-h-11 px-3 cursor-pointer',
  'border border-pt-prof-input-border rounded-[0.6rem] bg-pt-prof-input-bg text-pt-prof-input-text text-[0.875rem] leading-[1.4]',
  '[transition:border-color_150ms_ease,box-shadow_150ms_ease,background-color_150ms_ease] upto-430:w-full upto-430:justify-start',
  pickerFocusClass,
);

/** The nationality button, drawn as a field with a chevron (a masked ::after). */
export const nationalityTriggerClass = cn(
  'relative flex items-center justify-start gap-2 w-full h-11 min-w-0 min-h-[44px] ps-[0.85rem] pe-9 cursor-pointer text-start outline-none',
  'border border-pt-prof-input-border rounded-[0.6rem] bg-pt-prof-input-bg text-pt-prof-input-text text-[0.875rem] leading-[1.25]',
  '[transition:border-color_0.15s_ease,box-shadow_0.15s_ease] [&:hover:not(:focus)]:border-pt-prof-input-border-hover',
  pickerFocusClass,
  "after:content-[''] after:absolute after:top-1/2 after:end-3 after:size-4 after:[transform:translateY(-50%)] after:pointer-events-none",
  'after:bg-pt-prof-select-chevron after:[-webkit-mask:var(--pt-prof-chevron-mask)_center/contain_no-repeat] after:[mask:var(--pt-prof-chevron-mask)_center/contain_no-repeat]',
);

export const phoneFlagClass =
  'w-6 h-[1.125rem] rounded-[0.125rem] object-cover flex-none bg-pt-prof-phone-flag-bg shadow-[0_0_0_1px_rgba(15,23,42,0.08)] dark:shadow-[0_0_0_1px_rgba(255,255,255,0.12)]';

export const nationalityFlagClass =
  'w-6 h-[1.125rem] rounded-[2px] object-cover flex-none bg-pt-prof-flag-bg shadow-[0_0_0_1px_rgba(15,23,42,0.12)] dark:shadow-[0_0_0_1px_rgba(255,255,255,0.12)]';

/** The chosen country's name, or the nationality placeholder: one line, cut with an ellipsis. */
export const nationalityValueClass = 'min-w-0 overflow-hidden text-ellipsis whitespace-nowrap text-[0.875rem] leading-[1.25]';

export const phoneFieldErrorClass = 'm-0 text-[0.75rem] leading-[1.25] text-pt-prof-phone-error';
