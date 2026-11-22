import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { EllipsisIcon, Icon } from '@/components/common/icons';
import type { RowAction } from '@/components/common/RowActions';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * The "More" menu of an admin detail header: the actions after the one or two that sit beside it, in a DropdownMenu.
 * Destructive items end up last, after a separator. Items are the RowActions item shape.
 */
export function MoreActionsMenu({ items, label }: { items: RowAction[]; label?: string }) {
  const { t } = useT();
  const normal = items.filter((item) => item.tone !== 'danger');
  const danger = items.filter((item) => item.tone === 'danger');
  const entry = (item: RowAction) =>
    item.to !== undefined ? (
      <DropdownMenuLinkItem key={item.label}>
        <PanelLink to={item.to}>
          {item.icon}
          {item.label}
        </PanelLink>
      </DropdownMenuLinkItem>
    ) : (
      <DropdownMenuItem key={item.label} icon={item.icon} tone={item.tone === 'danger' ? 'danger' : undefined} disabled={item.disabled} title={item.title} onSelect={item.onSelect}>
        {item.label}
      </DropdownMenuItem>
    );

  return (
    <DropdownMenu
      align="end"
      restoreFocus
      trigger={
        <Button variant="secondary" touch icon={<Icon icon={EllipsisIcon} />}>
          {label ?? t('admin.ui.more_actions')}
        </Button>
      }
    >
      {normal.map(entry)}
      {normal.length > 0 && danger.length > 0 ? <DropdownMenuSeparator /> : null}
      {danger.map(entry)}
    </DropdownMenu>
  );
}
