/**
 * The patient home page (CSS → Tailwind track, batches 4 and C2), at production values: Pages/reports.css
 * + treatment-experience.css + patient-panel.css + form-modal.css + shared/empty-state.css + dark-overrides.css, resolved.
 * Production's dark blankets (every heading, text, link and svg white, every card border .24 white) reach into every
 * descendant tag; they are unlayered there, so here they sit on the two containers as `dark:[&_...]` variants (one class
 * plus one element, which beats a plain utility on the element) and a colour production let win over them is `!`.
 */

export const homePageClass =
  'flex flex-col gap-5 w-full [padding-block:0.25rem_1rem] md:max-w-[1200px] md:mx-auto upto-767:gap-4 dark:bg-pt-surface dark:text-white dark:[&_:is(h1,h2,h3,p,span,li,a,button)]:text-white dark:[&_svg]:text-white';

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

export const homeCardActionsClass = 'flex flex-wrap gap-2 mt-3 dark:bg-pt-surface-subtle dark:text-white';

/** x-ui.empty-state (default size): no reports yet. */
export const homeEmptyClass = 'flex flex-col items-center justify-center text-center w-full py-16 px-5 gap-0';

export const homeEmptyIconWrapClass = 'flex items-center justify-center p-5 rounded-[1rem] bg-tl-empty-icon-surface text-tl-empty-icon-color';

export const homeEmptyTitleClass = 'mt-4 mx-0 mb-0 max-w-[22rem] text-[1rem] font-semibold leading-[1.4] text-tl-empty-title';

export const homeEmptyDescriptionClass = 'mt-1 mx-0 mb-0 max-w-[22rem] text-[0.875rem] leading-[1.45] text-tl-empty-muted';

export const homeAmberBadgeClass =
  'inline-flex items-center gap-[6px] rounded-[999px] py-[4px] px-[12px] text-[0.75rem] font-semibold border border-pt-home-amber-border bg-pt-home-amber-bg text-pt-home-amber-text';


/** Guardian banner and care-team notices, above the page column (siblings in Filament's page content wrapper, gap 2rem). */
export const homeTopClass =
  'flex flex-col gap-8 mb-8 w-full dark:[&_:is(p,span,button)]:text-white dark:[&_svg]:text-white';

export const homeGuardianBannerClass =
  'flex items-center gap-2.5 py-2.5 px-4 mx-auto w-full box-border bg-[#fff7ed] text-[#9a3412] text-[0.8125rem] font-semibold leading-[1.4] rounded-[0.875rem] border border-[#fed7aa] border-s-[3px] border-s-[#f97316] [&_svg]:shrink-0 dark:bg-[#111c34] dark:text-white dark:border-[rgba(255,255,255,0.28)] dark:border-s-[rgba(255,255,255,0.28)] dark:shadow-none';

export const homeNoticesClass = 'flex flex-col gap-2.5 mt-0 mx-auto mb-4 w-full box-border';

export const homeNoticeClass =
  'flex items-start justify-between gap-3.5 py-3.5 px-4 bg-[#f8fafc] rounded-[0.875rem] border border-[#e2e8f0] border-s-[3px] border-s-[#94a3b8] dark:bg-[#111c34] dark:text-white dark:border-[rgba(255,255,255,0.28)] dark:border-s-[rgba(255,255,255,0.28)] dark:shadow-none';

export const homeNoticeBodyClass = 'flex-1 min-w-0';

export const homeNoticeTitleClass = 'mt-0 mx-0 mb-1 text-[0.8125rem] font-semibold text-[#0f172a]';

export const homeNoticeMessageClass = 'm-0 text-[0.8125rem] leading-[1.45] text-[#475569]';

export const homeNoticeDismissClass =
  'shrink-0 border border-[#d1d5db] bg-white text-[#374151] text-[0.75rem] font-semibold rounded-[999px] py-1.5 px-3 cursor-pointer [transition:background_0.15s,border-color_0.15s] hover:bg-[#f9fafb] hover:border-[#cbd5e1] disabled:opacity-60 disabled:cursor-not-allowed';

/** The old modal button (form-modal.css, with the patient overrides): the shape every face shares. `px` is per face, the primary one is wider. */
const tmBtnShape =
  'inline-flex items-center justify-center gap-[0.45rem] h-10 min-h-[48px] py-0 rounded-[0.65rem] text-[0.875rem] font-semibold cursor-pointer w-auto min-w-max whitespace-nowrap no-underline touch-manipulation box-border [transition:background-color_0.15s_ease,color_0.15s_ease,border-color_0.15s_ease] upto-767:w-full upto-767:min-w-0 disabled:opacity-[0.55] disabled:cursor-not-allowed disabled:pointer-events-none dark:text-white';

const tmBtnOutline =
  'px-[1.2rem] border border-[#d1d5db] text-[#374151] dark:bg-[#1e293b] dark:border-[rgba(255,255,255,0.24)] dark:hover:bg-[#161f32] dark:hover:border-pt-border-strong';

const tmBtnFaces = {
  cancel: `${tmBtnOutline} bg-white hover:bg-[#f9fafb]`,
  ghost: `${tmBtnOutline} bg-transparent hover:bg-[#f9fafb] hover:border-[#cbd5e1]`,
  primary:
    'px-5 bg-pt-primary text-white border border-pt-primary hover:bg-pt-primary-dark hover:border-pt-primary-dark dark:border-(--pt-primary-deeper) dark:hover:bg-pt-primary-dark dark:hover:border-pt-primary-dark',
};

/** A button in the page header: never shrinks. */
export const homeButtonClass = (face: keyof typeof tmBtnFaces) => `${tmBtnShape} shrink-0 ${tmBtnFaces[face]}`;

/** A button in a card's action row: the row's buttons share its width (the old therapist card actions rule). */
export const homeCardButtonClass = (face: keyof typeof tmBtnFaces) => `${tmBtnShape} flex-1 ${tmBtnFaces[face]}`;

export type HomeCardStatus = 'approved' | 'pending' | 'declined' | 'waiting';

const cardFaces: Record<HomeCardStatus, string> = {
  approved: 'bg-pt-surface border-[#e2e8f0]',
  pending: 'bg-[#fffbeb] border-[#fcd34d]',
  declined: 'bg-pt-surface-muted border-pt-border opacity-[0.96]',
  waiting: 'bg-[#fafafa] border-[#e2e8f0]',
};

/** The care-team card frame. In dark every face turns the same navy (the status faces are light only). */
export const homeCardClass = (status: HomeCardStatus) =>
  `flex flex-col border rounded-[12px] p-4 min-h-0 overflow-hidden [transition:box-shadow_0.18s_ease,border-color_0.18s_ease] hover:shadow-[0_4px_14px_rgba(15,23,42,0.08)] hover:border-[#cbd5e1] dark:bg-[#111c34] dark:text-white dark:border-[rgba(255,255,255,0.28)] dark:shadow-none dark:hover:bg-[#182744] dark:hover:shadow-none dark:hover:border-[rgba(255,255,255,0.28)] ${cardFaces[status]}`;

/** "Inactive": production's dark blanket paints its border .24 white; the colour is #cbd5e1 over the blanket's white. */
export const homeInactiveBadgeClass =
  'text-[0.75rem] normal-case font-semibold rounded-[999px] py-1 px-[0.625rem] leading-[1.4] text-pt-text-secondary bg-pt-surface-subtle border border-pt-border dark:bg-[#1f2937] dark:text-[#cbd5e1]! dark:border-[rgba(255,255,255,0.24)]';

/** The contact list inside the closed <details>: white in dark (production's blanket names the <ul>). */
export const homeContactListClass = 'list-none m-0 p-0 flex flex-col gap-0 dark:text-white';

export const homeContactItemClass = 'flex items-start gap-2 text-[0.8125rem] leading-[1.45] text-[#475569] [&_svg]:shrink-0';

export const homeContactLinkClass =
  'text-inherit no-underline inline-flex items-center gap-[6px] min-h-[48px] touch-manipulation min-w-0 [word-break:break-word] wrap-anywhere hover:underline focus:underline';

const tagShape =
  'inline-flex items-center py-[5px] px-[10px] rounded-[999px] text-[11px] font-semibold leading-[1.2] border dark:bg-[#1f3354] dark:text-white dark:border-[rgba(255,255,255,0.32)]';

const tagFaces = {
  sky: 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
  amber: 'bg-[#fffbeb] text-[#92400e] border-[#fde68a]',
  muted: 'bg-[#f1f5f9] text-[#64748b] border-[#e2e8f0]',
  countdown: 'bg-[#fff7ed] text-[#9a3412] border-[#fed7aa]',
  expired: 'bg-[#fef2f2] text-[#b91c1c] border-[#fecaca]',
};

export const homeTagClass = (face: keyof typeof tagFaces) => `${tagShape} ${tagFaces[face]}`;

/** x-ui.empty-state, compact (inside a card with no cases). */
export const homeCompactEmptyClass = 'flex flex-col items-center justify-center text-center w-full box-border py-6 px-4 gap-0';

export const homeCompactEmptyTitleClass = 'mt-3 mx-0 mb-0 max-w-[22rem] text-[0.9375rem] font-semibold leading-[1.4] text-tl-empty-title';

export const homeCompactEmptyDescriptionClass = 'mt-1 mx-0 mb-0 max-w-[22rem] text-[0.8125rem] leading-[1.45] text-tl-empty-muted';
