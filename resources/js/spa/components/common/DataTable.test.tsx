// @vitest-environment jsdom
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DataTable, type DataTableColumn, type DataTableKey } from './DataTable';
import { ListRow } from './List';

type Patient = { id: number; name: string };

const rows: Patient[] = [
  { id: 1, name: 'Rana' },
  { id: 2, name: 'Omar' },
];
const columns: DataTableColumn<Patient>[] = [{ key: 'name', header: 'Name' }];
const overlay = () => document.querySelector('[data-slot="table-overlay"]');
const desktopWidth = window.innerWidth;

afterEach(() => {
  window.innerWidth = desktopWidth;
});

describe('DataTable', () => {
  it('dims the rows while they refetch, but not on the first load', async () => {
    const first = await renderPage(<DataTable columns={columns} rows={[]} loading refetching />, { panel: null });
    expect(overlay()).toBeNull();
    first.unmount();

    const page = await renderPage(<DataTable columns={columns} rows={rows} refetching />, { panel: null });
    expect(overlay()).not.toBeNull();
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(hasText(page.root, 'Rana')).toBe(true);
  });

  it('shows a retryable error instead of the empty state when the load failed', async () => {
    const retry = vi.fn();
    const page = await renderPage(<DataTable columns={columns} rows={[]} error onRetry={retry} empty={<p>No patients yet</p>} />, { panel: null });

    expect(byRole(page.root, 'alert')).not.toBeNull();
    expect(hasText(page.root, 'No patients yet')).toBe(false);
    await press(byRole(page.root, 'button', 'Try again'));
    expect(retry).toHaveBeenCalledTimes(1);
  });

  it('pages over a cursor with previous and next', async () => {
    const onNext = vi.fn();
    const onPrev = vi.fn();
    const page = await renderPage(
      <DataTable
        columns={columns}
        rows={rows}
        pagination={{ mode: 'cursor', currentPage: 2, perPage: 2, total: 6, hasMore: true, hasPrev: true, onNext, onPrev, label: 'patients' }}
      />,
      { panel: null },
    );

    expect(hasText(page.root, '3–4')).toBe(true);
    await press(byRole(page.root, 'button', 'Go to next page'));
    await press(byRole(page.root, 'button', 'Go to previous page'));
    expect(onNext).toHaveBeenCalledTimes(1);
    expect(onPrev).toHaveBeenCalledTimes(1);
  });

  it('renders the phone rows instead of the table below md', async () => {
    window.innerWidth = 400;
    const page = await renderPage(<DataTable columns={columns} rows={rows} rowKey={(row) => row.id} mobile={(row) => <ListRow title={row.name} meta={`#${row.id}`} />} />, { panel: null });

    expect(byRole(page.root, 'table')).toBeNull();
    expect(allByRole(page.root, 'listitem')).toHaveLength(2);
    expect(hasText(page.root, '#2')).toBe(true);
  });

  it('keeps the table on wide screens even with a phone renderer', async () => {
    const page = await renderPage(<DataTable columns={columns} rows={rows} mobile={(row) => <ListRow title={row.name} />} />, { panel: null });

    expect(byRole(page.root, 'table')).not.toBeNull();
  });

  it('selects one row, then every row', async () => {
    const changes: DataTableKey[][] = [];
    function Selectable() {
      const [selected, setSelected] = useState<DataTableKey[]>([]);
      return (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          selection={{ selected, rowLabel: (row) => row.name, onChange: (keys) => { changes.push(keys); setSelected(keys); } }}
        />
      );
    }
    const page = await renderPage(<Selectable />, { panel: null });

    await press(byRole(page.root, 'checkbox', 'Select Omar'));
    expect(changes.at(-1)).toEqual([2]);
    expect(byRole(page.root, 'checkbox', 'Select Omar')?.getAttribute('aria-checked')).toBe('true');

    await press(byRole(page.root, 'checkbox', 'Select all rows'));
    expect(changes.at(-1)).toEqual([1, 2]);

    await press(byRole(page.root, 'checkbox', 'Select all rows'));
    expect(changes.at(-1)).toEqual([]);
  });

  it('passes rowProps through to each row, for drag to reorder', async () => {
    const onDrop = vi.fn();
    const page = await renderPage(
      <DataTable columns={columns} rows={rows} rowKey={(row) => row.id} rowProps={(row) => ({ draggable: true, 'aria-label': `Patient ${row.name}`, onDrop })} />,
      { panel: null },
    );

    const row = byRole(page.root, 'row', 'Patient Omar');
    expect(row?.getAttribute('draggable')).toBe('true');
    row?.dispatchEvent(new Event('drop', { bubbles: true }));
    expect(onDrop).toHaveBeenCalledTimes(1);
  });
});
