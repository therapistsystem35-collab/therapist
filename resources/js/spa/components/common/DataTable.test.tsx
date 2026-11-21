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
  it('draws no summary footer on a single page unless the page asks for one', async () => {
    const page = await renderPage(
      <DataTable columns={columns} rows={rows} pagination={{ page: 1, lastPage: 1, total: 2, perPage: 10, onPage: () => undefined }} />,
      { panel: null },
    );

    expect(hasText(page.root, 'Showing')).toBe(false);
    expect(byRole(page.root, 'button', 'Go to next page')).toBeNull();
  });
  it('always shows the summary when the page asks, with its label, and page buttons only past one page', async () => {
    const single = await renderPage(
      <DataTable columns={columns} rows={rows} pagination={{ page: 1, lastPage: 1, total: 2, perPage: 10, onPage: () => undefined, summary: true, label: 'cases' }} />,
      { panel: null },
    );
    expect(hasText(single.root, 'Showing 1–2 of 2 cases')).toBe(true);
    expect(byRole(single.root, 'button', 'Go to next page')).toBeNull();
    single.unmount();

    const onPage = vi.fn();
    const paged = await renderPage(
      <DataTable columns={columns} rows={rows} frame="flush" pagination={{ page: 1, lastPage: 2, total: 12, perPage: 10, onPage, summary: true, label: 'cases' }} />,
      { panel: null },
    );
    expect(hasText(paged.root, 'Showing 1–10 of 12 cases')).toBe(true);
    await press(byRole(paged.root, 'button', 'Go to next page'));
    expect(onPage).toHaveBeenCalledWith(2);
  });

  it('draws caps headers and relaxed cells with the same header text and cells', async () => {
    const page = await renderPage(
      <DataTable columns={[{ key: 'id', header: '#' }, { key: 'name', header: 'Case title' }]} rows={rows} headerTone="caps" density="relaxed" frame="flush" />,
      { panel: null },
    );

    expect(page.root.querySelector('thead')?.getAttribute('data-header-tone')).toBe('caps');
    expect(Array.from(page.root.querySelectorAll('th')).map((cell) => cell.textContent)).toEqual(['#', 'Case title']);
    expect(Array.from(page.root.querySelectorAll('tbody tr:first-child td')).map((cell) => cell.textContent)).toEqual(['1', 'Rana']);
    expect(page.root.querySelector('[data-slot="data-table-footer"]')).toBeNull();
  });

  it('lets relaxed body cells wrap while headers stay on one line', async () => {
    const relaxed = await renderPage(<DataTable columns={columns} rows={rows} density="relaxed" />, { panel: null });
    const relaxedCell = relaxed.root.querySelector('tbody td') as HTMLElement;
    expect(relaxedCell.className).toContain('whitespace-normal');
    expect(relaxedCell.className).not.toContain('whitespace-nowrap');
    expect(relaxed.root.querySelector('th')?.className).not.toContain('whitespace-normal');
  });

  it('keeps default density body cells on one line', async () => {
    const regular = await renderPage(<DataTable columns={columns} rows={rows} />, { panel: null });
    const regularCell = regular.root.querySelector('tbody td') as HTMLElement;
    expect(regularCell.className).toContain('whitespace-nowrap');
    expect(regularCell.className).not.toContain('whitespace-normal');
  });

  it('lets a flush table scroll sideways inside its frame instead of clipping when it cannot fit', async () => {
    const page = await renderPage(<DataTable columns={columns} rows={rows} frame="flush" />, { panel: null });
    const scroller = page.root.querySelector('[data-slot="table-container"]') as HTMLElement;

    expect(scroller.contains(page.root.querySelector('table'))).toBe(true);
    expect(scroller.className).toContain('overflow-x-auto');
    // The grid item holding the scroller must be allowed to shrink, or the table widens it and the card clips the overflow.
    expect(scroller.parentElement?.className).toContain('min-w-0');
  });

  it('keeps an inline action click from opening the row', async () => {
    const onRowClick = vi.fn();
    const onEdit = vi.fn();
    const page = await renderPage(
      <DataTable
        columns={[...columns, { key: 'actions', header: '', render: (row) => <button type="button" onClick={onEdit}>{`Edit: ${row.name}`}</button> }]}
        rows={rows}
        onRowClick={onRowClick}
      />,
      { panel: null },
    );

    await press(byRole(page.root, 'button', 'Edit: Rana'));
    expect(onEdit).toHaveBeenCalledTimes(1);
    expect(onRowClick).not.toHaveBeenCalled();
  });

  it('admin appearance: shows one placeholder, truncates with a title, holds the actions column and uses the footer pager', async () => {
    type Row = { id: number; name: string; note: string | null };
    const long = 'A very long clinic name that must end in an ellipsis and never lose its end';
    const cols: DataTableColumn<Row>[] = [
      { key: 'name', header: 'Name', truncate: true },
      { key: 'note', header: 'Note' },
      { key: 'actions', header: 'Actions', align: 'end', sticky: 'end', render: () => 'Edit' },
    ];
    const onPage = vi.fn();
    const page = await renderPage(
      <DataTable
        appearance="admin"
        columns={cols}
        rows={[{ id: 1, name: long, note: null }]}
        pagination={{ page: 1, lastPage: 2, total: 18, perPage: 10, onPage, perPageOptions: [10, 25], onPerPage: vi.fn() }}
      />,
      { panel: null },
    );

    expect(page.root.querySelector(`[title="${long}"]`)?.className).toContain('truncate');
    expect(hasText(page.root, '—')).toBe(true);
    expect(page.root.querySelector('td.sticky')).not.toBeNull();
    expect(page.root.querySelector('th.sticky')).not.toBeNull();
    expect(hasText(page.root, 'Showing 1 to 10 of 18')).toBe(true);
    expect(byRole(page.root, 'combobox', /Rows per page/)).not.toBeNull();
    await press(byRole(page.root, 'button', 'Next'));
    expect(onPage).toHaveBeenCalledWith(2);
  });

  it('keeps the default table unchanged: no placeholder, no sticky column, no truncation', async () => {
    type Row = { id: number; name: string; note: string | null };
    const cols: DataTableColumn<Row>[] = [
      { key: 'name', header: 'Name', truncate: true },
      { key: 'note', header: 'Note' },
      { key: 'actions', header: 'Actions', sticky: 'end', render: () => 'Edit' },
    ];
    const page = await renderPage(<DataTable columns={cols} rows={[{ id: 1, name: 'Rana', note: null }]} />, { panel: null });

    expect(hasText(page.root, '—')).toBe(false);
    expect(page.root.querySelector('.sticky')).toBeNull();
    expect(page.root.querySelector('.truncate')).toBeNull();
  });
});
