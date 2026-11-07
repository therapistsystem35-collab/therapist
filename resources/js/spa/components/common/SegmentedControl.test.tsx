// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SegmentedControl } from './SegmentedControl';

const views = [
  { value: 'list', label: 'List' },
  { value: 'calendar', label: 'Calendar' },
];

describe('SegmentedControl', () => {
  it('switches to another segment and ignores a press on the current one', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<SegmentedControl label="Layout" value="list" options={views} onChange={onChange} />);

    expect(byRole(page.root, 'radiogroup', 'Layout')).not.toBeNull();
    expect(byRole(page.root, 'radio', 'List')?.getAttribute('aria-checked')).toBe('true');

    await press(byRole(page.root, 'radio', 'List'));
    expect(onChange).not.toHaveBeenCalled();

    await press(byRole(page.root, 'radio', 'Calendar'));
    expect(onChange).toHaveBeenCalledWith('calendar');
  });
});
