// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PeriodPicker } from './PeriodPicker';

describe('PeriodPicker', () => {
  it('offers weekly, monthly and yearly by default', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<PeriodPicker value="weekly" onChange={onChange} />);

    expect(allByRole(page.root, 'radio').map((radio) => radio.textContent)).toEqual(['Weekly', 'Monthly', 'Yearly']);
    await press(byRole(page.root, 'radio', 'Yearly'));
    expect(onChange).toHaveBeenCalledWith('yearly');
  });

  it('adds Custom once when a custom range is passed, and shows it only while chosen', async () => {
    const options = [
      { value: '7', label: '7 days' },
      { value: 'custom', label: 'Custom' },
    ];
    const picked = await renderPage(<PeriodPicker value="custom" onChange={() => undefined} options={options} custom={<p>From and to dates</p>} />);
    expect(hasText(picked.root, 'From and to dates')).toBe(true);
    expect(allByRole(picked.root, 'radio')).toHaveLength(2);
    picked.unmount();

    const other = await renderPage(<PeriodPicker value="monthly" onChange={() => undefined} custom={<p>From and to dates</p>} />);
    expect(byRole(other.root, 'radio', 'Custom')).not.toBeNull();
    expect(hasText(other.root, 'From and to dates')).toBe(false);
  });
});
