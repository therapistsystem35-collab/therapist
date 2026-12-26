import { Button, ButtonLink } from '@/components/common/Button';
import { IconButton, IconButtonLink } from '@/components/common/IconButton';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { EllipsisVerticalIcon, Icon } from '@/components/common/icons';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { useT } from '@/lib/i18n/I18nProvider';
import { OutlinedAction } from './RowActionOutlined';
import type { RowAction, RowActionsProps } from './rowActionTypes';

export type { RowAction, RowActionsProps };

const TOUCH_HIT_MD = "max-lg:relative max-lg:after:absolute max-lg:after:-inset-1 max-lg:after:content-['']";
const TOUCH_HIT_SM = "max-lg:relative max-lg:after:absolute max-lg:after:-inset-1.5 max-lg:after:content-['']";

/**
 * The actions at the end of a table row: at most one inline, the rest in a ⋯ menu with delete last.
 * `variant="outlined"` (record pages) allows two inline outlined squares, `primary` then `secondary`.
 * Inline actions are buttons or links, so DataTable never treats their click as a row click.
 * Replaces the six ways pages laid these out (eye plus red trash, text View / Edit / Delete, and so on).
 */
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
      <DropdownMenuItem key={item.label} icon={item.icon} tone={item.tone === 'view' ? undefined : item.tone} disabled={item.disabled} title={item.title} writes={item.writes} onSelect={item.onSelect}>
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
            <Button variant="ghost" size={buttonSize} iconOnly faceClassName={hitArea} icon={<Icon icon={EllipsisVerticalIcon} />}>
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
      <IconButton label={name} icon={action.icon} disabled={action.disabled} writes={action.writes} onClick={action.onSelect} />
    );
  }

  return action.to !== undefined ? (
    <ButtonLink to={action.to} variant="ghost" size={size} iconOnly={iconOnly} faceClassName={hitArea} icon={action.icon} title={action.title}>
      {name}
    </ButtonLink>
  ) : (
    <Button variant="ghost" size={size} iconOnly={iconOnly} faceClassName={hitArea} icon={action.icon} disabled={action.disabled} title={action.title} writes={action.writes} onClick={action.onSelect}>
      {name}
    </Button>
  );
}
