import { cn } from '@/lib/cn';

/**
 * The profile page's phone (dial code) and nationality pickers: the button, the flag and the open panel.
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

/* ---- the open panel (was styles/patient/profile.css). The flag-select__* names stay as hooks. ----
 * The option list uses [overflow-y:auto] on purpose: the screenshot harness's fitHeight stretches any element whose class
 * attribute contains "overflow-y-auto". Colours are --pt-prof-pick-* (light and dark values in patient-tokens.css). */
export type PickerClasses = {
  panel: string;
  search: string;
  options: string;
  option: (divider: boolean) => string;
  main: string;
  meta: string;
};

const panelBase =
  'flag-select__panel absolute overflow-hidden bg-(color:--pt-prof-pick-bg) dark:text-white';
const phonePanel = `${panelBase} z-40 top-[calc(100%+0.375rem)] start-0 w-[min(22rem,calc(100vw-2rem))] border border-(color:--pt-prof-pick-phone-border) rounded-[0.75rem] [box-shadow:0_18px_38px_rgba(15,23,42,0.18)]`;
const nationalityPanel = `${panelBase} z-60 top-[calc(100%+0.25rem)] end-0 start-auto w-full min-w-[min(22rem,calc(100vw-2rem))] border border-(color:--pt-prof-pick-border) rounded-[0.5rem] [box-shadow:0_16px_36px_rgba(15,23,42,0.12)]`;

const searchBase = 'flag-select__search w-full border-none [border-bottom-style:solid] border-b outline-none bg-(color:--pt-prof-pick-bg) border-(color:--pt-prof-pick-edge)';
const phoneSearch = `${searchBase} border-b-(color:--pt-prof-pick-phone-line) min-h-11 rounded-none px-3 py-2.5 text-(color:--pt-prof-pick-phone-ink)`;
const nationalitySearch = `${searchBase} border-b-(color:--pt-prof-pick-line) h-11 min-h-[44px] px-[0.85rem] py-0 text-[0.875rem] text-(color:--pt-prof-pick-ink)`;

const optionBase =
  'flag-select__option flex items-center gap-2 w-full border-none border-(color:--pt-prof-pick-edge) bg-(color:--pt-prof-pick-opt-bg) text-start cursor-pointer hover:outline-none focus:outline-none';
const phoneOption = `${optionBase} px-3 py-2.5 text-(color:--pt-prof-pick-phone-ink) hover:bg-(color:--pt-prof-pick-phone-hover) focus:bg-(color:--pt-prof-pick-phone-hover) aria-selected:bg-(color:--pt-prof-pick-phone-hover)`;
const nationalityOption = `${optionBase} min-h-[44px] px-[0.85rem] py-[0.55rem] text-[0.875rem] text-(color:--pt-prof-pick-ink) hover:bg-(color:--pt-prof-pick-nat-hover) focus:bg-(color:--pt-prof-pick-nat-hover)`;
const dividerAfter = 'flag-select__option--divider-after [border-bottom-style:solid] border-b border-b-(color:--pt-prof-pick-divider) mb-[0.2rem]';

export const pickerClasses = (withDial: boolean): PickerClasses => ({
  panel: withDial ? phonePanel : nationalityPanel,
  search: withDial ? phoneSearch : nationalitySearch,
  options: 'flag-select__options max-h-64 [overflow-y:auto]',
  option: (divider) => `${withDial ? phoneOption : nationalityOption}${divider ? ` ${dividerAfter}` : ''}`,
  main: 'flag-select__option-main min-w-0 flex-auto overflow-hidden text-ellipsis whitespace-nowrap',
  meta: 'flag-select__option-meta whitespace-nowrap text-(color:--pt-prof-pick-meta)',
});
