import { useState } from 'react';
import type { DataTableColumn } from '@/components/common/DataTable';
import { Icon, SlidersHorizontalIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { Popover } from '@/components/common/Popover';
import { t } from '@/lib/i18n/t';
import { TableViewMenu } from '@/components/common/admin/TableViewMenu';

type View = { hidden: string[]; comfortable: boolean };
const initial: View = { hidden: [], comfortable: false };

function readView(key: string): View {
  try {
    const value = JSON.parse(localStorage.getItem(key) ?? 'null');
    if (Array.isArray(value?.hidden) && typeof value.comfortable === 'boolean') return value;
  } catch {
    // Storage may be unavailable in private browsing.
  }
  return initial;
}

/** Only column identifiers and spacing are saved on this browser. Mobile cards always show their full content. */
export function useTableView<Row>(name: string, columns: DataTableColumn<Row>[], breakpoint: 'lg' | 'xl' = 'lg') {
  const key = 'admin.table.v1.' + name;
  const [view, setView] = useState(() => readView(key));
  const update = (next: View) => {
    setView(next);
    try {
      localStorage.setItem(key, JSON.stringify(next));
    } catch {
      // Keep the current view usable without persistence.
    }
  };
  const optional = columns.filter((column, index) =>
    index > 0 && !column.primary && column.key !== 'actions' && typeof column.header === 'string' && column.header.trim()
  );
  const hidden = new Set(optional.filter(column => view.hidden.includes(column.key)).map(column => column.key));
  const title = t('admin.ui.table_view');
  return {
    columns: columns.filter(column => !hidden.has(column.key)),
    density: view.comfortable ? 'relaxed' as const : 'compact' as const,
    control: (
      <span className={breakpoint === 'xl' ? 'hidden xl:inline-flex' : 'hidden lg:inline-flex'}>
        <Popover label={title} width="sm" align="end" trigger={
          <Button type="button" variant="secondary" icon={<Icon icon={SlidersHorizontalIcon} />}>
            {title}{hidden.size > 0 ? ' · ' + hidden.size : ''}
          </Button>
        }>
          <TableViewMenu
            roomyLabel={t('admin.ui.roomy_rows')}
            comfortable={view.comfortable}
            onComfortable={(comfortable) => update({ ...view, comfortable })}
            columnsLabel={t('admin.ui.show_columns')}
            columns={optional.map((column) => ({ key: column.key, header: column.header }))}
            isShown={(key) => !hidden.has(key)}
            onToggle={(key, shown) => update({ ...view, hidden: shown ? view.hidden.filter(id => id !== key) : [...view.hidden, key] })}
            reset={
              <Button type="button" variant="secondary" disabled={!hidden.size && !view.comfortable} onClick={() => update(initial)}>
                {t('admin.ui.reset_view')}
              </Button>
            }
          />
        </Popover>
      </span>
    ),
  };
}
