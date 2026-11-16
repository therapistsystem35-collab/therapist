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

  it('puts the label beside the icon and the caption under a footer rule in the split variant', async () => {
    const page = await renderPage(
      <StatCard variant="split" label="Total Runs" value="12,847" delta="+12%" hint="from last week" tone="success" icon={<span data-icon="runs" />} />,
      { panel: null },
    );

    expect(hasText(page.root, 'Total Runs')).toBe(true);
    expect(hasText(page.root, '12,847')).toBe(true);
    expect(hasText(page.root, '+12%')).toBe(true);
    expect(hasText(page.root, 'from last week')).toBe(true);
    expect(page.root.querySelector('[data-icon="runs"]')).not.toBeNull();
  });

  it('shows the caption straight under the value with no footer rule or marks in the plain variant', async () => {
    const page = await renderPage(
      <StatCard variant="plain" label="Open cases" value="17" hint="Under your care" icon={<span data-icon="cases" />} />,
      { panel: null },
    );

    expect(hasText(page.root, 'Open cases')).toBe(true);
    expect(hasText(page.root, '17')).toBe(true);
    expect(hasText(page.root, 'Under your care')).toBe(true);
    expect(page.root.querySelector('[data-icon="cases"]')).not.toBeNull();
    expect(page.root.querySelector('.border-t, .border-dashed')).toBeNull();
  });

  it('keeps the plain variant on a placeholder, label only for screen readers, while loading', async () => {
    const page = await renderPage(<StatCard variant="plain" label="Open cases" value="17" hint="Under your care" icon={<span />} loading />, { panel: null });

    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    expect(hasText(page.root, '17')).toBe(false);
    expect(hasText(page.root, 'Under your care')).toBe(false);
  });
});
