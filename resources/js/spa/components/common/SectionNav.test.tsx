// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, key, press } from '@/test/dom';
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

  describe('rail appearance', () => {
    const items = [
      { id: 'a', label: 'Alpha', hint: 'First one' },
      { id: 'b', label: 'Beta', hint: 'Second one' },
      { id: 'c', label: 'Gamma', hint: 'Third one' },
    ];
    const rail = (value = 'a', onChange = vi.fn()) => renderPage(<SectionNav appearance="rail" label="Sections" value={value} onChange={onChange} items={items} />);

    it('keeps the label as the name, shows the hint, and marks the current entry', async () => {
      const page = await rail('b');

      expect(byRole(page.root, 'navigation', 'Sections')).not.toBeNull();
      expect(byRole(page.root, 'button', 'Beta')?.getAttribute('aria-current')).toBe('page');
      expect(byRole(page.root, 'button', 'Alpha')?.getAttribute('aria-current')).toBeNull();
      expect(hasText(page.root, 'Second one')).toBe(true);
      expect(byRole(page.root, 'button', 'Beta')?.getAttribute('aria-describedby')).not.toBeNull();
    });

    it('reports the entry pressed', async () => {
      const onChange = vi.fn();
      const page = await rail('a', onChange);

      await press(byRole(page.root, 'button', 'Gamma'));
      expect(onChange).toHaveBeenCalledWith('c');
    });

    it('moves focus with the arrow keys, Home and End, wrapping at both ends', async () => {
      const page = await rail('a');
      const button = (name: string) => byRole(page.root, 'button', name) as HTMLElement;

      button('Alpha').focus();
      await key(button('Alpha'), 'ArrowDown');
      expect(document.activeElement).toBe(button('Beta'));
      await key(button('Beta'), 'ArrowRight');
      expect(document.activeElement).toBe(button('Gamma'));
      await key(button('Gamma'), 'ArrowDown');
      expect(document.activeElement).toBe(button('Alpha'));
      await key(button('Alpha'), 'ArrowUp');
      expect(document.activeElement).toBe(button('Gamma'));
      await key(button('Gamma'), 'Home');
      expect(document.activeElement).toBe(button('Alpha'));
      await key(button('Alpha'), 'End');
      expect(document.activeElement).toBe(button('Gamma'));
    });

    it('flips the left and right arrows under dir="rtl"', async () => {
      document.documentElement.setAttribute('dir', 'rtl');
      try {
        const page = await rail('a');
        const button = (name: string) => byRole(page.root, 'button', name) as HTMLElement;

        button('Alpha').focus();
        await key(button('Alpha'), 'ArrowLeft');
        expect(document.activeElement).toBe(button('Beta'));
        await key(button('Beta'), 'ArrowRight');
        expect(document.activeElement).toBe(button('Alpha'));
      } finally {
        document.documentElement.removeAttribute('dir');
      }
    });

    it('keeps only the current entry in the tab order', async () => {
      const page = await rail('b');

      expect(byRole(page.root, 'button', 'Beta')?.tabIndex).toBe(0);
      expect(byRole(page.root, 'button', 'Alpha')?.tabIndex).toBe(-1);
    });

    it('centres the current tab in an overflowing strip, instantly under reduced motion', async () => {
      const scrollTo = vi.fn();
      Object.defineProperty(HTMLElement.prototype, 'scrollTo', { configurable: true, value: scrollTo });
      Object.defineProperty(HTMLElement.prototype, 'scrollWidth', { configurable: true, get: () => 600 });
      Object.defineProperty(HTMLElement.prototype, 'clientWidth', { configurable: true, get: () => 200 });
      window.matchMedia = ((query: string) => ({ matches: query.includes('reduce'), media: query, addEventListener: vi.fn(), removeEventListener: vi.fn() })) as unknown as typeof window.matchMedia;

      await rail('b');

      expect(scrollTo).toHaveBeenCalledWith(expect.objectContaining({ behavior: 'instant' }));
      Reflect.deleteProperty(HTMLElement.prototype, 'scrollTo');
      Reflect.deleteProperty(HTMLElement.prototype, 'scrollWidth');
      Reflect.deleteProperty(HTMLElement.prototype, 'clientWidth');
    });
  });
});
