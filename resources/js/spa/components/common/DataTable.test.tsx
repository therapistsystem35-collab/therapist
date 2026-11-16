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

  it('tints an emphasized row apart from a selected one', async () => {
    const page = await renderPage(
      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        emphasized={(row) => row.id === 1}
        selection={{ selected: [2], rowLabel: (row) => row.name, onChange: () => undefined }}
      />,
      { panel: null },
    );

    const [rana, omar] = allByRole(page.root, 'row').slice(1);
    expect(rana.hasAttribute('data-emphasized')).toBe(true);
    expect(rana.getAttribute('data-state')).toBeNull();
    expect(omar.hasAttribute('data-emphasized')).toBe(false);
    expect(omar.getAttribute('data-state')).toBe('selected');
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

  it('marks only rows with onRowClick as clickable, and keeps emphasis on still rows', async () => {
    const still = await renderPage(<DataTable columns={columns} rows={rows} rowKey={(row) => row.id} emphasized={(row) => row.id === 1} />, { panel: null });
    const stillRows = Array.from(still.root.querySelectorAll('tbody tr'));
    expect(stillRows.map((row) => row.hasAttribute('data-clickable'))).toEqual([false, false]);
    expect(stillRows.map((row) => row.getAttribute('tabindex'))).toEqual([null, null]);
    expect(stillRows.map((row) => row.hasAttribute('data-emphasized'))).toEqual([true, false]);
    still.unmount();

    const onRowClick = vi.fn();
    const clickable = await renderPage(<DataTable columns={columns} rows={rows} rowKey={(row) => row.id} onRowClick={onRowClick} />, { panel: null });
    const clickableRows = Array.from(clickable.root.querySelectorAll('tbody tr'));
    expect(clickableRows.map((row) => row.hasAttribute('data-clickable'))).toEqual([true, true]);
    expect(clickable.root.querySelector('thead tr')?.hasAttribute('data-clickable')).toBe(false);
    await press(clickableRows[1] as HTMLElement);
    expect(onRowClick).toHaveBeenCalledWith(rows[1]);
  });

  it('keeps the default header tone unless the page opts into muted headers and muted columns', async () => {
    const plain = await renderPage(<DataTable columns={columns} rows={rows} />, { panel: null });
    expect(plain.root.querySelector('thead')?.getAttribute('data-header-tone')).toBe('default');
    expect(plain.root.querySelector('td')?.hasAttribute('data-tone')).toBe(false);
    plain.unmount();

    const muted = await renderPage(
      <DataTable columns={[{ key: 'id', header: 'NB', tone: 'muted' }, ...columns]} rows={rows} headerTone="muted" />,
      { panel: null },
    );
    expect(muted.root.querySelector('thead')?.getAttribute('data-header-tone')).toBe('muted');
    const cells = Array.from(muted.root.querySelectorAll('tbody tr:first-child td'));
    expect(cells.map((cell) => cell.getAttribute('data-tone'))).toEqual(['muted', null]);
    expect(cells.map((cell) => cell.textContent)).toEqual(['1', 'Rana']);
  });
});
