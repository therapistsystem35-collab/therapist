/**
 * The therapist detail page (was styles/patient/therapist-detail.css; CSS → Tailwind track, batch 4), at production values:
 * the Filament Patient page's therapist-detail.css + treatment-experience.css + dark-overrides.css, resolved. Colours that
 * production forced in dark switch in patient-tokens.css; the rest is `dark:` here. `td-page` and `td-empty` stay as hooks of
 * the rules left in therapist-detail.css (the contact links' dark colour, the empty state's variables).
 */

export const therapistPageClass = 'td-page flex flex-col gap-5 w-full [padding-block:0_1rem] md:max-w-[1200px] md:mx-auto upto-767:gap-4';

export const contactDetailsClass = 'mt-[-0.75rem] text-pt-text-secondary min-w-0';

export const sectionLabelClass = 'flex items-center gap-[6px] m-0 text-[1rem] font-bold tracking-[normal] normal-case text-pt-text dark:text-white';

/** Heroicons v2 outline "folder", masked so it draws in currentColor. */
export const folderIconClass =
  'block shrink-0 bg-current [-webkit-mask:var(--pt-folder-icon)_center/100%_100%_no-repeat] [mask:var(--pt-folder-icon)_center/100%_100%_no-repeat]';

export const groupHeadingClass = 'flex items-center gap-2 mt-4 mx-0 mb-3 text-pt-text text-[0.9375rem] font-semibold dark:text-white';

export const groupCountClass = 'text-pt-text-muted text-[0.875rem] dark:text-white';

export const caseCardClass =
  'flex flex-col items-stretch justify-between gap-3 flex-[1_1_16rem] max-w-full min-w-[min(100%,15rem)] p-4 bg-pt-surface border border-pt-border rounded-[0.75rem] shadow-pt-xs text-pt-td-card-text [transition:border-color_0.18s,box-shadow_0.18s] [&:hover]:border-pt-td-card-hover-border [&:hover]:shadow-[0_4px_14px_rgba(15,23,42,0.08)] upto-640:flex-[1_1_100%] upto-640:gap-[0.875rem]';

export const caseTitleClass = 'm-0 text-[1.0625rem] font-semibold leading-[1.3] text-pt-text wrap-anywhere dark:text-white';

export const caseMetaClass = 'mt-1 mx-0 mb-0 text-[0.875rem] leading-[1.6] text-pt-text-secondary dark:text-pt-text-muted';

/** Production's ghost button with the patient override on top (soft primary). */
export const caseButtonClass =
  'inline-flex items-center justify-center gap-[0.45rem] shrink-0 w-full min-w-max min-h-[48px] py-0 px-3 border border-pt-td-btn-border rounded-[0.65rem] bg-pt-td-btn-bg text-pt-td-btn-text text-[0.9375rem] font-semibold whitespace-nowrap no-underline cursor-pointer touch-manipulation [transition:background-color_0.15s_ease,color_0.15s_ease,border-color_0.15s_ease] [&:hover]:bg-pt-td-btn-hover-bg [&:hover]:border-pt-td-btn-hover-border';

/** Empty state (x-ui.empty-state, default size); its colours are the --td-empty-* variables. */
export const emptyClass = 'td-empty flex flex-col items-center justify-center text-center w-full py-16 px-5';

export const emptyIconWrapClass = 'flex items-center justify-center p-5 rounded-[1rem] bg-td-empty-icon-surface text-td-empty-icon-color';

export const emptyTitleClass = 'mt-4 mx-0 mb-0 max-w-[22rem] text-[1rem] font-semibold leading-[1.4] text-td-empty-title dark:text-white';

export const emptyDescriptionClass = 'mt-1 mx-0 mb-0 max-w-[22rem] text-[0.875rem] leading-[1.45] text-td-empty-muted dark:text-white';
