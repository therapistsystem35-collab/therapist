import type { ReactNode } from 'react';
import type { FunnelIcon } from '@/components/common/icons';
import type { ToolbarIconLook } from '@/components/common/ToolbarIconButton';

export interface FilterBarSearch {
  value: string;
  onChange: (value: string) => void;
  placeholder: string;
  label?: string;
  /**
   * Wait this long after the last keystroke before calling `onChange` (immediate mode). Enter sends it at once.
   * Leave it 0 in apply mode: `onChange` then just updates the draft and `onApply` sends it.
   */
  debounceMs?: number;
}

export interface FilterBarProps {
  search?: FilterBarSearch;
  /** Give search more room than a standard filter input in dense patient lists. */
  searchWide?: boolean;
  /** Spread inline fields across the available toolbar width. */
  stretch?: boolean;
  /** Up to three filters shown inline. The rest go in `more`. */
  filters?: ReactNode;
  /** The remaining filters: a popover on desktop, a bottom drawer on phones. */
  more?: ReactNode;
  /** How many filters inside `more` (and, with `collapseOnMobile`, inside `filters`) are set; shown on the button. */
  moreCount?: number;
  /**
   * On phones, move `filters` into the "More filters" drawer (before `more`), and show the button even without
   * `more`. Desktop is unchanged. Default false: filters stay inline everywhere.
   */
  collapseOnMobile?: boolean;
  /** Desktop popover width for `more` (default `md`). */
  moreWidth?: 'auto' | 'sm' | 'md' | 'lg';
  /** Extra classes on the `more` popover (desktop) and drawer (phone), merged last: a page's own face for them. */
  moreContentClassName?: string;
  /**
   * Funnel glyph only, as a square toolbar icon button with a count badge (dense toolbars). Default keeps the labelled
   * "More filters" button so list pages stay the same.
   */
  moreIconOnly?: boolean;
  /** The glyph on the `moreIconOnly` button (default: the funnel). */
  moreIcon?: typeof FunnelIcon;
  /** How the `moreIconOnly` button looks (see ToolbarIconButton); only the Appointments toolbar changes it. */
  moreLook?: ToolbarIconLook;
  /** Anything is filtered. Shows the one Clear button. */
  active?: boolean;
  /** Label for the one Clear button; defaults to the kit's generic Clear. */
  clearLabel?: string;
  onClear?: () => void;
  /**
   * Apply mode: shows an Apply button, and Enter in the search box applies. Leave it out for immediate mode,
   * where the page reacts to every change.
   */
  onApply?: () => void;
  /** The list is fetching: Apply and Clear wait. */
  busy?: boolean;
  /** Buttons that belong to the list (export, view switch), pushed to the end of the row. */
  actions?: ReactNode;
  /** Touch targets: the search box, "More filters", Apply and Clear are 44px tall below lg (the default is unchanged). */
  touch?: boolean;
  /**
   * `admin`: filters collapse behind one "Filters (n)" button on phones, the count of set filters (`activeCount`, else
   * `moreCount`) shows beside one "Clear all", and the buttons are 44px below lg. Default `default` (unchanged).
   */
  appearance?: 'default' | 'admin';
  /** Override the count shown on the collapsed filters button (for example, when search is counted too). */
  activeCount?: number;
}
