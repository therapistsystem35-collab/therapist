// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PageHeader } from './PageHeader';

describe('PageHeader', () => {
  it.each([false, true])('keeps a level-one "Patients" heading and its actions with hideTitle=%s', async (hideTitle) => {
    const onAdd = vi.fn();
    const page = await renderPage(
      <PageHeader title="Patients" hideTitle={hideTitle} actions={<button type="button" onClick={onAdd}>Add patient</button>} />,
    );

    const headings = allByRole(page.root, 'heading', 'Patients');
    expect(headings).toHaveLength(1);
    expect(headings[0].tagName).toBe('H1');

    await press(byRole(page.root, 'button', 'Add patient'));
    expect(onAdd).toHaveBeenCalledTimes(1);
  });

  it('names a totals subtitle for screen readers, and shows a busy placeholder instead of zeros while loading', async () => {
    const loading = await renderPage(<PageHeader title="Patients" subtitle="0 patients" subtitleLabel="Caseload summary" subtitleLoading />);
    const busy = loading.root.querySelector('[aria-label="Caseload summary"]');
    expect(busy?.getAttribute('role')).toBe('group');
    expect(busy?.getAttribute('aria-busy')).toBe('true');
    expect(busy?.textContent).toBe('');
    loading.unmount();

    const ready = await renderPage(<PageHeader title="Patients" subtitle="33 patients · 23 open · 10 closed" subtitleLabel="Caseload summary" />);
    const summary = ready.root.querySelector('[aria-label="Caseload summary"]');
    expect(summary?.textContent).toBe('33 patients · 23 open · 10 closed');
    expect(summary?.hasAttribute('aria-busy')).toBe(false);
  });
});
