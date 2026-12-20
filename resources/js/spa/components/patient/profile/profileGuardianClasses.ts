import { cn } from '@/lib/cn';

/* ---- danger zone ---- */
export const dangerZoneClass =
  'pt-prof-card pt-prof-card--danger-zone mt-6 py-5 px-6 rounded-[0.875rem] border border-(color:--pt-prof-danger-border) bg-(color:--pt-prof-danger-bg) dark:text-white';

export const dangerTitleClass = 'm-0 mb-[0.35rem] text-[0.9375rem] font-semibold text-(color:--pt-prof-danger-title)';

export const dangerDescClass = 'm-0 mb-4 text-[0.8125rem] leading-[1.5] text-(color:--pt-prof-danger-desc)';

export const dangerHintClass = 'pt-prof-danger-hint -mt-2 mx-0 mb-4 text-[0.75rem] leading-[1.45] text-(color:--pt-prof-danger-hint)';

/* ---- the shared button (the danger zone's and the modal's) ---- */
const btnClass =
  'pt-prof-btn inline-flex items-center justify-center gap-[0.45rem] h-10 min-h-[48px] w-auto min-w-max shrink-0 py-0 px-[1.2rem] rounded-[0.65rem] text-[0.875rem] font-semibold whitespace-nowrap no-underline cursor-pointer touch-manipulation [transition:background-color_0.15s_ease,color_0.15s_ease,border-color_0.15s_ease] disabled:opacity-[0.55] disabled:cursor-not-allowed disabled:pointer-events-none upto-767:w-full upto-767:min-w-0';

const btnDangerClass =
  'pt-prof-btn--danger text-white border border-(color:--pt-prof-btn-danger-bg) bg-(color:--pt-prof-btn-danger-bg) [&:hover]:bg-(color:--pt-prof-btn-danger-hover) [&:hover]:border-(color:--pt-prof-btn-danger-hover)';

const btnCancelClass =
  'pt-prof-btn--cancel border border-(color:--pt-prof-cancel-border) bg-(color:--pt-prof-cancel-bg) text-(color:--pt-prof-cancel-text) [&:hover]:bg-(color:--pt-prof-cancel-hover)';

export const profileDangerButtonClass = cn(btnClass, btnDangerClass);

export const profileCancelButtonClass = cn(btnClass, btnCancelClass);
