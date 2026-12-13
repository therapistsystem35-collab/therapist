import type { ReactNode } from 'react';

export interface RowAction {
  label: string;
  icon?: ReactNode;
  /** An action that runs code. */
  onSelect?: () => void;
  /** An action that opens a panel page. */
  to?: string;
  /** An action that opens another site or file in a new tab (a public page, a preview). */
  href?: string;
  /** `view` is the outlined look's accent button (the record pages' eye); `danger` sorts last in the menu. */
  tone?: 'default' | 'danger' | 'view';
  disabled?: boolean;
  /** Why it is disabled, or what it does. */
  title?: string;
  /** It changes data: disabled once the account is read only. */
  writes?: boolean;
}

export interface RowActionsProps {
  /** The row's name ("Ali Haddad"). It makes each control's name unique for a screen reader: "More actions for Ali Haddad". */
  label: string;
  /** The one inline action. Pass an icon to get an icon button, or none for a text button. */
  primary?: RowAction;
  /**
   * A second inline action after `primary` (the record pages' pencil + eye). Only drawn with `variant="outlined"`,
   * where both are icon buttons named "<label>: <row>".
   */
  secondary?: RowAction;
  /**
   * `outlined` draws the inline actions as the record pages' 32px outlined squares, 44px below 1024px (Filament
   * .cl-icon-btn; `tone: 'view'` is the accent one) and allows `secondary`. Default `ghost` (unchanged: one bare inline action).
   */
  variant?: 'ghost' | 'outlined';
  /** Everything else, in the ⋯ menu. Destructive items always end up last, after a separator. */
  items?: RowAction[];
  /**
   * `variant="outlined"` only: more inline squares after `secondary` (the health profile documents' download, edit and
   * delete). Default none (unchanged).
   */
  more?: RowAction[];
  /** `variant="outlined"` only: what sits between the action and the row in each square's name. Default ": " ("Edit: Ali"); the exercise table uses " " ("Edit Squat"), as Filament does. */
  nameSeparator?: string;
  /** `variant="outlined"` only: 48px squares below 1024px instead of 44px (the income statement's rows). Default off. */
  largeTouch?: boolean;
  /** Ghost look only: `md` makes the inline and menu buttons 36px (default `sm`, 32px, unchanged). */
  size?: 'sm' | 'md';
  /** Ghost look only: a 44px hit area below 1024px, a pseudo-element, so the row does not grow. Default off (unchanged). */
  touch?: boolean;
  /**
   * `admin` (ghost look): every action is an IconButton (36px, 44px hit area, tooltip and accessible name from its label); the
   * menu trigger is named "More actions for <row>". Default `default` (unchanged).
   */
  appearance?: 'default' | 'admin';
}
