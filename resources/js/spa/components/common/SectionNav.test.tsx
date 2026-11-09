// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SectionNav } from './SectionNav';

describe('SectionNav', () => {
  it('marks the current section and reports the one pressed', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<SectionNav label="Sections" value="a" onChange={onChange} items={[{ id: 'a', label: 'Alpha' }, { id: 'b', label: 'Beta' }]} />);

    expect(byRole(page.root, 'button', 'Alpha')?.getAttribute('aria-current')).toBe('page');
    expect(byRole(page.root, 'button', 'Beta')?.getAttribute('aria-current')).toBeNull();
    await press(byRole(page.root, 'button', 'Beta'));
    expect(onChange).toHaveBeenCalledWith('b');
  });
});
