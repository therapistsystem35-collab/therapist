import { useState } from 'react';
import type { DataTableColumn } from '@/components/common/DataTable';
import { Icon, SlidersHorizontalIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { Popover } from '@/components/common/Popover';
import { t } from '@/lib/i18n/t';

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
          <div className="grid max-h-[60svh] gap-2 overflow-y-auto p-1">
            <label className="flex min-h-9 cursor-pointer items-center gap-2 font-medium">
              <input className="size-4 accent-primary" type="checkbox" checked={view.comfortable}
                onChange={event => update({ ...view, comfortable: event.target.checked })} />
              {t('admin.ui.roomy_rows')}
            </label>
            {optional.length > 0 && (
              <fieldset className="border-t pt-2">
                <legend className="text-xs font-semibold text-muted-foreground">{t('admin.ui.show_columns')}</legend>
                {optional.map(column => (
                  <label key={column.key} className="flex min-h-9 cursor-pointer items-center gap-2">
                    <input type="checkbox" className="size-4 accent-primary" checked={!hidden.has(column.key)}
                      onChange={event => update({ ...view, hidden: event.target.checked
                        ? view.hidden.filter(id => id !== column.key) : [...view.hidden, column.key] })} />
                    {column.header}
                  </label>
                ))}
              </fieldset>
            )}
            <Button type="button" variant="secondary" disabled={!hidden.size && !view.comfortable} onClick={() => update(initial)}>
              {t('admin.ui.reset_view')}
            </Button>
          </div>
        </Popover>
      </span>
    ),
  };
}
