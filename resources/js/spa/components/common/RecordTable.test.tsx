// @vitest-environment jsdom
import { createPortal } from 'react-dom';
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press, textOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { HeartIcon } from './icons';
import {
  RecordTable,
  RecordTableButton,
  RecordTableCard,
  RecordTableCell,
  RecordTableEmpty,
  RecordTableField,
  RecordTableQuickAdd,
  RecordTableRow,
} from './RecordTable';

const COLUMNS = [
  { key: 'index', header: '#', width: 'index' as const },
  { key: 'name', header: 'Condition name' },
  { key: 'actions', header: '' },
];

describe('RecordTable', () => {
  it('keeps its header row over an empty body, with the empty state across every column', async () => {
    const page = await renderPage(
      <RecordTableCard title="Chronic Conditions" action={<button type="button">Add condition</button>}>
        <RecordTable columns={COLUMNS} label="Chronic Conditions">
          <RecordTableEmpty span={3} icon={HeartIcon} title="No chronic conditions yet" />
        </RecordTable>
      </RecordTableCard>,
      { panel: null },
    );

    expect(byRole(page.root, 'heading', 'Chronic Conditions')).not.toBeNull();
    expect(Array.from(page.root.querySelectorAll('th')).map((cell) => textOf(cell))).toEqual(['#', 'Condition name', '']);
    expect(page.root.querySelector('td')?.getAttribute('colspan')).toBe('3');
    expect(hasText(page.root, 'No chronic conditions yet')).toBe(true);
  });

  it('marks the row state and labels each cell for the phone layout', async () => {
    const page = await renderPage(
      <RecordTable columns={COLUMNS} label="Chronic Conditions">
        <RecordTableRow state="add">
          <RecordTableCell label="#" tone="muted">1</RecordTableCell>
          <RecordTableCell label="Condition name">x</RecordTableCell>
          <RecordTableCell label="">y</RecordTableCell>
        </RecordTableRow>
      </RecordTable>,
      { panel: null },
    );

    const row = page.root.querySelector('tr[data-state="add"]');
    expect(row).not.toBeNull();
    expect(Array.from(row!.querySelectorAll('td')).map((cell) => cell.getAttribute('data-label'))).toEqual(['#', 'Condition name', '']);
  });

  it('counts characters with grouping, amber near and red at the limit', async () => {
    const page = await renderPage(
      <>
        <RecordTableField count={0} max={2000}><input aria-label="a" /></RecordTableField>
        <RecordTableField count={230} max={255}><input aria-label="b" /></RecordTableField>
        <RecordTableField count={255} max={255} error="Too long."><input aria-label="c" /></RecordTableField>
      </>,
      { panel: null },
    );

    const counters = Array.from(page.root.querySelectorAll('[aria-live="polite"]'));
    expect(counters.map((node) => textOf(node))).toEqual(['0 / 2,000', '230 / 255', '255 / 255']);
    expect(counters[1].className).toContain('text-warning');
    expect(counters[2].className).toContain('text-destructive');
    expect(byRole(page.root, 'alert')?.textContent).toBe('Too long.');
  });

  it('runs the quick add and a busy row button shows its busy label', async () => {
    const onAdd = vi.fn();
    const page = await renderPage(
      <>
        <RecordTableQuickAdd label="Add condition" onClick={onAdd} />
        <RecordTableButton busy busyLabel="Saving…">Save</RecordTableButton>
      </>,
      { panel: null },
    );

    await press(byRole(page.root, 'button', '+ Add condition'));
    expect(onAdd).toHaveBeenCalledTimes(1);
    const busy = byRole(page.root, 'button', 'Saving…');
    expect(busy?.hasAttribute('disabled')).toBe(true);
  });

  it('keeps the records headers on one line and scopes the Filament inline input look to records tables only', async () => {
    const page = await renderPage(
      <RecordTable columns={COLUMNS} label="Conditions">
        <RecordTableRow>
          <RecordTableCell label="Name"><RecordTableField><input aria-label="Name" /></RecordTableField></RecordTableCell>
        </RecordTableRow>
      </RecordTable>,
      { panel: null },
    );
    expect(page.root.querySelector('th')?.className).toContain('whitespace-nowrap');
    expect(page.root.querySelector('[data-record-field]')?.className).toContain('[&_input]:text-xs');

    const docs = await renderPage(
      <RecordTable columns={COLUMNS} label="Docs" tone="documents">
        <RecordTableRow>
          <RecordTableCell label="Name"><RecordTableField><input aria-label="Name" /></RecordTableField></RecordTableCell>
        </RecordTableRow>
      </RecordTable>,
      { panel: null },
    );
    expect(Array.from(docs.root.querySelectorAll('[data-record-field]')).pop()?.className).not.toContain('[&_input]:text-xs');
  });

  it('opens the row on a click in the row, not on its own controls or on a portal it opens', async () => {
    const onOpen = vi.fn();
    const onDelete = vi.fn();
    const page = await renderPage(
      <RecordTable columns={COLUMNS} label="Exams">
        <RecordTableRow onOpen={onOpen}>
          <RecordTableCell label="#">1</RecordTableCell>
          <RecordTableCell label="Condition name"><span data-testid="cell-text">Exam</span></RecordTableCell>
          <RecordTableCell label="">
            <button type="button" onClick={onDelete}>Delete</button>
            {createPortal(<span data-testid="portal-text">Confirm dialog</span>, document.body)}
          </RecordTableCell>
        </RecordTableRow>
      </RecordTable>,
      { panel: null },
    );

    await press(page.root.querySelector('[data-testid="cell-text"]'));
    expect(onOpen).toHaveBeenCalledTimes(1);

    await press(byRole(page.root, 'button', 'Delete'));
    expect(onDelete).toHaveBeenCalledTimes(1);
    expect(onOpen).toHaveBeenCalledTimes(1);

    await press(document.body.querySelector('[data-testid="portal-text"]'));
    expect(onOpen).toHaveBeenCalledTimes(1);
  });
});
