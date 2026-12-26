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
    // renderPage mounts into document.body, so the first badge must go before the plain one is checked.
    page.unmount();

    const plain = await renderPage(<Badge tone="info">Open</Badge>, { panel: null });
    expect(plain.root.querySelector('[data-slot="badge-dot"]')).toBeNull();
  });

  it('stays neutral without a tone', async () => {
    const page = await renderPage(<Badge>Draft</Badge>, { panel: null });

    expect(badge(page.root)?.getAttribute('data-variant')).toBe('secondary');
  });
  it('draws the record pill with its own decorative dot, for success and neutral only', async () => {
    const page = await renderPage(
      <>
        <Badge tone="success" appearance="record">Active</Badge>
        <Badge tone="neutral" appearance="record">Inactive</Badge>
        <Badge tone="info" appearance="record">Open</Badge>
      </>,
      { panel: null },
    );

    const badges = Array.from(page.root.querySelectorAll('[data-slot="badge"]'));
    expect(badges.map((item) => item.textContent)).toEqual(['Active', 'Inactive', 'Open']);
    expect(badges.map((item) => item.getAttribute('data-appearance'))).toEqual(['record', 'record', null]);
    expect(badges.map((item) => item.querySelector('[data-slot="badge-dot"]')?.getAttribute('aria-hidden') ?? null)).toEqual(['true', 'true', null]);
    expect(badges[2]?.getAttribute('data-variant')).toBe('info');
  });
});
