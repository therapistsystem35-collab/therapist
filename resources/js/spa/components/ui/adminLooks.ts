/*
 * The Admin panel's kit looks (lib/kit/adminKit.tsx), one string per kit part. Each part adds its string last, so it wins over
 * the part's own classes and over a call site's className, as the old `[data-portal="admin"]` rules did. 44px is the phone and
 * tablet touch target: `upto-1023` is the inclusive `max-width: 1023px`.
 */

/** A 20px box on the control scale, with a 44px hit area that does not shift the layout. */
export const ADMIN_CHECKBOX = "relative size-5 rounded-sm after:absolute after:-inset-3 after:content-['']";
export const ADMIN_CHECKBOX_INDICATOR = '[&_svg]:size-4';

/** The 44px hit area is a pseudo-element, so the 18px track keeps its place in the row. */
export const ADMIN_SWITCH = "relative after:absolute after:inset-[-0.8rem_-0.375rem] after:content-['']";

/** Icon-only buttons (`icon`, `icon-sm`): a 36px glyph box with a 44px hit area. */
export const ADMIN_ICON_BUTTON = "relative size-9 after:absolute after:-inset-1 after:content-['']";

/** A popover trigger button (not icon-only) keeps its 36px look and grows the hit area. */
export const ADMIN_POPUP_BUTTON = "relative after:absolute after:inset-[-0.25rem_0] after:content-['']";

/**
 * A field that opens a popover (date picker, combobox, the phone country code) is drawn as a text input, not as the outline button
 * it is built on: the input border colour, no fill, no hover fill, the input's text size. Width and height stay the caller's.
 */
export const ADMIN_FIELD_TRIGGER = 'border-input bg-transparent text-base shadow-xs hover:bg-transparent md:text-sm dark:bg-input/30 dark:hover:bg-input/30';

/** Form and button controls are 44px targets below 1024px; desktop keeps the 32 / 36 scale. */
export const ADMIN_TOUCH_HEIGHT = 'upto-1023:min-h-11';

/** One step lighter than the value, so a hint never reads as an entered value. */
export const ADMIN_PLACEHOLDER = 'placeholder:text-placeholder placeholder:opacity-100';

/** Helper text under a field: one plain 12px sentence in the muted colour. */
export const ADMIN_FIELD_DESCRIPTION = 'text-label text-muted-foreground';

/** Dialog footer: below 640px the actions share the row evenly, so each is a full-size touch target. */
export const ADMIN_MODAL_FOOTER =
  'upto-639:[&>[data-slot=button]]:min-h-11 upto-639:[&>[data-slot=button]]:flex-[1_1_8rem] upto-639:[&>[data-slot=alert-dialog-cancel]]:min-h-11 upto-639:[&>[data-slot=alert-dialog-cancel]]:flex-[1_1_8rem]';

/** Keyboard focus rings the kit leaves off: a clickable table row and a tab panel (both are tab stops). */
export const ADMIN_ROW_FOCUS = 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring';
export const ADMIN_TAB_PANEL_FOCUS = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/** A tab strip without a `data-appearance` is as tall as its tabs; a tab is 36px, 44px below 1024px. */
export const ADMIN_TABS_LIST = '[[data-slot=tabs]:not([data-appearance])_&]:h-auto';
export const ADMIN_TABS_TRIGGER = '[[data-slot=tabs]:not([data-appearance])_&]:h-auto [[data-slot=tabs]:not([data-appearance])_&]:min-h-9 upto-1023:[[data-slot=tabs]:not([data-appearance])_&]:min-h-11';

export const ADMIN_TOGGLE_ITEM = 'min-h-9 upto-1023:min-h-11';

export const ADMIN_SECTION_NAV_ITEM = 'min-h-9 py-1 upto-1023:min-h-11';

export const ADMIN_COLLAPSIBLE_HEAD = 'min-h-11';

/** Stat card labels wrap to two lines, then end in an ellipsis, instead of a one-line cut. */
export const ADMIN_STAT_LABEL = '[display:-webkit-box] [-webkit-box-orient:vertical] [-webkit-line-clamp:2] overflow-hidden [white-space:normal] [text-overflow:clip]';

/** A tab strip that scrolls sideways fades out on the edge that has more tabs (the keyframes are in admin.css). */
export const ADMIN_TABS_SCROLL = 'supports-[animation-timeline:scroll(self_inline)]:[animation:admin-tabs-fade_linear_both] supports-[animation-timeline:scroll(self_inline)]:[animation-timeline:scroll(self_inline)]';
