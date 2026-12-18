import { cva } from 'class-variance-authority';
import { careCardClass, careTitleClass } from './classes';

export const caseSectionHintClass = 'text-[0.875rem] text-(--care-secondary)';

/** Chart.js writes the canvas size inline; production's `!important` fills the 200px box instead. */
export const caseChartCanvasClass = 'block w-full! h-full!';

/* ---- session history ----------------------------------------------------------------------------------------------- */
export const caseSectionHeadingClass = 'flex flex-wrap justify-between items-center gap-2 mb-[0.875rem]';

export const caseSectionLabelClass = careTitleClass + ' [&_svg]:text-(--care-blue)';

/** The table (1200px and up; the cards replace it below). */
export const caseTableWrapClass = 'overflow-x-auto border border-pt-border rounded-[1.125rem] bg-(--care-panel) upto-1199:hidden';

export const caseTheadClass = 'bg-pt-case-thead-bg border-b border-pt-border';

export const caseThClass = 'py-[0.625rem] px-[0.875rem] text-start text-[0.85rem] font-bold text-(--care-secondary) whitespace-nowrap';

/** Row lines between body rows only (production: `tbody tr:first-child td { border-top: none }`). */
export const caseTdClass = 'py-3 px-3 text-(--care-ink) border-t border-t-pt-case-row-border whitespace-nowrap [tr:first-child>&]:border-t-0';

export const caseRowClass = '[&:hover]:bg-pt-case-row-hover';

export const caseExercisesCellClass = 'whitespace-normal max-w-[200px] [word-break:break-word]';

export const caseSessionNumberClass = 'flex items-center text-(--care-secondary) text-[0.83rem] font-semibold mb-1';

export const caseActionGroupClass = 'flex flex-wrap justify-end gap-1 whitespace-normal items-center';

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

/** Payment state uses the patient theme colours in both modes. */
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

export const caseActionButtonClass =
  'inline-flex items-center justify-center gap-1.5 min-h-12 p-2 rounded-xl border border-(--care-line) bg-(--care-panel) text-[0.9rem] font-bold leading-snug text-(--care-blue) cursor-pointer no-underline hover:border-(--care-blue) disabled:opacity-50 disabled:cursor-wait';

export const caseCardExercisesButtonClass = 'col-span-full bg-(--care-tint) border-transparent';

/* Session cards below 1200px. */
export const caseSessionCardsClass = 'hidden upto-1199:grid grid-cols-[repeat(auto-fit,minmax(min(100%,21rem),1fr))] gap-4';

export const caseSessionCardClass = careCardClass;

export const caseSessionCardHeadClass = 'flex flex-wrap items-center justify-between gap-2';

export const caseSessionCardLabelClass = 'block text-[0.875rem] font-bold text-(--care-secondary)';

export const caseSessionCardTitleClass = 'text-[1.1rem] font-extrabold';

export const caseSessionCardDtClass = 'text-[0.875rem] font-semibold text-(--care-secondary)';

export const caseSessionCardDdClass = 'text-[0.95rem] font-semibold wrap-anywhere';

export const caseSessionCardActionsClass = 'grid grid-cols-[repeat(auto-fit,minmax(min(100%,8rem),1fr))] gap-2 pt-3 mt-auto border-t border-(--care-line)';

export const caseScoreTableClass =
  'w-full table-fixed text-(--care-ink) text-[0.87rem] tabular-nums text-center [&_:is(th,td)]:border-t [&_:is(th,td)]:border-(--care-line) [&_:is(th,td)]:px-1 [&_:is(th,td)]:py-2.5 [&_th:first-child]:text-start [&_thead]:text-(--care-secondary)';
