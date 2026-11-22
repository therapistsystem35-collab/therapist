import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Button, ButtonLink } from '@/components/common/Button';
import { IconButton, IconButtonLink } from '@/components/common/IconButton';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { EllipsisVerticalIcon, Icon } from '@/components/common/icons';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { useT } from '@/lib/i18n/I18nProvider';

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

/**
 * The actions at the end of a table row: at most one inline, the rest in a ⋯ menu with delete last.
 * `variant="outlined"` (record pages) allows two inline outlined squares, `primary` then `secondary`.
 * Inline actions are buttons or links, so DataTable never treats their click as a row click.
 * Replaces the six ways pages laid these out (eye plus red trash, text View / Edit / Delete, and so on).
 */
const OUTLINED =
  'inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-sm border bg-background no-underline outline-none transition-[background-color,border-color,color] duration-150 ease-[ease] focus-visible:shadow-focus disabled:pointer-events-none disabled:opacity-50 max-lg:size-11 [&_svg]:size-[0.9375rem]';

/** `danger` is the record pages' red trash square (Filament .pcd-icon-btn--danger); other tones as before. */
const OUTLINED_TONE = {
  default: 'border-border text-control-foreground hover:border-control-border hover:bg-band hover:text-foreground',
  view: 'border-primary-border text-primary hover:border-primary-border-strong hover:bg-primary-tint hover:text-primary-ink dark:hover:text-primary',
  danger: 'border-destructive/30 text-destructive hover:border-destructive/45 hover:bg-destructive/5',
} as const;

const TOUCH_HIT_MD = "max-lg:relative max-lg:after:absolute max-lg:after:-inset-1 max-lg:after:content-['']";
const TOUCH_HIT_SM = "max-lg:relative max-lg:after:absolute max-lg:after:-inset-1.5 max-lg:after:content-['']";

/** One record-page outlined square: a panel link with `to`, else a button. Its name is "<action>: <row>". */
function OutlinedAction({ action, row, separator, large }: { action: RowAction; row: string; separator: string; large: boolean }) {
  const name = `${action.label}${separator}${row}`;
  const className = cn(OUTLINED, large && 'max-lg:size-12', OUTLINED_TONE[action.tone ?? 'default']);

  if (action.to !== undefined) {
    return (
      <PanelLink to={action.to} aria-label={name} title={action.title} data-slot="row-action" className={className}>
        {action.icon}
      </PanelLink>
    );
  }

  return (
    <button type="button" aria-label={name} title={action.title} data-slot="row-action" disabled={action.disabled} onClick={action.onSelect} className={className}>
      {action.icon}
    </button>
  );
}

export function RowActions({ label, primary, secondary, variant = 'ghost', items = [], more = [], nameSeparator = ': ', largeTouch = false, size = 'sm', touch = false, appearance = 'default' }: RowActionsProps) {
  const admin = appearance === 'admin';
  const buttonSize = admin ? 'md' : size;
  const hitArea = touch ? (buttonSize === 'md' ? TOUCH_HIT_MD : TOUCH_HIT_SM) : undefined;
  const { t } = useT();
  const normal = items.filter((item) => item.tone !== 'danger');
  const danger = items.filter((item) => item.tone === 'danger');

  const entry = (item: RowAction) => {
    if (item.href !== undefined) {
      return (
        <DropdownMenuLinkItem key={item.label}>
          <a href={item.href} target="_blank" rel="noreferrer">
            {item.icon}
            {item.label}
          </a>
        </DropdownMenuLinkItem>
      );
    }
    if (item.to !== undefined) {
      return (
        <DropdownMenuLinkItem key={item.label}>
          <PanelLink to={item.to}>
            {item.icon}
            {item.label}
          </PanelLink>
        </DropdownMenuLinkItem>
      );
    }

    return (
      <DropdownMenuItem key={item.label} icon={item.icon} tone={item.tone === 'view' ? undefined : item.tone} disabled={item.disabled} title={item.title} onSelect={item.onSelect}>
        {item.label}
      </DropdownMenuItem>
    );
  };

  const menu =
    items.length > 0 ? (
      <DropdownMenu
        align="end"
        restoreFocus={admin}
        trigger={
          admin ? (
            <IconButton label={t('kit.row_actions.more_for', { name: label })} icon={<Icon icon={EllipsisVerticalIcon} />} />
          ) : (
            <Button variant="ghost" size={buttonSize} iconOnly className={hitArea} icon={<Icon icon={EllipsisVerticalIcon} />}>
              {t('kit.row_actions.more_for', { name: label })}
            </Button>
          )
        }
      >
        {normal.map(entry)}
        {normal.length > 0 && danger.length > 0 ? <DropdownMenuSeparator /> : null}
        {danger.map(entry)}
      </DropdownMenu>
    ) : null;

  if (variant === 'outlined') {
    return (
      <span className="flex items-center justify-end gap-1.5">
        {primary !== undefined ? <OutlinedAction action={primary} row={label} separator={nameSeparator} large={largeTouch} /> : null}
        {secondary !== undefined ? <OutlinedAction action={secondary} row={label} separator={nameSeparator} large={largeTouch} /> : null}
        {more.map((action) => <OutlinedAction key={action.label} action={action} row={label} separator={nameSeparator} large={largeTouch} />)}
        {menu}
      </span>
    );
  }

  return (
    <span className="flex items-center justify-end gap-1">
      {primary !== undefined ? <InlineAction action={primary} row={label} admin={admin} size={buttonSize} hitArea={hitArea} /> : null}
      {menu}
    </span>
  );
}

/** The one inline ghost action: an icon button named "<action>: <row>" when it has an icon, else a text button. */
function InlineAction({ action, row, admin, size, hitArea }: { action: RowAction; row: string; admin: boolean; size: 'sm' | 'md'; hitArea: string | undefined }) {
  const iconOnly = action.icon !== undefined;
  const name = iconOnly ? `${action.label}: ${row}` : action.label;

  if (admin && action.icon !== undefined) {
    return action.to !== undefined ? (
      <IconButtonLink to={action.to} label={name} icon={action.icon} />
    ) : (
      <IconButton label={name} icon={action.icon} disabled={action.disabled} onClick={action.onSelect} />
    );
  }

  return action.to !== undefined ? (
    <ButtonLink to={action.to} variant="ghost" size={size} iconOnly={iconOnly} className={hitArea} icon={action.icon} title={action.title}>
      {name}
    </ButtonLink>
  ) : (
    <Button variant="ghost" size={size} iconOnly={iconOnly} className={hitArea} icon={action.icon} disabled={action.disabled} title={action.title} onClick={action.onSelect}>
      {name}
    </Button>
  );
}
