// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { StatCard } from './StatCard';

describe('StatCard', () => {
  it('shows the hint with and without a delta', async () => {
    const page = await renderPage(
      <>
        <StatCard label="Therapists" value={42} hint="All therapists on the platform" />
        <StatCard label="Revenue" value="$900" delta="+12%" tone="success" hint="Last 30 days" />
      </>,
      { panel: null },
    );

    expect(hasText(page.root, 'All therapists on the platform')).toBe(true);
    expect(hasText(page.root, '+12%')).toBe(true);
    expect(hasText(page.root, 'Last 30 days')).toBe(true);
  });

  it('keeps the hint and the value back while loading', async () => {
    const page = await renderPage(<StatCard label="Therapists" value={0} hint="All therapists on the platform" loading />, { panel: null });

    expect(hasText(page.root, 'All therapists on the platform')).toBe(false);
    expect(hasText(page.root, '0')).toBe(false);
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
  });
});
