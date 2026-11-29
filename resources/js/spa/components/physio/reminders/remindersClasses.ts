import { cva } from 'class-variance-authority';
import { cn } from '@/lib/cn';
import type { CHIP_TONE } from './remindersFormat';

/**
 * The physio WhatsApp reminders page's parts (was styles/reminders-skin.css, ported 1:1 to Tailwind in the CSS → Tailwind
 * track, batch 3). Colours are the --physio-* / --rm-* variables reminders-skin.css still declares on .rm-page
 * (`*-physio-*`, `*-rm-*`). Content-width steps are the `rm-cards:` (rm-page container <= 54rem: a card per reminder)
 * and `rm-phone:` (<= 30rem) variants declared there. Hover rules use `[&:hover]:` because the old rules had no
 * (hover: hover) guard. Names kept as plain hooks because tests read them: rm-page__title, rm-tabs, rm-range,
 * rm-range__opt, rm-filter, rm-filter--alert, rm-chip, rm-chip--<tone>, rm-bar, rm-bar__seg, rm-toggle, rm-action,
 * rm-item, rm-tracker, rm-step, rm-step--reached, rm-group, tl-feature-lock__title, tl-feature-lock__badge.
 */

export type ChipTone = (typeof CHIP_TONE)[keyof typeof CHIP_TONE];

/** Colour fades on the page's controls (tabs, range, filters, timeline toggle). */
const colorFade = '[transition:background-color_0.15s_ease,color_0.15s_ease,border-color_0.15s_ease]';

/** Keyboard focus on every control of the page. */
export const focusRingClass = 'focus-visible:outline-2 focus-visible:outline-physio-primary focus-visible:outline-offset-2';

/** Visually hidden, still read out. */
export const srOnlyClass = 'absolute w-px h-px p-0 -m-px overflow-hidden [clip:rect(0,0,0,0)] whitespace-nowrap [border:0]';

/** No transitions or animations anywhere on the page when the system asks for reduced motion (arbitrary variants: `before:` would add content and create pseudo-elements). */
const reducedMotion =
  'motion-reduce:[&_*]:[transition:none]! motion-reduce:[&_*]:[animation:none]! motion-reduce:[&_*::before]:[transition:none]! motion-reduce:[&_*::before]:[animation:none]! motion-reduce:[&_*::after]:[transition:none]! motion-reduce:[&_*::after]:[animation:none]!';

/** The page root: the rm-page container every content-width step queries. */
export const pageClass = cn('rm-page @container/rm-page font-sans flex flex-col gap-(--rm-gap) min-w-0 text-physio-text', reducedMotion);

export const headerClass = 'flex flex-col items-start gap-3 md:flex-row md:items-end md:justify-between md:gap-4';
export const titleClass = 'rm-page__title m-0 text-[28px] font-bold tracking-[-0.03em] leading-[1.25] text-physio-text';
export const subtitleClass = 'm-0 mt-[0.35rem] max-w-[70ch] text-[0.93rem] leading-[1.5] text-physio-muted';

/** Past / Upcoming. Always at the header's end (the old phone stretch lost to the header rule's higher specificity). */
export const tabsClass =
  'rm-tabs inline-flex self-end gap-[2px] p-[3px] rounded-[10px] border border-physio-border bg-physio-table-head scroll-mt-20';

const tabVariants = cva(
  cn(
    'min-h-(--rm-touch) py-[0.4rem] px-[1.1rem] border border-transparent rounded-[8px] bg-transparent text-physio-muted text-(length:--physio-font-sm) font-semibold cursor-pointer [&:hover]:text-physio-text rm-phone:flex-[1_1_0]',
    colorFade,
    focusRingClass,
  ),
  { variants: { active: { true: 'bg-physio-surface border-physio-border text-rm-blue-ink [box-shadow:var(--rm-shadow)]', false: '' } } },
);
export const tabClass = (active: boolean) => cn(tabVariants({ active }));

export const noticeClass =
  'flex items-start gap-3 py-[0.85rem] px-4 rounded-rm border border-[color:color-mix(in_srgb,var(--rm-amber)_35%,transparent)] bg-rm-amber-soft text-physio-text';
export const noticeIconClass = 'shrink-0 w-5 h-5 mt-[0.1rem] text-rm-amber';
export const noticeTitleClass = 'm-0 font-semibold text-(length:--physio-font-base)';
export const noticeBodyClass = 'm-0 mt-[0.2rem] text-(length:--physio-font-sm) leading-[1.5] text-physio-muted';

export const panelClass =
  'relative flex flex-col gap-[0.85rem] min-w-0 py-[1.1rem] px-[1.2rem] rounded-[0.875rem] border border-physio-border bg-physio-surface [box-shadow:var(--rm-shadow)] rm-phone:p-[0.85rem]';
export const toolbarClass = 'flex flex-wrap items-center justify-between gap-[0.75rem_1rem] min-w-0';
export const searchClass = 'relative flex-[1_1_16rem] min-w-0 max-w-96 rm-phone:basis-full rm-phone:max-w-none';
export const searchIconClass = 'absolute start-[0.6rem] top-1/2 w-4 h-4 [transform:translateY(-50%)] text-physio-muted pointer-events-none';
export const searchInputClass =
  'w-full min-h-(--rm-touch) py-[0.35rem] px-[0.6rem] ps-8 rounded-physio-sm border border-tl-panel-input-border bg-tl-panel-input-bg text-tl-panel-input-text text-(length:--physio-font-sm) touch-only:text-[16px]';

/** Past date range: a small segmented control, styled like the tabs; on phone content it spans the row. */
export const rangeClass =
  'rm-range inline-flex flex-none gap-[2px] p-[2px] rounded-[10px] border border-physio-border bg-physio-table-head rm-phone:flex-[1_1_100%]';
const rangeOptionVariants = cva(
  cn(
    'rm-range__opt min-h-[calc(var(--rm-touch)_-_6px)] py-1 px-[0.7rem] border border-transparent rounded-[8px] bg-transparent text-physio-muted text-(length:--physio-font-xs) font-semibold leading-[1.4] whitespace-nowrap cursor-pointer rm-phone:flex-[1_1_0] rm-phone:px-[0.4rem]',
    colorFade,
    focusRingClass,
  ),
  { variants: { active: { true: 'bg-physio-surface border-physio-border text-rm-blue-ink [box-shadow:var(--rm-shadow)]', false: '[&:hover]:text-physio-text' } } },
);
export const rangeOptionClass = (active: boolean) => cn(rangeOptionVariants({ active }));

/** Status filters; on phone content one scrollable line rather than a wrapped block. */
export const filtersClass =
  'flex flex-wrap gap-[6px] min-w-0 rm-phone:flex-[1_1_100%] rm-phone:flex-nowrap rm-phone:overflow-x-auto rm-phone:py-[2px] rm-phone:[scrollbar-width:none] rm-phone:[&::-webkit-scrollbar]:hidden';
const filterVariants = cva(
  cn(
    'rm-filter inline-flex items-center flex-none gap-[0.4rem] min-h-(--rm-touch) py-1 px-[0.8rem] border border-physio-border rounded-rm-pill bg-physio-surface text-physio-muted text-(length:--physio-font-xs) font-semibold leading-[1.4] whitespace-nowrap cursor-pointer',
    colorFade,
    focusRingClass,
  ),
  {
    variants: {
      active: {
        true: 'border-[color:color-mix(in_srgb,var(--rm-blue)_55%,var(--physio-border))] bg-rm-blue-soft text-rm-blue-ink',
        false: '[&:hover]:border-[color:color-mix(in_srgb,var(--physio-muted)_45%,var(--physio-border))] [&:hover]:text-physio-text',
      },
    },
  },
);
export const filterClass = (active: boolean, alert: boolean) => cn(filterVariants({ active }), alert && 'rm-filter--alert');

/** The count pill: red on Not delivered with rows, amber on No confirmation (a warning, not a failure), blue when chosen. */
export function filterCountClass(active: boolean, tone: 'alert' | 'warn' | null): string {
  const colours =
    tone === 'warn'
      ? 'bg-rm-amber-soft text-rm-amber'
      : tone === 'alert'
        ? 'bg-rm-red-soft text-rm-red'
        : active
          ? 'bg-[color:color-mix(in_srgb,var(--rm-blue)_18%,transparent)] text-rm-blue-ink'
          : 'bg-rm-muted-soft text-rm-muted-ink';

  return cn('min-w-[1.35rem] py-0 px-[0.4rem] rounded-rm-pill text-[0.6875rem] leading-[1.6] text-center tabular-nums', colours);
}

/** Text links in the empty states. */
export const emptyLinkClass = cn(
  'min-h-(--rm-touch) py-[0.35rem] px-2 [border:0] bg-transparent text-physio-primary text-(length:--physio-font-sm) font-semibold underline underline-offset-3 cursor-pointer [&:hover]:text-physio-primary-hover',
  focusRingClass,
);

export const tableSectionClass = 'relative data-[busy=true]:opacity-60 data-[busy=true]:[transition:opacity_0.15s_ease]';
/** Wide content: a bordered, scrolling table. Card content: no frame, each reminder is its own card. */
export const tableWrapClass = 'overflow-x-auto border border-physio-border rounded-rm rm-cards:overflow-visible rm-cards:[border:0] rm-cards:rounded-none';
export const tableWrapLoadingClass = cn(tableWrapClass, 'min-h-40');
export const tableClass =
  'w-full border-collapse table-fixed text-(length:--physio-font-sm) rm-cards:flex rm-cards:flex-col rm-cards:gap-[10px] rm-cards:table-auto';
export const captionClass = srOnlyClass;
export const theadClass = 'rm-cards:absolute rm-cards:w-px rm-cards:h-px rm-cards:p-0 rm-cards:-m-px rm-cards:overflow-hidden rm-cards:[clip:rect(0,0,0,0)] rm-cards:whitespace-nowrap rm-cards:[border:0]';
export const headRowClass = 'rm-cards:block';

/** A head cell: muted caps on the table head colour. */
const thBase =
  'py-[0.6rem] px-[0.85rem] bg-physio-table-head text-physio-muted text-(length:--physio-font-xs) font-semibold tracking-[0.04em] text-start uppercase';
export const colHeadClass = (width: 'patient' | 'appt' | 'status') =>
  cn(thBase, '[border-block-end:1px_solid_var(--physio-border)]', width === 'patient' && 'w-[26%]', width === 'appt' && 'w-[24%]');

/** One line between reminders and day groups, none under the last one; card content draws cards instead. */
const groupDivider = '[tbody+tbody>tr:first-child>&]:[border-block-start:1px_solid_var(--physio-border)] rm-cards:[tbody+tbody>tr:first-child>&]:[border-block-start:0]';

/** Upcoming day heading; between cards a plain label. */
export const groupBodyClass = 'rm-group rm-cards:block';
export const groupRowClass = 'rm-cards:block';
export const groupHeadClass = cn(
  thBase,
  'py-[0.4rem] text-physio-text text-[0.6875rem] tracking-[0.06em]',
  groupDivider,
  'rm-cards:block rm-cards:p-[6px_2px_0] rm-cards:bg-transparent rm-cards:text-physio-muted',
);

export const itemBodyClass = 'rm-item rm-cards:block rm-cards:overflow-hidden rm-cards:border rm-cards:border-physio-border rm-cards:rounded-(--physio-radius-md) rm-cards:bg-physio-surface';

/** Three-line card on narrow content: name and chip; appointment and place; progress, latest event and the toggle. A problem adds a fourth line. */
export const rowClass =
  "rm-cards:grid rm-cards:grid-cols-[minmax(0,1fr)_auto] rm-cards:[grid-template-areas:'patient_chip'_'appt_appt'_'meta_toggle'_'alert_toggle'] rm-cards:items-center rm-cards:gap-[0_12px] rm-cards:p-[12px_14px] rm-phone:p-[10px_12px]";

const tdBase = 'py-[0.6rem] px-[0.85rem] align-middle wrap-anywhere rm-cards:block';
const rowCell = cn(
  tdBase,
  groupDivider,
  '[transition:background-color_0.15s_ease] [.rm-item:hover_&]:bg-physio-table-hover rm-cards:p-0 rm-cards:bg-transparent rm-cards:[.rm-item:hover_&]:bg-transparent',
);
export const patientCellClass = cn(rowCell, 'rm-cards:[grid-area:patient] rm-cards:min-w-0 rm-cards:text-(length:--physio-font-base)');
export const appointmentCellClass = cn(
  rowCell,
  'rm-cards:[grid-area:appt] rm-cards:mt-[4px] rm-cards:flex rm-cards:flex-wrap rm-cards:items-baseline rm-cards:gap-[0_0.4rem] rm-cards:min-w-0 rm-cards:text-physio-muted',
);
export const statusCellClass = cn(rowCell, 'rm-cards:contents');

export const nameClass = cn('font-semibold text-physio-text no-underline rounded-[4px]', focusRingClass);
export const nameLinkClass = cn(nameClass, '[&:hover]:text-physio-primary [&:hover]:underline [&:hover]:underline-offset-3');
export const appointmentTimeClass = 'whitespace-nowrap rm-phone:whitespace-normal';
export const locationClass = "block mt-[0.1rem] text-(length:--physio-font-xs) text-physio-muted rm-cards:m-0 rm-cards:before:content-['·'] rm-cards:before:me-[0.4rem]";

export const statusClass = 'flex flex-wrap items-center gap-[0.35rem_0.6rem] min-w-0 rm-cards:contents';

const chipTone: Record<ChipTone, string> = {
  neutral: 'bg-rm-muted-soft text-rm-muted-ink',
  amber: 'bg-rm-amber-soft text-rm-amber',
  blue: 'bg-rm-blue-soft text-rm-blue-ink',
  teal: 'bg-rm-teal-soft text-rm-teal',
  green: 'bg-rm-green-soft text-rm-green',
  red: 'bg-rm-red-soft text-rm-red',
};
/** The label chip (rm-chip rm-chip--<tone> stay as hooks). */
export const chipClass = (tone: ChipTone) =>
  cn(
    'rm-chip',
    `rm-chip--${tone}`,
    'inline-flex items-center flex-none py-[0.15rem] px-[0.6rem] rounded-rm-pill text-(length:--physio-font-xs) font-semibold leading-[1.5] whitespace-nowrap rm-cards:[grid-area:chip] rm-cards:[justify-self:end]',
    chipTone[tone],
  );

export const metaClass =
  'inline-flex items-center gap-[0.55rem] flex-[0_1_auto] min-w-0 text-(length:--physio-font-xs) text-physio-muted rm-cards:[grid-area:meta] rm-cards:mt-[4px] rm-phone:flex-col rm-phone:items-stretch rm-phone:gap-[0.3rem]';
export const latestClass = 'min-w-0 text-(length:--physio-font-sm) truncate';
export const barClass = 'rm-bar inline-flex flex-none gap-[3px] w-24 rm-phone:w-full rm-phone:max-w-56';

const segmentFill = { reached: 'bg-rm-blue', problem: 'bg-rm-red', waiting: 'bg-rm-amber', idle: 'bg-rm-bar-idle' } as const;
export const barSegmentClass = (segment: keyof typeof segmentFill) => cn('rm-bar__seg flex-[1_1_0] h-[4px] rounded-[2px]', segmentFill[segment]);

/** Opens the Past timeline; on cards it spans the meta and alert rows, a negative margin keeps a lone meta row from stretching. */
export const toggleClass = cn(
  'rm-toggle inline-flex items-center justify-center flex-none min-w-(--rm-touch) min-h-(--rm-touch) ms-auto p-0 border border-transparent rounded-physio-sm bg-transparent text-physio-muted cursor-pointer',
  colorFade,
  '[&:hover]:border-physio-border [&:hover]:bg-physio-surface [&:hover]:text-physio-text aria-expanded:border-physio-border aria-expanded:bg-physio-surface aria-expanded:text-physio-text',
  focusRingClass,
  'rm-cards:[grid-area:toggle] rm-cards:self-center rm-cards:[justify-self:end] rm-cards:m-0 rm-cards:my-[calc((var(--rm-touch)_-_24px)_/_-2)]',
);
export const toggleIconClass = (open: boolean) => cn('w-[1.1rem] h-[1.1rem] [transition:transform_0.2s_ease]', open && '[transform:rotate(180deg)]');

export const alertClass = 'flex basis-full flex-wrap items-baseline gap-[0.15rem_0.75rem] min-w-0 rm-cards:[grid-area:alert] rm-cards:mt-[6px]';
export const hintClass = (amber: boolean) => cn('m-0 text-(length:--physio-font-sm) leading-[1.45]', amber ? 'text-rm-amber' : 'text-rm-red');
export const actionClass = cn(
  'rm-action text-(length:--physio-font-sm) font-semibold text-physio-primary underline underline-offset-3 rounded-[4px] whitespace-nowrap [&:hover]:text-physio-primary-hover touch-only:inline-flex touch-only:items-center touch-only:min-h-(--rm-touch)',
  focusRingClass,
);

/** The Past timeline under a row. */
export const detailRowClass = 'rm-cards:block';
export const detailCellClass =
  'py-[0.85rem] px-[0.85rem] align-middle wrap-anywhere [border-block-start:1px_dashed_var(--physio-border)] bg-physio-surface-muted rm-cards:block rm-cards:p-[12px_14px] rm-phone:p-[10px_12px]';
/** Four steps in a row; on card content one step per line, time at the end. */
export const trackerClass = 'rm-tracker grid grid-cols-4 max-w-[520px] m-0 p-0 list-none rm-cards:flex rm-cards:flex-col rm-cards:gap-[0.6rem] rm-cards:max-w-none';

export type StepState = 'idle' | 'reached' | 'problem' | 'waiting';
const stepState: Record<StepState, string> = {
  idle: '',
  reached: '[--rm-step-color:var(--rm-blue)] text-physio-text',
  problem: '[--rm-step-color:var(--rm-red)] text-rm-red',
  waiting: '[--rm-step-color:var(--rm-amber)] text-rm-amber',
};
/** The connector from the previous step's dot to this one. */
const stepConnector =
  "[.rm-step+&]:before:content-[''] [.rm-step+&]:before:absolute [.rm-step+&]:before:top-[0.3rem] [.rm-step+&]:before:start-[calc(-100%_+_0.75rem)] [.rm-step+&]:before:w-[calc(100%_-_0.85rem)] [.rm-step+&]:before:h-[2px] [.rm-step+&]:before:bg-rm-step-color rm-cards:[.rm-step+&]:before:top-[-0.8rem] rm-cards:[.rm-step+&]:before:start-[calc(0.325rem_-_1px)] rm-cards:[.rm-step+&]:before:w-[2px] rm-cards:[.rm-step+&]:before:h-4";
export const stepClass = (state: StepState, reached: boolean) =>
  cn(
    'rm-step [--rm-step-color:var(--rm-step-idle)] relative flex flex-col items-start gap-[0.15rem] min-w-0 pe-2 text-(length:--physio-font-xs) text-physio-muted rm-cards:grid rm-cards:grid-cols-[0.65rem_auto_1fr] rm-cards:items-center rm-cards:gap-x-[0.6rem] rm-cards:pe-0',
    stepConnector,
    stepState[state],
    reached && 'rm-step--reached',
  );
export const stepDotClass = (state: StepState) =>
  cn('w-[0.65rem] h-[0.65rem] rounded-rm-pill border-2 border-rm-step-color', state === 'idle' ? 'bg-physio-surface' : 'bg-rm-step-color');
export const stepLabelClass = 'font-semibold leading-[1.35]';
export const stepTimeClass = 'leading-[1.35] text-physio-muted whitespace-nowrap rm-cards:[justify-self:end]';

/** The read-receipts note under the list. */
export const noteClass = 'flex items-start gap-[0.4rem] m-0 pt-3 text-(length:--physio-font-sm) leading-[1.45] text-physio-muted';
export const noteIconClass = 'shrink-0 w-4 h-4 mt-[0.05rem]';

export const paginationClass =
  'flex flex-wrap items-center justify-between gap-3 pt-[0.85rem] text-(length:--physio-font-sm) text-physio-muted rm-phone:flex-col rm-phone:items-stretch';
export const paginationTextClass = 'm-0';
export const paginationControlsClass = 'flex flex-wrap gap-[0.3rem] rm-phone:justify-center';
const pageButtonVariants = cva(
  cn(
    'min-w-(--rm-touch) min-h-(--rm-touch) py-[0.3rem] px-[0.65rem] rounded-physio-sm border border-physio-border bg-physio-surface text-physio-text text-(length:--physio-font-sm) cursor-pointer disabled:cursor-not-allowed disabled:opacity-50',
    focusRingClass,
  ),
  { variants: { current: { true: 'border-physio-primary bg-physio-primary text-tl-panel-accent-contrast', false: '' } } },
);
export const pageButtonClass = (current = false) => cn(pageButtonVariants({ current }));

/** The plan lock screen (Filament feature-lock-screen.css). */
export const lockClass = 'flex justify-center p-[2.5rem_0_3rem] font-sans upto-639:p-[1rem_0_2rem]';
export const lockCardClass =
  'flex flex-col items-center gap-3 w-full max-w-[34rem] p-[2.25rem_2rem] text-center bg-physio-surface border border-physio-border rounded-(--physio-radius-card) [box-shadow:var(--physio-shadow-card)] text-physio-text dark:[box-shadow:none] upto-639:p-[1.75rem_1.25rem]';
export const lockIconWrapClass = 'inline-flex items-center justify-center w-13 h-13 rounded-rm-pill bg-physio-primary-soft-bg text-physio-primary';
export const lockIconClass = 'w-6 h-6';
export const lockBadgeClass =
  'tl-feature-lock__badge m-0 py-[0.2rem] px-[0.65rem] rounded-rm-pill border border-physio-primary-border-soft bg-physio-primary-tint text-physio-primary text-(length:--physio-font-xs) font-semibold tracking-[0.02em]';
export const lockTitleClass = 'tl-feature-lock__title m-[0.25rem_0_0] text-[1.25rem] font-bold leading-[1.3] tracking-[-0.01em] text-physio-text';
export const lockBodyClass = 'm-0 max-w-[30rem] text-(length:--physio-font-base) leading-[1.6] text-physio-muted';
export const lockButtonClass = cn(
  'inline-flex items-center justify-center gap-[0.4rem] mt-2 min-h-10 py-[0.55rem] px-5 rounded-physio-sm bg-physio-primary text-tl-panel-accent-contrast text-(length:--physio-font-sm) font-semibold no-underline [transition:background-color_0.15s_ease] [&:hover]:bg-physio-primary-hover upto-639:w-full touch-only:min-h-[44px] motion-reduce:[transition:none]',
  focusRingClass,
);
export const lockButtonIconClass = 'w-4 h-4 rtl:rotate-180';
