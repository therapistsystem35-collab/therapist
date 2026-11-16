// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { Badge } from './Badge';

const badge = (root: HTMLElement) => root.querySelector('[data-slot="badge"]');

describe('Badge', () => {
  it('draws tone="info" with the info variant', async () => {
    const page = await renderPage(<Badge tone="info">New</Badge>, { panel: null });

    expect(badge(page.root)?.getAttribute('data-variant')).toBe('info');
    expect(badge(page.root)?.textContent).toBe('New');
  });

  it('draws tone="outline" with the outline variant', async () => {
    const page = await renderPage(<Badge tone="outline">Not activated</Badge>, { panel: null });

    expect(badge(page.root)?.getAttribute('data-variant')).toBe('outline');
    expect(badge(page.root)?.textContent).toBe('Not activated');
  });

  it('draws a decorative aria-hidden dot only when dot is set', async () => {
    const page = await renderPage(<Badge tone="info" dot>Open</Badge>, { panel: null });
    const dot = page.root.querySelector('[data-slot="badge-dot"]');

    expect(dot?.getAttribute('aria-hidden')).toBe('true');
    expect(badge(page.root)?.textContent).toBe('Open');

    const plain = await renderPage(<Badge tone="info">Open</Badge>, { panel: null });
    expect(plain.root.querySelector('[data-slot="badge-dot"]')).toBeNull();
  });

  it('stays neutral without a tone', async () => {
    const page = await renderPage(<Badge>Draft</Badge>, { panel: null });

    expect(badge(page.root)?.getAttribute('data-variant')).toBe('secondary');
  });
});
