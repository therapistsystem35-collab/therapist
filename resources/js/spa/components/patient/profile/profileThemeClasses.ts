import { cn } from '@/lib/cn';

/**
 * The profile page's Theme dropdown: the trigger beside the label, then the open menu (was profile.css, CSS → Tailwind
 * track, phase C2). Colours are the --pt-prof-* variables of patient-tokens.css; in dark every one of the menu's text
 * colours is white, which production's page rule set over the hover and active colours.
 */

/* ---- the trigger ---- */
export const themeSelectorClass = 'inline-flex items-center gap-[0.625rem] shrink-0 min-w-0 upto-767:w-full upto-767:items-stretch';

export const themeLabelClass = 'text-[0.75rem] font-semibold tracking-[0.04em] uppercase whitespace-nowrap text-pt-prof-theme-muted upto-960:hidden';

export const themeDropdownClass = 'relative shrink-0 upto-767:w-full';

/** Open or keyboard-focused wins over hover, as production's later rule did. */
export const themeTriggerClass = cn(
  'inline-flex items-center justify-between gap-2 min-w-[8.5rem] h-10 min-h-[44px] ps-[0.875rem] pe-3',
  'border border-pt-panel-input-border rounded-[0.75rem] bg-(image:--pt-prof-theme-trigger-bg) shadow-pt-prof-theme-trigger',
  'text-pt-prof-theme-text text-[0.875rem] font-semibold leading-none cursor-pointer',
  '[transition:border-color_0.15s_ease,box-shadow_0.15s_ease,background-color_0.15s_ease]',
  '[&:hover:not([aria-expanded=true]):not(:focus-visible)]:border-pt-prof-theme-trigger-border-hover',
  '[&:hover:not([aria-expanded=true]):not(:focus-visible)]:shadow-pt-prof-theme-trigger-hover',
  'aria-expanded:outline-none aria-expanded:border-pt-prof-theme-trigger-border-active aria-expanded:shadow-pt-prof-theme-trigger-ring',
  'focus-visible:outline-none focus-visible:border-pt-prof-theme-trigger-border-active focus-visible:shadow-pt-prof-theme-trigger-ring',
  'upto-960:min-w-[7.75rem] upto-767:w-full upto-767:min-w-0 upto-640:h-9 upto-640:px-[0.65rem] upto-640:text-[0.75rem]',
);

export const themeChevronClass =
  'inline-flex flex-none text-pt-prof-theme-muted [transition:transform_0.15s_ease] [[aria-expanded=true]_&]:[transform:rotate(180deg)]';

/* ---- the open menu (the harness hooks: patient-theme-selector__menu, __menu-item, is-active, __swatch--<name>) ---- */
/** Under the trigger on desktop, above the card on phones where it spans the card's width. */
export const themeMenuClass =
  'patient-theme-selector__menu absolute top-[calc(100%_+_0.45rem)] end-0 z-50 w-44 p-[0.35rem] isolate border border-(color:--pt-panel-border) rounded-[0.75rem] bg-(color:--pt-panel-card-bg-elevated) shadow-[0_16px_36px_rgba(15,23,42,0.14),0_2px_8px_rgba(15,23,42,0.08)] dark:shadow-[0_18px_42px_rgba(2,6,23,0.46),0_0_0_1px_rgba(148,163,184,0.04)] upto-767:top-auto upto-767:bottom-[calc(100%_+_0.45rem)] upto-767:inset-x-0 upto-767:w-auto';

const menuItemClass =
  'patient-theme-selector__menu-item grid grid-cols-[0.8rem_1fr_1rem] items-center gap-[0.55rem] w-full min-h-[44px] py-[0.45rem] px-[0.55rem] border-0 bg-transparent rounded-[0.5rem] text-start text-[0.875rem] font-semibold whitespace-nowrap cursor-pointer [transition:background-color_0.15s_ease,color_0.15s_ease]';

/** The active row keeps its own colours under hover and focus, as production's later `.is-active` rule did. */
const menuItemIdleClass =
  'text-(color:--pt-prof-menu-text) [&:hover]:outline-none [&:hover]:text-(color:--pt-prof-menu-text-hover) [&:hover]:bg-(color:--pt-panel-accent-soft) [&:focus-visible]:outline-none [&:focus-visible]:text-(color:--pt-prof-menu-text-hover) [&:focus-visible]:bg-(color:--pt-panel-accent-soft)';

const menuItemActiveClass =
  'is-active text-(color:--pt-prof-menu-text-active) bg-(color:--pt-prof-menu-active-bg) [&:hover]:outline-none [&:focus-visible]:outline-none';

export const themeMenuItemClass = (active: boolean): string => cn(menuItemClass, active ? menuItemActiveClass : menuItemIdleClass);

const swatchClass = 'size-3 rounded-full border border-(color:--pt-prof-swatch-border)';

export const themeSwatchClass = (value: 'colored' | 'white' | 'dark'): string =>
  cn(
    `patient-theme-selector__swatch--${value}`,
    swatchClass,
    value === 'colored' && 'bg-(image:--pt-prof-swatch-colored)',
    value === 'white' && 'bg-(color:--pt-prof-swatch-white)',
    value === 'dark' && 'bg-(color:--pt-prof-swatch-dark)',
  );

/** The tick at the row's end: always laid out, drawn only on the active row. */
export const themeCheckClass = (active: boolean): string => cn('inline-flex text-current', active ? 'opacity-100' : 'opacity-0');

