// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { PlanBanner } from './PlanBanner';

const banner = (
  <PlanBanner
    title="Pro plan"
    subtitle="Billed monthly"
    status={<span>Active</span>}
    price="$29"
    priceNote="per month"
    details={[{ label: 'Renews', value: 'Jan 1' }]}
    actions={<button type="button">Manage</button>}
  />
);

const art = (root: HTMLElement) => root.querySelector('img') as HTMLImageElement;
const wash = (root: HTMLElement) => root.querySelector('div[aria-hidden="true"]') as HTMLElement;

describe('PlanBanner', () => {
  it('renders title, status, price, details and actions', async () => {
    const page = await renderPage(banner, { panel: null });
    const text = page.root.textContent ?? '';

    for (const part of ['Pro plan', 'Billed monthly', 'Active', '$29', 'per month', 'Renews', 'Jan 1', 'Manage']) {
      expect(text).toContain(part);
    }
  });

  it('keeps the artwork decorative with the exact source', async () => {
    const page = await renderPage(banner, { panel: null });

    expect(art(page.root).getAttribute('alt')).toBe('');
    expect(art(page.root).getAttribute('aria-hidden')).toBe('true');
    expect(art(page.root).getAttribute('src')).toBe('/Images/subscription-plan-banner.jpg');
    expect(art(page.root).getAttribute('width')).toBe('1280');
    expect(art(page.root).getAttribute('height')).toBe('720');
  });

  it('carries the ltr-side classes and never mirrors the image', async () => {
    const page = await renderPage(banner, { panel: null });

    expect(art(page.root).className).toContain('lg:end-0');
    expect(art(page.root).className).toContain('object-right');
    expect(wash(page.root).className).toContain('lg:bg-linear-to-r');
    expect(art(page.root).className).not.toMatch(/scale-x-\[?-|-scale-x/);
  });

  it('carries the rtl-side classes under Arabic and never mirrors the image', async () => {
    const page = await renderPage(banner, { panel: null, locale: 'ar' });

    expect(art(page.root)).not.toBeNull();
    expect(art(page.root).getAttribute('src')).toBe('/Images/subscription-plan-banner.jpg');
    // The box sits on the logical end (left in RTL); the crop stays on the picture's own subject.
    expect(art(page.root).className).toContain('lg:end-0');
    expect(art(page.root).className).not.toMatch(/(^|\s)(rtl:)?object-left/);
    expect(wash(page.root).className).toContain('rtl:lg:bg-linear-to-l');
    expect(art(page.root).className).not.toMatch(/scale-x-\[?-|-scale-x/);
  });
});
