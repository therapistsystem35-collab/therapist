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

  it('stretches options evenly when full', async () => {
    const page = await renderPage(
      <SegmentedControl label="Type" value="list" options={views} onChange={() => undefined} full />,
    );

    const group = byRole(page.root, 'radiogroup', 'Type');
    expect(group?.className).toContain('w-full');
    expect(byRole(page.root, 'radio', 'List')?.className).toContain('flex-1');
    expect(byRole(page.root, 'radio', 'Calendar')?.className).toContain('flex-1');
  });
});
