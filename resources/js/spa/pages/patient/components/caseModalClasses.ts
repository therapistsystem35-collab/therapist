/**
 * The "Session exercises" modal body of the patient case page (was styles/patient/case-detail.css; CSS → Tailwind track,
 * C2), at production values: Pages/case-detail.css + treatment-experience.css + dark-overrides.css, resolved.
 * Production's dark blanket whitens every text tag and svg in the body, and hard-codes light surfaces in the exercise
 * cards (white text on them, copied as it renders). It is unlayered there, so here it is a `dark:[&_...]` variant on the
 * body (one class plus one element beats a plain utility on the element); a colour that must keep its own dark value
 * repeats it as a `dark:` utility on the element. The dialog frame (`#patient-session-exercises`) is the kit's and is
 * still styled from styles/patient/case-detail.css.
 */

/** The scrolling body: the stable gutter, 0.625rem / 0.75rem block padding, 1.25rem / 1rem inline. */
export const caseModalBodyClass =
  'flex-auto min-h-0 overflow-x-hidden overflow-y-auto [padding-block:0.625rem_0.75rem] [padding-inline:1.25rem_1rem] [scrollbar-gutter:stable] scroll-py-4 dark:text-[#e5e7eb] dark:[&_:is(h1,h2,h3,h4,h5,h6,p,span,label,strong,b,small,li,dt,dd,th,td,a,button,svg)]:text-white';

/** x-ui.empty-state, compact (no session picked, no exercises). */
export const caseModalEmptyClass = 'flex flex-col items-center justify-center text-center w-full box-border py-6 px-4';

export const caseModalEmptyIconWrapClass =
  'flex items-center justify-center p-3 rounded-[0.75rem] bg-tl-empty-icon-surface text-tl-empty-icon-color [&_svg]:block [&_svg]:w-6 [&_svg]:h-6';

export const caseModalEmptyTitleClass = 'mt-3 mx-0 mb-0 max-w-[22rem] text-[0.9375rem] font-semibold leading-[1.4] text-tl-empty-title';

export const caseModalEmptyDescriptionClass = 'mt-1 mx-0 mb-0 max-w-[22rem] text-[0.8125rem] leading-[1.45] text-tl-empty-muted';

export const caseModalDateClass = 'm-0 text-[0.75rem] font-semibold tracking-[0.04em] uppercase text-pt-text-muted';

export const caseModalInfoBlockClass =
  'flex flex-col gap-[0.625rem] py-3 px-[0.875rem] mb-4 rounded-[8px] bg-pt-surface-muted border border-pt-border dark:bg-[#f8fafc]';

export const caseModalInfoFieldClass = 'flex flex-col gap-[0.1875rem]';

export const caseModalInfoLabelClass = 'm-0 text-[0.6875rem] font-bold tracking-[0.06em] uppercase text-pt-text-muted';

export const caseModalInfoTextClass = 'm-0 text-[0.875rem] leading-[1.55] text-pt-case-ink whitespace-pre-wrap wrap-anywhere';

export const caseExerciseCardClass =
  'p-[0.875rem] border border-pt-border rounded-[12px] bg-pt-surface-muted [&+&]:mt-[0.625rem] dark:bg-[#f8fafc]';

export const caseExerciseTitleClass = 'm-0 text-[0.9375rem] font-semibold text-pt-text tracking-[-0.01em]';

export const caseExerciseMetaClass = 'grid grid-cols-[repeat(auto-fill,minmax(7.5rem,1fr))] gap-2 mt-[0.625rem] mx-0 mb-0';

export const caseChipClass = 'min-w-0';

export const caseChipValueBoxClass =
  'flex items-center min-w-0 min-h-[2.25rem] m-0 py-[0.375rem] px-2 border border-pt-border rounded-[10px] bg-pt-surface dark:bg-white dark:border-[#e2e8f0]';

export const caseChipIconClass =
  'inline-flex items-center justify-center w-7 h-7 me-2 rounded-[8px] text-pt-primary bg-(--pt-case-tint) shrink-0 [&_svg]:w-4 [&_svg]:h-4 dark:bg-[#e8f2f8]';

export const caseChipValueClass = 'text-[0.875rem] font-bold text-pt-text leading-none';

export const caseChipUnitClass = 'ms-1 text-[0.75rem] font-semibold text-pt-text-muted leading-none whitespace-nowrap';

export const caseExerciseEquipmentClass =
  'flex items-center gap-1.5 mt-3 mx-0 mb-0 text-[0.8125rem] leading-[1.4] text-pt-text-secondary [&_svg]:w-4 [&_svg]:h-4 [&_svg]:text-pt-text-muted [&_svg]:shrink-0 dark:[&_svg]:text-white';

export const caseExerciseNotesClass = 'mt-3 mx-0 mb-0 text-[0.8125rem] leading-[1.5] text-pt-text-secondary';

export const caseExerciseAttachmentsClass = 'mt-[0.625rem] pt-[0.625rem] border-t border-pt-border dark:border-t-[#e2e8f0]';

export const caseExerciseAttachmentsLabelClass =
  'mt-0 mx-0 mb-1.5 text-[0.6875rem] font-semibold tracking-[0.04em] uppercase text-pt-text-muted';

export const caseExerciseAttachmentsListClass = 'list-none m-0 p-0 flex flex-col gap-1';

const attachmentLink =
  'inline-flex items-center gap-1.5 max-w-full min-h-[44px] p-0 border-0 bg-transparent text-[0.8125rem] font-semibold no-underline cursor-pointer text-start [word-break:break-word] hover:underline';

/** All three links are the brand primary (the video link was sky blue; brand-blue request 2026-11-29); production's dark blanket whitens them, hover too. */
export const caseAttachmentLinkClass = (_kind: 'video' | 'image' | 'file') =>
  `${attachmentLink} text-pt-primary hover:text-pt-primary-dark dark:hover:text-white`;

export const caseAttachmentIconClass = 'w-4 h-4 shrink-0';
