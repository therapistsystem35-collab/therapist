import { cn } from '@/lib/cn';

/**
 * The physio Templates list as production (Filament) draws it: header, toolbar card, search, create button, the
 * container-query card grid, cards, badges, corner and footer actions, and the confirm dialog (was
 * styles/templates-skin.css, ported 1:1 to Tailwind in the CSS → Tailwind track, batch 3). Light-only colors sit
 * behind `not-dark:`; the dark theme stays on the shared dark tokens. Hover rules use `[&:hover]:` because the old
 * rules had no (hover: hover) guard. Kit parts (PageHeader, SearchInput, Badge, IconTile, EmptyState) are styled from
 * their wrapper with `[&_…]:` selectors; Button and ButtonLink take the classes, so tailwind-merge drops the kit's own.
 * The `data-part`, `data-kind`, `data-inactive` and `data-danger` attributes stay as hooks.
 */

/** The page column: the container the grid's column steps query, the 28px / 700 title, the empty state's 2px offset. */
export const skinClass = cn(
  '@container flex min-w-0 flex-col gap-4 *:data-[slot=empty]:mt-0.5',
  '[&>header_h1]:text-[28px] [&>header_h1]:font-bold [&>header_h1]:tracking-[-0.03em] [&>header_h1]:leading-[1.25] not-dark:[&>header_h1]:text-tpl-title',
);

export const toolbarClass =
  'flex flex-wrap items-center justify-between gap-4 min-w-0 max-w-full py-3.5 px-4 rounded-[18px] border border-border bg-card not-dark:border-tpl-line not-dark:bg-white not-dark:shadow-tpl-toolbar upto-768:w-full';

/**
 * The record search: a 12px radius and never a shadow or a focus ring (the old rule beat the kit's focus ring and
 * focus border, hence the two `!`). The icon sits 12px from the start edge and the text begins 38px in (the addon is
 * 28px wide). Phones get the 44px touch minimum (production is about 40px tall).
 */
export const searchClass = cn(
  'w-[min(100%,420px)] max-w-full min-w-0 flex-[1_1_14rem] upto-768:w-full',
  '[&_[data-slot=input-group]]:rounded-[12px] [&_[data-slot=input-group]]:[box-shadow:none]! not-dark:[&_[data-slot=input-group]]:border-tpl-line! not-dark:[&_[data-slot=input-group]]:bg-white',
  'not-dark:[&_[data-slot=input-group-addon]]:text-tpl-faint',
  '[&_[data-slot=input-group]>[data-slot=input-group-control]]:py-[10px] [&_[data-slot=input-group]>[data-slot=input-group-control]]:ps-[10px] [&_[data-slot=input-group]>[data-slot=input-group-control]]:pe-3 [&_[data-slot=input-group]>[data-slot=input-group-control]]:text-[14px]',
  'upto-768:[&_[data-slot=input-group]]:min-h-11 upto-768:[&_[data-slot=input-group]>[data-slot=input-group-control]]:min-h-11',
);

export const createClass = 'ms-auto upto-768:w-full';

/** Create (Filament's primary section-edit button): 13px / 500, 7px 14px, 34px tall from 1024px, 12px icon. */
export const createButtonClass =
  'px-3.5 py-[7px] border border-primary rounded-tpl-button text-[13px] font-medium leading-[1.2] [&_svg]:size-3 lg:min-h-8.5 upto-768:w-full';

/** One column, two from 36rem, three from 56rem, four from 80rem of the page column. */
export const gridClass = 'grid grid-cols-[minmax(0,1fr)] gap-4 w-full min-w-0 mt-0.5 @xl:grid-cols-2 @4xl:grid-cols-3 @7xl:grid-cols-4';

/** The card box, shared with its loading placeholder; it is the card container the text steps query. */
const cardShellClass =
  'relative flex flex-col justify-start items-stretch gap-0 w-full max-w-full min-w-0 h-full min-h-51 pt-[1.15rem] px-[1.15rem] pb-4 overflow-hidden border border-border rounded-2xl bg-card @container/template-card not-dark:border-tpl-line not-dark:bg-white not-dark:shadow-tpl-card upto-768:p-4 upto-480:p-3.5';

/** A card lifts 2px on hover; an inactive one is dashed, flat and stays put. `group/card` lets its parts read data-inactive. */
export const cardClass = cn(
  'group/card',
  cardShellClass,
  '[transition:transform_180ms_ease,box-shadow_180ms_ease,border-color_180ms_ease]',
  'not-dark:[&:hover]:[transform:translateY(-2px)] not-dark:[&:hover]:border-tpl-card-hover-line not-dark:[&:hover]:shadow-tpl-card-hover',
  'data-inactive:border-dashed not-dark:data-inactive:border-tpl-edge-strong not-dark:data-inactive:bg-tpl-soft not-dark:data-inactive:shadow-none',
  'not-dark:data-inactive:[&:hover]:[transform:none] not-dark:data-inactive:[&:hover]:border-tpl-faint not-dark:data-inactive:[&:hover]:shadow-none',
);

export const cardSkeletonClass = cn(cardShellClass, 'justify-between gap-4');

export const accentClass = 'absolute inset-x-0 top-0 h-0.75 bg-primary group-data-inactive/card:bg-tpl-muted group-data-inactive/card:opacity-55';

/** The corner action: a 29.6px square at the top end, hidden on phones (the More menu takes over). */
export const cornerClass = cn(
  'absolute [inset-block-start:0.7rem] end-[0.7rem] z-2 w-[1.85rem] h-[1.85rem] min-w-0 min-h-0 max-lg:min-w-0 max-lg:min-h-0 p-0 rounded-tpl-button [&_svg]:size-[0.9rem] upto-768:hidden',
  'not-dark:border-tpl-edge not-dark:bg-white not-dark:text-tpl-subtle',
  'not-dark:[&:hover]:border-tpl-edge-strong not-dark:[&:hover]:bg-tpl-soft not-dark:[&:hover]:text-tpl-corner-ink not-dark:[&:hover]:shadow-tpl-corner-hover',
  'not-dark:data-danger:border-tpl-danger-line not-dark:data-danger:bg-tpl-danger-soft not-dark:data-danger:text-tpl-danger',
  'not-dark:data-danger:[&:hover]:border-tpl-danger-line-strong not-dark:data-danger:[&:hover]:bg-tpl-danger-tint not-dark:data-danger:[&:hover]:text-tpl-danger-deep',
);

/** The icon tile and the text column; also the card's main link to the editor. */
export const bodyClass =
  'flex mb-4 items-start gap-3.5 w-full min-w-0 text-inherit no-underline rounded-tpl-button [outline:none] cursor-pointer focus-visible:shadow-[var(--shadow-focus,0_0_0_2px_var(--background),0_0_0_4px_var(--primary))] upto-768:flex-col';

/** Restyles the IconTile inside: a 48px tile on a 0.9rem radius with a 22px glyph. */
export const iconClass = cn(
  'contents [&>span]:size-12 [&>span]:rounded-[0.9rem] [&_svg]:size-[22px]',
  'not-dark:[&>span]:bg-tpl-soft not-dark:[&>span]:text-tpl-muted not-dark:[&>span]:shadow-tpl-icon',
  'not-dark:group-data-inactive/card:[&>span]:bg-tpl-edge not-dark:group-data-inactive/card:[&>span]:text-tpl-faint',
);

export const mainClass =
  'flex flex-1 flex-col gap-[0.4rem] min-w-0 max-w-full pe-8 overflow-hidden @max-[25.99rem]/template-card:pe-[2.1rem] upto-768:pe-0';

export const badgesClass = 'flex flex-wrap gap-[0.35rem]';

/** Uppercase 11px / 700 pills, restyling the Badge inside the KindBadge wrapper. */
const kindBadgeShapeClass =
  'contents [&>[data-slot=badge]]:gap-[0.35rem] [&>[data-slot=badge]]:px-2 [&>[data-slot=badge]]:py-[0.15rem] [&>[data-slot=badge]]:rounded-[999px] [&>[data-slot=badge]]:text-[0.6875rem] [&>[data-slot=badge]]:font-bold [&>[data-slot=badge]]:tracking-[0.02em] [&>[data-slot=badge]]:leading-[1.3] [&>[data-slot=badge]]:uppercase';

const primaryKindClass =
  'not-dark:[&>[data-slot=badge]]:border-transparent not-dark:[&>[data-slot=badge]]:bg-tpl-primary-tint not-dark:[&>[data-slot=badge]]:text-primary-ink';
const quietKindClass =
  'not-dark:[&>[data-slot=badge]]:border-tpl-line not-dark:[&>[data-slot=badge]]:bg-tpl-soft not-dark:[&>[data-slot=badge]]:text-tpl-muted';

/** System / Custom, Active / Inactive, Draft / Published, in light. */
const KIND_CLASS = {
  custom: primaryKindClass,
  published: primaryKindClass,
  system: quietKindClass,
  draft: quietKindClass,
  active: 'not-dark:[&>[data-slot=badge]]:border-transparent not-dark:[&>[data-slot=badge]]:bg-tpl-active not-dark:[&>[data-slot=badge]]:text-tpl-active-ink',
  inactive: 'not-dark:[&>[data-slot=badge]]:border-transparent not-dark:[&>[data-slot=badge]]:bg-tpl-soft not-dark:[&>[data-slot=badge]]:text-tpl-muted',
} as const;

export type TemplateKind = keyof typeof KIND_CLASS;

export const kindBadgeClass = (kind: TemplateKind) => cn(kindBadgeShapeClass, KIND_CLASS[kind]);

/** Two-line clamps that break anywhere. */
const clampClass = 'line-clamp-2 max-w-full m-0 wrap-anywhere [word-break:break-word]';

export const titleClass = cn(
  clampClass,
  'text-[1.05rem] font-bold tracking-[-0.01em] leading-[1.3] not-dark:text-tpl-title @max-[25.99rem]/template-card:text-[1rem] upto-768:text-[1.0625rem] group-data-inactive/card:opacity-58',
);

export const descriptionClass = cn(
  clampClass,
  'text-[0.875rem] leading-[1.45] text-muted-foreground not-dark:text-tpl-subtle group-data-inactive/card:opacity-58',
);

/** The footer: a rule, then the full-width View link. */
export const actionsClass =
  'grid grid-cols-[minmax(0,1fr)] gap-2 w-full min-w-0 mt-auto pt-[0.9rem] border-t border-t-border not-dark:border-t-tpl-divider';

export const viewLinkClass = cn(
  'w-full min-w-0 max-lg:min-w-0 min-h-8.5 max-lg:min-h-8.5 px-3 py-[5px] rounded-tpl-button text-[11px] font-[650] leading-[1.2] no-underline [&_svg]:size-3 upto-768:min-h-12 upto-768:text-[0.9375rem]',
  'not-dark:border-tpl-line not-dark:bg-white not-dark:text-primary-ink',
  'not-dark:[&:hover]:border-tpl-primary-line not-dark:[&:hover]:bg-tpl-primary-tint not-dark:[&:hover]:text-primary',
);

/** More actions: phones only. */
export const moreClass = 'hidden w-full mt-2 upto-768:block';
export const moreTriggerClass = 'flex w-full min-h-11 justify-center';

/** The dimmed backdrop behind the confirm dialog (Filament form-modal.css): slate at 55% with a 4px blur. */
export const formActionOverlayClass = 'bg-tpl-overlay backdrop-blur-[4px] dark:bg-tpl-overlay-dark';

/**
 * The confirm dialog: 28rem (the `!` beats the kit's sm: width), a 1.25rem radius, grey header and footer bands, a red
 * header and a solid #dc2626 confirm (Filament's danger button) for a delete. Phones: a .75rem gap on both sides, a 1rem
 * radius and 1rem header and footer padding. Its overlay is `formActionOverlayClass`.
 */
export const formActionDialogClass = cn(
  'max-w-[min(28rem,calc(100%-1.5rem))]! rounded-modal upto-767:max-h-[calc(100dvh-1.5rem)] upto-767:rounded-[1rem]',
  '[&>:first-child]:pt-5 [&>:first-child]:px-6 [&>:first-child]:pb-4 [&>:first-child_[data-slot=alert-dialog-title]]:text-[1.05rem] [&>:first-child_[data-slot=alert-dialog-title]]:font-bold',
  '[&>:nth-child(2)]:py-5 [&>:nth-child(2)]:px-6 [&>:nth-child(2)]:text-[0.9rem] [&>:nth-child(2)]:leading-[1.55] not-dark:[&>:nth-child(2)]:text-tpl-dialog-text',
  '[&>:last-child]:py-5 [&>:last-child]:px-6 [&>:last-child_button]:h-10 [&>:last-child_button]:rounded-[0.65rem] [&>:last-child_button]:text-[0.875rem] [&>:last-child_button]:font-semibold',
  'not-dark:[&>:first-child]:bg-tpl-soft not-dark:[&>:last-child]:bg-tpl-soft upto-767:[&>:first-child]:px-4 upto-767:[&>:last-child]:px-4',
  'not-dark:has-[>:last-child_[data-variant=destructive]]:border-tpl-dialog-danger-edge not-dark:has-[>:last-child_[data-variant=destructive]]:[&>:first-child]:bg-tpl-danger-soft not-dark:has-[>:last-child_[data-variant=destructive]]:[&>:first-child_[data-slot=alert-dialog-title]]:text-tpl-dialog-danger-title',
  'not-dark:[&>:last-child_[data-variant=destructive]]:border not-dark:[&>:last-child_[data-variant=destructive]]:border-tpl-danger not-dark:[&>:last-child_[data-variant=destructive]]:bg-tpl-danger not-dark:[&>:last-child_[data-variant=destructive]]:text-white',
  'not-dark:[&>:last-child_[data-variant=destructive]:hover]:border-tpl-danger-deep not-dark:[&>:last-child_[data-variant=destructive]:hover]:bg-tpl-danger-deep',
);
