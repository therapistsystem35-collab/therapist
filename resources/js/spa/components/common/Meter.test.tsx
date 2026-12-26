// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Meter } from './Meter';

describe('Meter', () => {
  it('keeps the progressbar role, name and value text in every tone and size', async () => {
    const page = await renderPage(
      <>
        <Meter value={40} label="Storage used" valueText="4 of 10 GB" tone="warning" size="sm" />
        <Meter value={95} label="Patients" tone="danger" />
      </>,
      { panel: null },
    );

    const storage = byRole(page.root, 'progressbar', 'Storage used');
    expect(storage?.getAttribute('aria-valuenow')).toBe('40');
    expect(storage?.getAttribute('aria-valuetext')).toBe('4 of 10 GB');
    expect(byRole(page.root, 'progressbar', 'Patients')?.getAttribute('aria-valuenow')).toBe('95');
  });

  it('clamps the value to 0–100', async () => {
    const page = await renderPage(
      <>
        <Meter value={140} label="Over" tone="success" />
        <Meter value={Number.NaN} label="Unknown" />
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'progressbar', 'Over')?.getAttribute('aria-valuenow')).toBe('100');
    expect(byRole(page.root, 'progressbar', 'Unknown')?.getAttribute('aria-valuenow')).toBe('0');
  });

  it('draws the large size and the Analytics tones with the same progressbar contract', async () => {
    const page = await renderPage(
      <>
        <Meter value={60} label="Volume" tone="volume" size="lg" />
        <Meter value={30} label="Closed" tone="closed" size="lg" />
      </>,
      { panel: null },
    );

    expect(byRole(page.root, 'progressbar', 'Volume')?.className).toContain('h-2.5');
    expect(byRole(page.root, 'progressbar', 'Volume')?.className).toContain('--chart-volume');
    expect(byRole(page.root, 'progressbar', 'Closed')?.className).toContain('--chart-closed');
    expect(byRole(page.root, 'progressbar', 'Closed')?.getAttribute('aria-valuenow')).toBe('30');
  });
});
