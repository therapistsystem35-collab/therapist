/** The frame's descendants (and their ::before / ::after) under reduced motion: production's `.pt-prof-page *` rule. */
const reducedMotion = 'motion-reduce:[&_*,&_*::before,&_*::after]:scroll-auto! motion-reduce:[&_*,&_*::before,&_*::after]:animate-none! motion-reduce:[&_*,&_*::before,&_*::after]:transition-none!';

export const profilePageClass = 'pt-prof-page flex flex-col w-full mx-auto pb-4 ' + reducedMotion;

export const profileTitleClass = 'm-0 text-[28px] font-bold tracking-[-0.03em] leading-[1.3] wrap-anywhere text-pt-text upto-767:text-[1.5rem]';

export const profileFormClass = 'pt-settings-form flex flex-col gap-4';

export const profileGridClass = 'grid grid-cols-2 gap-4 upto-640:grid-cols-[minmax(0,1fr)]';

export const profileLabelClass = 'text-[0.78rem] font-semibold text-pt-prof-label';

/** The small grey note after a label ("Optional", the address format). */
export const profileLabelNoteClass = 'text-[0.8125rem] font-normal tracking-[0] normal-case text-pt-prof-text-faint';

export const profileFieldErrorClass = 'm-0 text-[0.875rem] font-medium text-pt-prof-error';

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

/** The password field's eye button, over the input's end edge. */
export const profileEyeClass =
  'pt-eye-btn absolute top-1/2 end-1 flex items-center justify-center w-11 h-11 p-0 border-0 bg-transparent cursor-pointer text-pt-prof-text-faint [transform:translateY(-50%)] [transition:color_0.12s] [&:hover]:text-(color:--pt-prof-eye-hover)';
