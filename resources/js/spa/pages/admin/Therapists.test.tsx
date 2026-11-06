// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { TherapistsPage } from './Therapists';

describe('admin therapists: summary cards', () => {
  it('show as loading, not as zero, until the list arrives', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<TherapistsPage />, {
      path: '/admin-dashboard/therapists',
      panel: 'admin',
      routes: { 'GET /admin/therapists': () => new Promise((resolve) => { release = resolve; }) },
    });

    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBeGreaterThanOrEqual(3);

    release({
      data: [],
      meta: { total: 0, per_page: 20, current_page: 1, last_page: 1 },
      stats: { total: 31, active: 28, expiring_soon: 2 },
      plans: [],
      phone_countries: [],
    });
    await waitFor(() => hasText(page.root, '31'), 'the total therapists number');
    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(0);
  });
});
