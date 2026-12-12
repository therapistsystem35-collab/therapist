import { cva } from 'class-variance-authority';

/**
 * The patient case page (was styles/patient/case-detail.css; CSS → Tailwind track, batch 4), at production values:
 * Pages/case-detail.css + treatment-experience.css + patient-panel.css + dark-overrides.css, resolved. Colours production
 * spelled out are patient-tokens.css variables ("Case detail"), with their dark values there.
 * and production's dark blanket (every heading, text, link, button and svg white). That blanket is unlayered, so here it is
 * a `dark:[&_...]` variant on the page column (one class plus one element beats a plain utility on the element) and a colour
 * production let win over it is `!`. The exercises modal is in caseModalClasses.ts.
 */

/** The page column; `::after` is production's zero-height modal wrapper (one more flex item, so one more gap). */
export const casePageClass =
  'flex flex-col gap-5 w-full box-border pt-0 pb-4 after:content-[""] md:max-w-[1200px] md:mx-auto upto-767:gap-4 dark:bg-pt-surface dark:text-white dark:[&_:is(h1,h2,h3,h4,h5,h6,p,span,label,strong,b,small,li,dt,dd,th,td,a,button,svg)]:text-white';

/** Production's dark blanket greys these (subtitle, hints, labels) instead of whitening them. */
export const caseDarkMutedClass = 'dark:text-pt-text-muted!';

/** "Newest first": profile.css's portal-wide .pt-section-hint look (it reached this page too), greyed in dark. */
export const caseSectionHintClass = 'mt-1 mx-0 mb-0 text-[0.875rem] text-pt-text-secondary leading-[1.5] dark:text-pt-text-muted!';

/* ---- treatment summary --------------------------------------------------------------------------------------------- */
export const caseSummaryClass = 'grid grid-cols-[1fr_1.3fr] gap-4 p-4 bg-pt-primary-soft border border-pt-primary-border rounded-[14px]';

export const caseSummaryItemClass = 'flex flex-col justify-center gap-1 min-w-0';

/** The second column: a divider on its start side. */
export const caseSummaryItemNextClass = 'ps-4 border-s border-pt-primary-border';

export const caseSummaryValueClass = 'text-[1.75rem] font-bold text-pt-text leading-[1.3]';

/** The latest-session date: the value at 1rem (cn() would drop the line height with the font size, so a full string). */
export const caseSummaryDateClass = 'text-[1rem] font-bold text-pt-text leading-[1.3]';

export const caseSummaryLabelClass = 'text-[0.8125rem] text-pt-text-secondary dark:text-pt-text-muted!';

/* ---- pain progression ---------------------------------------------------------------------------------------------- */
export const caseProgressStatClass =
  'inline-flex flex-col gap-[0.125rem] min-w-[9rem] py-[0.625rem] px-4 border border-pt-border rounded-[10px] bg-pt-surface shadow-pt-case-stat';

export const caseProgressStatValueClass = 'text-[1.375rem] font-bold leading-[1.2] text-pt-text tabular-nums';

export const caseProgressStatLabelClass = 'text-[0.6875rem] font-semibold tracking-[0.04em] uppercase text-pt-text-muted leading-[1.4]';

export const caseProgressSectionClass = 'flex flex-col gap-4';

export const caseProgressStatsClass = 'flex flex-wrap items-center gap-3';

export const caseChartCardClass =
  'pt-4 px-[1.125rem] pb-[1.125rem] border border-pt-border rounded-[12px] bg-pt-surface shadow-pt-case-chart';

export const caseChartLabelClass = 'm-0 mb-[0.125rem] text-[0.8125rem] font-semibold text-pt-case-ink';

export const caseChartSubClass = 'm-0 text-[0.75rem] text-pt-text-muted';

/** Chart.js writes the canvas size inline; production's `!important` fills the 180px box instead. */
export const caseChartCanvasClass = 'block w-full! h-full!';

/* ---- session history ----------------------------------------------------------------------------------------------- */
export const caseSectionHeadingClass = 'flex flex-wrap justify-between items-center gap-2 mb-[0.875rem]';

export const caseSectionLabelClass = 'flex items-center gap-[6px] m-0 text-[1rem] font-bold tracking-[normal] normal-case text-pt-text';

/** The table (1200px and up; the cards replace it below). */
export const caseTableWrapClass = 'overflow-x-auto border border-pt-border rounded-[12px] bg-pt-surface shadow-pt-xs upto-1199:hidden';

export const caseTheadClass = 'bg-pt-case-thead-bg border-b border-pt-border';

export const caseThClass =
  'py-[0.625rem] px-[0.875rem] text-start text-[0.6875rem] font-semibold tracking-[0.04em] uppercase text-pt-text-muted whitespace-nowrap';

/** Row lines between body rows only (production: `tbody tr:first-child td { border-top: none }`). */
export const caseTdClass =
  'py-3 px-[0.875rem] text-pt-case-ink border-t border-t-pt-case-row-border whitespace-nowrap [tr:first-child>&]:border-t-0';

export const caseRowClass = '[&:hover]:bg-pt-case-row-hover';

export const caseExercisesCellClass = 'whitespace-normal max-w-[200px] [word-break:break-word]';

export const caseSessionNumberClass = 'block text-pt-text-muted text-[0.75rem] mb-1';

export const caseActionGroupClass = 'inline-flex flex-wrap justify-end gap-1 items-center';

export const caseSessionDot = cva('inline-block w-2 h-2 rounded-[50%] flex-[0_0_auto] align-middle me-[0.375rem] mb-[0.1em]', {
  variants: {
    tone: {
      red: 'bg-pt-case-dot-red',
      amber: 'bg-pt-case-dot-amber',
      green: 'bg-pt-case-dot-green',
      neutral: 'bg-pt-case-dot-neutral',
    },
  },
});

/** Paid / not paid (the unpaid pulse is off in the patient panel). Production whitens the text in dark. */
export const casePaymentBadge = cva(
  'inline-flex items-center gap-[0.375rem] py-[0.3rem] px-[0.7rem] rounded-[999px] border text-[0.75rem] font-[650] tracking-[0.02em] leading-[1.2] whitespace-nowrap',
  {
    variants: {
      tone: {
        paid: 'border-pt-case-paid-border bg-pt-case-paid-bg text-pt-case-paid-text shadow-pt-case-paid',
        unpaid: 'border-pt-case-unpaid-border bg-pt-case-unpaid-bg text-pt-case-unpaid-text shadow-none',
      },
    },
  },
);

export const casePaymentDot = cva('w-[0.375rem] h-[0.375rem] rounded-[999px] shrink-0', {
  variants: {
    tone: {
      paid: 'bg-pt-case-paid-dot',
      unpaid: 'bg-pt-case-unpaid-dot',
    },
  },
});

/** View report, Download PDF, Exercises. In dark the hover keeps the surface (production's later dark rule). */
export const caseActionButtonClass =
  'inline-flex items-center justify-center gap-[0.375rem] min-w-[44px] min-h-[48px] py-[0.625rem] px-3 rounded-[8px] border border-pt-border bg-pt-surface text-[0.875rem] font-semibold leading-[1.4] text-pt-primary cursor-pointer no-underline transition-[color,border-color,background] duration-150 ease-[ease] [&:hover:not(:disabled)]:border-pt-case-btn-hover-border [&:hover:not(:disabled)]:bg-pt-case-btn-hover-bg disabled:opacity-40 disabled:cursor-not-allowed';

/** The card's Exercises button: a full first row, tinted. */
export const caseCardExercisesButtonClass = 'col-span-full row-[1] bg-pt-case-card-btn-bg border-pt-case-card-btn-border';

/* ---- session cards (below 1200px) ---------------------------------------------------------------------------------- */
export const caseSessionCardsClass = 'hidden upto-1199:flex upto-1199:flex-col upto-1199:gap-4';

export const caseSessionCardClass =
  'flex flex-col gap-4 p-4 border border-pt-case-card-border rounded-[16px] bg-pt-case-card-bg shadow-pt-xs dark:shadow-none';

export const caseSessionCardHeadClass = 'flex items-start justify-between gap-3 upto-767:flex-wrap';

export const caseSessionCardLabelClass = 'block m-0 mb-[0.375rem] text-[0.8125rem] font-bold tracking-[normal] normal-case text-pt-text-secondary';

export const caseSessionCardTitleClass = 'm-0 text-[1.125rem] font-semibold text-pt-text leading-[1.35]';

export const caseSessionCardDtClass =
  'block m-0 mb-[0.2rem] text-[0.8125rem] font-bold tracking-[normal] normal-case text-pt-text-secondary dark:text-pt-text-muted!';

export const caseSessionCardDdClass = 'm-0 text-[1rem] leading-[1.45] text-pt-text-secondary wrap-anywhere';

export const caseSessionCardActionsClass = 'grid grid-cols-[1fr_1fr] items-center gap-2 pt-3 border-t border-pt-border';

/* ---- empty state (x-ui.empty-state, default size; the --tl-empty-* colours) ---------------------------------------- */
export const caseEmptyClass = 'flex flex-col items-center justify-center text-center w-full box-border py-16 px-5';

export const caseEmptyIconWrapClass = 'flex items-center justify-center p-5 rounded-[1rem] bg-tl-empty-icon-surface text-tl-empty-icon-color';

export const caseEmptyTitleClass = 'mt-4 mx-0 mb-0 max-w-[22rem] text-[1rem] font-semibold leading-[1.4] text-tl-empty-title';

export const caseEmptyDescriptionClass = 'mt-1 mx-0 mb-0 max-w-[22rem] text-[0.875rem] leading-[1.45] text-tl-empty-muted';

/* ---- "Download case report" (a queued export here, styled as production's link) ------------------------------------------ */
export const caseDownloadButtonClass =
  'inline-flex items-center gap-1.5 ms-auto py-[0.4375rem] px-[0.875rem] border border-pt-border rounded-[8px] bg-pt-surface text-[0.8125rem] font-semibold text-pt-primary no-underline cursor-pointer whitespace-nowrap [transition:background_0.15s,border-color_0.15s,color_0.15s] [&_svg]:shrink-0 [&:hover:not(:disabled)]:bg-[#ebf4fa] [&:hover:not(:disabled)]:border-pt-primary [&:hover:not(:disabled)]:text-pt-primary-dark disabled:opacity-40 disabled:cursor-not-allowed dark:text-white!';

export const caseDownloadRowClass = 'flex justify-end';
