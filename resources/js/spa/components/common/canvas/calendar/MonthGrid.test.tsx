// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { MonthGrid, type MonthGridCell } from './MonthGrid';

const cells: MonthGridCell[] = [
  { key: '2026-10-31', day: 31, inMonth: false, count: 0, isToday: false, isSelected: false },
  { key: '2026-11-01', day: 1, inMonth: true, count: 2, isToday: false, isSelected: false },
  { key: '2026-11-02', day: 2, inMonth: true, count: 0, isToday: true, isSelected: true },
];

function label(cell: MonthGridCell): string {
  return `${cell.key}, ${cell.count} appointments`;
}

describe('MonthGrid', () => {
  it('names each day, marks the picked one and picks another', async () => {
    const onPick = vi.fn();
    const page = await renderPage(<MonthGrid title="November 2026" cells={cells} cellLabel={label} onPrevious={() => undefined} onNext={() => undefined} onPick={onPick} />);

    expect(byRole(page.root, 'grid', 'Month days')).not.toBeNull();
    expect(allByRole(page.root, 'gridcell')).toHaveLength(3);
    expect(byRole(page.root, 'gridcell', '2026-11-02, 0 appointments')?.getAttribute('aria-pressed')).toBe('true');
    expect(byRole(page.root, 'gridcell', '2026-11-01, 2 appointments')?.getAttribute('aria-pressed')).toBe('false');

    await press(byRole(page.root, 'gridcell', '2026-10-31, 0 appointments'));
    expect(onPick).toHaveBeenCalledWith('2026-10-31');
  });

  it('moves a month back and forward, and shows the hint', async () => {
    const onPrevious = vi.fn();
    const onNext = vi.fn();
    const page = await renderPage(
      <MonthGrid title="November 2026" cells={cells} cellLabel={label} onPrevious={onPrevious} onNext={onNext} onPick={() => undefined} hint="Numbers are booked sessions" />,
    );

    await press(byRole(page.root, 'button', 'Previous month'));
    await press(byRole(page.root, 'button', 'Next month'));
    expect(onPrevious).toHaveBeenCalledTimes(1);
    expect(onNext).toHaveBeenCalledTimes(1);
    expect(page.root.textContent).toContain('Numbers are booked sessions');
  });
});
