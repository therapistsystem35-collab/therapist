/**
 * The patient home page (was styles/patient/home.css; CSS → Tailwind track, batch 4), at production values: Pages/reports.css
 * + treatment-experience.css + patient-panel.css + shared/empty-state.css + dark-overrides.css, resolved. home.css keeps the
 * parts the screenshot harness cannot render (guardian banner, care team notices, pending/declined/waiting cards, the
 * .tm-btn faces, tags, the compact empty state) and production's dark blankets (every heading, text, link and svg white,
 * every card border .24 white). Those blankets are unlayered, so a colour production let win over them is `!` here.
 * `pt-home` and `pt-therapist-card-actions` stay as hooks of those rules.
 */

export const homePageClass =
  'pt-home flex flex-col gap-5 w-full [padding-block:0.25rem_1rem] md:max-w-[1200px] md:mx-auto upto-767:gap-4 dark:bg-pt-surface dark:text-white';

export const homeStatsClass = 'grid grid-cols-3 gap-0 border border-pt-border rounded-[14px] bg-pt-surface-muted py-4 px-0';

export const homeStatClass = 'px-3 not-first:border-s not-first:border-pt-home-stat-divider dark:bg-pt-surface-subtle dark:text-white';

export const homeStatValueClass = 'm-0 text-[1.5rem] font-bold tabular-nums tracking-[-0.02em] text-pt-text leading-none';

export const homeStatLabelClass = 'mt-[0.35rem] mx-0 mb-0 text-[12px] font-medium leading-[1.4] text-pt-text-secondary dark:text-pt-text-muted!';

export const homeSectionLabelClass =
  'flex items-center gap-[8px] m-0 text-[1rem] font-bold normal-case tracking-[normal] text-pt-text [&_svg]:shrink-0 [&_svg]:w-[20px] [&_svg]:h-[20px]';

export const homeTherapistGridClass = 'grid gap-3 grid-cols-[repeat(auto-fit,minmax(min(100%,20rem),1fr))]';

export const homeCardPanelClass = 'flex flex-1 flex-col mt-0 p-0 rounded-[10px] border-none bg-transparent gap-0 dark:bg-pt-surface-subtle dark:text-white';

export const homeCardNameClass = 'm-0 text-[1.0625rem] font-semibold text-pt-text leading-[1.3] tracking-[-0.02em] [word-break:break-word] wrap-anywhere';

/** Production's dark `.pt-therapist-card *` border blanket loses to this badge's border (!important there too). */
export const homeActiveBadgeClass =
  'text-[0.75rem] normal-case font-semibold rounded-[999px] py-1 px-[0.625rem] leading-[1.4] bg-pt-badge-success-bg text-pt-badge-success-text border border-pt-badge-success-border!';

export const homeCardTypeClass = 'mt-[2px] mx-0 mb-0 text-[0.875rem] font-normal text-pt-text-muted! leading-[1.4]';

export const homeCaseCountClass =
  'flex items-center gap-[8px] mt-3 py-2 text-[0.8125rem] font-semibold text-pt-text-secondary [&_svg]:shrink-0 [&_svg]:text-pt-text-muted';

export const homeCardActionsClass = 'pt-therapist-card-actions flex flex-wrap gap-2 mt-3 dark:bg-pt-surface-subtle dark:text-white';

/** x-ui.empty-state (default size): no reports yet. */
export const homeEmptyClass = 'flex flex-col items-center justify-center text-center w-full py-16 px-5 gap-0';

export const homeEmptyIconWrapClass = 'flex items-center justify-center p-5 rounded-[1rem] bg-tl-empty-icon-surface text-tl-empty-icon-color';

export const homeEmptyTitleClass = 'mt-4 mx-0 mb-0 max-w-[22rem] text-[1rem] font-semibold leading-[1.4] text-tl-empty-title';

export const homeEmptyDescriptionClass = 'mt-1 mx-0 mb-0 max-w-[22rem] text-[0.875rem] leading-[1.45] text-tl-empty-muted';

export const homeAmberBadgeClass =
  'inline-flex items-center gap-[6px] rounded-[999px] py-[4px] px-[12px] text-[0.75rem] font-semibold border border-pt-home-amber-border bg-pt-home-amber-bg text-pt-home-amber-text';
