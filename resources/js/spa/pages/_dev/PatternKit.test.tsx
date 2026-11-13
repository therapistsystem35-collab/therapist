// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PatternKit } from './PatternKit';

describe('pattern kit (dev showcase)', () => {
  it('shows every new pattern, and the boundary demo moves between its four states', async () => {
    const page = await renderPage(<PatternKit />, { path: '/_components' });

    for (const heading of ['FilterBar', 'List pieces', 'Form pieces', 'Page pieces']) {
      expect(hasText(page.root, heading)).toBe(true);
    }
    expect(byRole(page.root, 'button', 'More actions for Maya Saab')).not.toBeNull();
    expect(Array.from(page.root.querySelectorAll('option')).some((option) => option.textContent === 'Assessment')).toBe(true);

    await press(byRole(page.root, 'button', 'Failed'));
    expect(byRole(page.root, 'alert')).not.toBeNull();
    await press(byRole(page.root, 'button', 'Empty'));
    expect(hasText(page.root, 'Nothing here yet')).toBe(true);
    await press(byRole(page.root, 'button', 'Data'));
    expect(hasText(page.root, 'Maya Saab')).toBe(true);
  });
});
