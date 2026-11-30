import { cn } from '@/lib/cn';

/**
 * The profile page's phone (dial code) and nationality pickers: the button and the flag. The open panel is still
 * styles/patient/profile.css.
 */

/* ---- the buttons and flags ---- */
const pickerFocusClass = 'focus:outline-none! focus:border-pt-prof-input-border-focus focus:shadow-[0_0_0_3px_var(--pt-primary-ring)]';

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

/* ---- the open panel: styled by styles/patient/profile.css through these class names ---- */
export type PickerClasses = {
  panel: string;
  search: string;
  options: string;
  option: (divider: boolean) => string;
  main: string;
  meta: string;
};

export const pickerClasses = (_withDial: boolean): PickerClasses => ({
  panel: 'flag-select__panel',
  search: 'flag-select__search',
  options: 'flag-select__options',
  option: (divider) => `flag-select__option${divider ? ' flag-select__option--divider-after' : ''}`,
  main: 'flag-select__option-main',
  meta: 'flag-select__option-meta',
});
