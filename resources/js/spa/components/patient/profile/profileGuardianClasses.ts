import { cn } from '@/lib/cn';

/**
 * The guardian parts of the profile page: the banner over the page, the "whose profile" selector, and the danger zone
 * with its end-access button (was profile.css, CSS → Tailwind track, phase C2). Colours are the --pt-prof-* variables of
 * patient-tokens.css; their dark values are what the old dark rules set. The pt-prof-* class names that stay on the
 * markup are the screenshot harness's hooks and carry no rule.
 */

/** Sky banner above the page; its icon stays white in dark (production's `svg { color: #fff !important }`). */
export const guardianBannerClass =
  'pt-prof-guardian-banner flex items-center gap-2 mb-4 py-3 px-4 rounded-[0.875rem] border border-(color:--pt-prof-callout-border) bg-(color:--pt-prof-callout-bg) text-(color:--pt-prof-callout-text) text-[0.8125rem] font-semibold dark:[&_svg]:text-white!';

/* ---- identity selector ---- */
export const selectorSectionClass = 'pt-prof-selector-section mb-5';

export const selectorLabelClass = 'm-0 mb-[0.625rem] text-[0.6875rem] font-semibold tracking-[0.08em] uppercase text-pt-prof-text-faint';

export const selectorGridClass = 'grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))] gap-3';

const selectorCardClass =
  'pt-prof-selector-card flex items-center gap-3 w-full py-[0.875rem] px-4 rounded-[0.875rem] border-[1.5px] cursor-pointer text-start [transition:border-color_0.15s,box-shadow_0.15s]';

/** Idle: the card hovers to a sky edge and a soft glow (in dark it keeps its own edge and no glow). */
const selectorIdleClass =
  'border-(color:--pt-prof-sel-card-border) bg-(color:--pt-prof-sel-card-bg) [&:hover]:border-(color:--pt-prof-sel-card-border-hover) [&:hover]:[box-shadow:var(--pt-prof-sel-card-shadow-hover)]';

/** The chosen identity: a deep edge and a ring; hover still wins over both in light, as production's later rule did. */
const selectorActiveClass =
  'pt-prof-selector-card--active border-(color:--pt-prof-sel-active-border) bg-(color:--pt-prof-sel-active-bg) [box-shadow:var(--pt-prof-sel-active-shadow)] [&:hover]:border-(color:--pt-prof-sel-card-border-hover) [&:hover]:[box-shadow:var(--pt-prof-sel-card-shadow-hover)]';

export const selectorCardClassFor = (active: boolean): string => cn(selectorCardClass, active ? selectorActiveClass : selectorIdleClass);

export const selectorAvatarClass =
  'pt-prof-selector-avatar inline-flex items-center justify-center shrink-0 size-9 rounded-[0.625rem] bg-(color:--pt-prof-callout-bg) text-(color:--pt-prof-callout-text) text-[0.75rem] font-bold';

export const selectorBodyClass = 'flex flex-col gap-[2px] min-w-0';

export const selectorNameClass = 'text-[0.875rem] font-semibold text-(color:--pt-prof-sel-name)';

export const selectorMetaClass = 'text-[0.75rem] text-pt-prof-text-muted';

export const selectorCheckClass = 'pt-prof-selector-check inline-flex ms-auto shrink-0 text-(color:--pt-prof-callout-text)';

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
