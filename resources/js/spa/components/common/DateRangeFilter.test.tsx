// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { DateRangeFilter, type DateRange } from './DateRangeFilter';

function Harness({ start = 'monthly', range = { from: '', to: '' }, onChange, onRange, onClear }: { start?: string; range?: DateRange; onChange?: (period: string) => void; onRange?: (range: DateRange) => void; onClear?: () => void }) {
  const [period, setPeriod] = useState(start);
  return <DateRangeFilter value={period} range={range} onChange={(next) => { setPeriod(next); onChange?.(next); }} onRange={onRange ?? (() => undefined)} onClear={onClear ?? (() => undefined)} />;
}

describe('DateRangeFilter', () => {
  it('applies a preset at once and only opens the range inputs for Custom', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Harness onChange={onChange} />, { panel: null });

    expect(hasText(page.root, 'From')).toBe(false);
    await press(byRole(page.root, 'radio', 'Weekly'));
    expect(onChange).toHaveBeenLastCalledWith('weekly');

    await press(byRole(page.root, 'radio', 'Custom'));
    expect(onChange).toHaveBeenLastCalledWith('custom');
    expect(hasText(page.root, 'From')).toBe(true);
    expect(hasText(page.root, 'To')).toBe(true);
  });

  it('keeps Apply off until both dates are set', async () => {
    const page = await renderPage(<Harness start="custom" />, { panel: null });

    expect((byRole(page.root, 'button', 'Apply') as HTMLButtonElement).disabled).toBe(true);
  });

  it('applies a complete, ordered range only when Apply is pressed', async () => {
    const onRange = vi.fn();
    const page = await renderPage(<Harness start="custom" range={{ from: '2026-05-01', to: '2026-05-10' }} onRange={onRange} />, { panel: null });

    expect(onRange).not.toHaveBeenCalled();
    await press(byRole(page.root, 'button', 'Apply'));
    expect(onRange).toHaveBeenCalledWith({ from: '2026-05-01', to: '2026-05-10' });
  });

  it('refuses a range that ends before it starts, and says why', async () => {
    const onRange = vi.fn();
    const page = await renderPage(<Harness start="custom" range={{ from: '2026-05-10', to: '2026-05-01' }} onRange={onRange} />, { panel: null });

    expect((byRole(page.root, 'button', 'Apply') as HTMLButtonElement).disabled).toBe(true);
    expect(hasText(page.root, 'The start date is after the end date.')).toBe(true);
  });

  it('clears the dates through the page', async () => {
    const onClear = vi.fn();
    const page = await renderPage(<Harness start="custom" onClear={onClear} />, { panel: null });

    await press(byRole(page.root, 'button', 'Clear dates'));
    expect(onClear).toHaveBeenCalledTimes(1);
  });
});
