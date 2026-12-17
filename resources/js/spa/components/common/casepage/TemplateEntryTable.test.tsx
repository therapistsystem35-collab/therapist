// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { allByRole, nameOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { TemplateEntryTable, type TemplateEntryRow } from './TemplateEntryTable';

const ROWS: TemplateEntryRow[] = [
  { id: 'a', name: 'Knee exam', filled: false, assigned_at_label: 'May 12, 2026', filled_at_label: null },
  { id: 'b', name: 'Pain scale', filled: true, assigned_at_label: 'May 1, 2026', filled_at_label: 'May 3, 2026' },
];

const noop = () => undefined;

async function names(settings: { closed: boolean; deleteUnfilled: boolean; viewWhenClosedUnfilled: boolean }) {
  const page = await renderPage(<TemplateEntryTable label="Assessments" rows={ROWS} onFill={noop} onView={noop} onDelete={noop} {...settings} />, { panel: null });
  const [unfilled, filled] = allByRole(page.root, 'row').slice(1);

  return { page, unfilled: allByRole(unfilled, 'button').map(nameOf), filled: allByRole(filled, 'button').map(nameOf), rows: [unfilled, filled] };
}

describe('TemplateEntryTable', () => {
  it('case, open: Fill on unfilled, View and Delete on filled', async () => {
    const r = await names({ closed: false, deleteUnfilled: false, viewWhenClosedUnfilled: false });

    expect(r.unfilled).toEqual(['Fill Knee exam, assigned May 12, 2026']);
    expect(r.filled).toEqual(['View Pain scale, assigned May 1, 2026', 'Delete Pain scale, assigned May 1, 2026']);
  });

  it('case, closed: nothing on unfilled, only View on filled', async () => {
    const r = await names({ closed: true, deleteUnfilled: false, viewWhenClosedUnfilled: false });

    expect(r.unfilled).toEqual([]);
    expect(r.filled).toEqual(['View Pain scale, assigned May 1, 2026']);
  });

  it('session, open: Fill and Delete on unfilled', async () => {
    const r = await names({ closed: false, deleteUnfilled: true, viewWhenClosedUnfilled: true });

    expect(r.unfilled).toEqual(['Fill Knee exam, assigned May 12, 2026', 'Delete Knee exam, assigned May 12, 2026']);
  });

  it('session, closed: View on unfilled and filled, no Delete', async () => {
    const r = await names({ closed: true, deleteUnfilled: true, viewWhenClosedUnfilled: true });

    expect(r.unfilled).toEqual(['View Knee exam, assigned May 12, 2026']);
    expect(r.filled).toEqual(['View Pain scale, assigned May 1, 2026']);
  });

  it('shows one status per row and an explicit last filled message when unfilled', async () => {
    const r = await names({ closed: false, deleteUnfilled: false, viewWhenClosedUnfilled: false });
    const cells = (row: HTMLElement) => Array.from(row.querySelectorAll('td')).map((cell) => cell.textContent?.trim());

    // The name cell also carries the dates, shown there only while a narrow table hides their columns.
    expect(cells(r.rows[0]).slice(0, 4)).toEqual(['Knee examAssigned May 12, 2026Last filled Not filled yet', 'May 12, 2026', 'Pending', 'Not filled yet']);
    expect(cells(r.rows[1]).slice(0, 4)).toEqual(['Pain scaleAssigned May 1, 2026Last filled May 3, 2026', 'May 1, 2026', 'Filled', 'May 3, 2026']);
  });
});
