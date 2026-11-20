// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PeriodRangeToolbar } from './PeriodRangeToolbar';

function Harness({ initial, onRange, onClear, onChange }: { initial: { from: string; to: string }; onRange: (r: { from: string; to: string }) => void; onClear: () => void; onChange: (p: string) => void }) {
  const [range, setRange] = useState(initial);

  return (
    <PeriodRangeToolbar
      value="monthly"
      onChange={onChange}
      range={range}
      onRange={(next) => {
        setRange(next);
        onRange(next);
      }}
      onClear={() => {
        setRange({ from: '', to: '' });
        onClear();
      }}
    />
  );
}

describe('PeriodRangeToolbar', () => {
  it('shows Period and Date range groups with the monthly pill active and Apply off', async () => {
    const page = await renderPage(<Harness initial={{ from: '', to: '' }} onRange={vi.fn()} onClear={vi.fn()} onChange={vi.fn()} />, { panel: 'physio' });

    expect(page.root.textContent).toContain('Period');
    expect(page.root.textContent).toContain('Date range');
    expect(byRole(page.root, 'radio', 'Monthly')?.getAttribute('aria-checked')).toBe('true');
    expect((byRole(page.root, 'button', 'Apply') as HTMLButtonElement).disabled).toBe(true);
    expect(byRole(page.root, 'button', 'Clear date range')).toBeNull();
  });

  it('applies a preset on a pill press', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Harness initial={{ from: '', to: '' }} onRange={vi.fn()} onClear={vi.fn()} onChange={onChange} />, { panel: 'physio' });

    await press(byRole(page.root, 'radio', 'Weekly'));
    expect(onChange).toHaveBeenCalledWith('weekly');
  });

  it('leaves every pill off while a range is set, shows Clear, and clears it', async () => {
    const onClear = vi.fn();
    const page = await renderPage(<Harness initial={{ from: '2026-11-01', to: '2026-11-10' }} onRange={vi.fn()} onClear={onClear} onChange={vi.fn()} />, { panel: 'physio' });

    expect(byRole(page.root, 'radio', 'Monthly')?.getAttribute('aria-checked')).toBe('false');
    expect((byRole(page.root, 'button', 'Apply') as HTMLButtonElement).disabled).toBe(false);
    await press(byRole(page.root, 'button', 'Clear date range'));
    expect(onClear).toHaveBeenCalledTimes(1);
    expect(byRole(page.root, 'button', 'Clear date range')).toBeNull();
  });

  it('applies an ordered range', async () => {
    const onRange = vi.fn();
    const page = await renderPage(<Harness initial={{ from: '2026-11-01', to: '2026-11-10' }} onRange={onRange} onClear={vi.fn()} onChange={vi.fn()} />, { panel: 'physio' });

    await press(byRole(page.root, 'button', 'Apply'));
    expect(onRange).toHaveBeenCalledWith({ from: '2026-11-01', to: '2026-11-10' });
  });

  it('flags a reversed range and does not apply it', async () => {
    const reversed = await renderPage(<Harness initial={{ from: '2026-11-20', to: '2026-11-10' }} onRange={vi.fn()} onClear={vi.fn()} onChange={vi.fn()} />, { panel: 'physio' });
    expect(byRole(reversed.root, 'alert')?.textContent).toBe('The start date is after the end date.');
    expect((byRole(reversed.root, 'button', 'Apply') as HTMLButtonElement).disabled).toBe(true);
  });
});
