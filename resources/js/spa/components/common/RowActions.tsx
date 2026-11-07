import type { ReactNode } from 'react';
import { Button, ButtonLink } from '@/components/common/Button';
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
  tone?: 'default' | 'danger';
  disabled?: boolean;
  /** Why it is disabled, or what it does. */
  title?: string;
}

export interface RowActionsProps {
  /** The row's name ("Ali Haddad"). It makes each control's name unique for a screen reader: "More actions for Ali Haddad". */
  label: string;
  /** The one inline action. Pass an icon to get an icon button, or none for a text button. */
  primary?: RowAction;
  /** Everything else, in the ⋯ menu. Destructive items always end up last, after a separator. */
  items?: RowAction[];
}

/**
 * The actions at the end of a table row: at most one inline, the rest in a ⋯ menu with delete last.
 * Replaces the six ways pages laid these out (eye plus red trash, text View / Edit / Delete, and so on).
 */
export function RowActions({ label, primary, items = [] }: RowActionsProps) {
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
      <DropdownMenuItem key={item.label} icon={item.icon} tone={item.tone} disabled={item.disabled} title={item.title} onSelect={item.onSelect}>
        {item.label}
      </DropdownMenuItem>
    );
  };

  return (
    <span className="flex items-center justify-end gap-1">
      {primary !== undefined
        ? primary.to !== undefined
          ? (
              <ButtonLink to={primary.to} variant="ghost" size="sm" iconOnly={primary.icon !== undefined} icon={primary.icon} title={primary.title}>
                {primary.icon !== undefined ? `${primary.label}: ${label}` : primary.label}
              </ButtonLink>
            )
          : (
              <Button variant="ghost" size="sm" iconOnly={primary.icon !== undefined} icon={primary.icon} disabled={primary.disabled} title={primary.title} onClick={primary.onSelect}>
                {primary.icon !== undefined ? `${primary.label}: ${label}` : primary.label}
              </Button>
            )
        : null}
      {items.length > 0 ? (
        <DropdownMenu
          align="end"
          trigger={
            <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={EllipsisVerticalIcon} />}>
              {t('kit.row_actions.more_for', { name: label })}
            </Button>
          }
        >
          {normal.map(entry)}
          {normal.length > 0 && danger.length > 0 ? <DropdownMenuSeparator /> : null}
          {danger.map(entry)}
        </DropdownMenu>
      ) : null}
    </span>
  );
}
