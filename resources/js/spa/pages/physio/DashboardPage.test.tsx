// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byRole, hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioDashboardPage } from './DashboardPage';

const payload = {
  greeting: 'Good morning, Maya',
  stats: { today: 4, remaining_week: 9, open_cases: 17 },
  schedule: { has_more: false, next: null, done_for_today: false, rows: [] },
  follow_ups: [],
  recent_patients: { has_more: false, rows: [] },
};

describe('physio dashboard', () => {
  it('titles the page for the browser tab', async () => {
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': { data: payload } } });

    expect(page.meta().title).toBe('Dashboard');
  });

  it('shows the stat cards as loading, not as zero, until the numbers arrive', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<PhysioDashboardPage />, {
      path: '/physio-dashboard',
      routes: { 'GET /physio/dashboard': () => new Promise((resolve) => { release = resolve; }) },
    });

    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(3);
    // Each loading card holds its label for screen readers and no number.
    for (const card of Array.from(page.root.querySelectorAll('[aria-busy="true"]'))) {
      expect(card.textContent).not.toMatch(/\d/);
    }

    release({ data: payload });
    await waitFor(() => hasText(page.root, '17'), 'the open cases number');
    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(0);
  });

  it('shows a retryable error rather than zeros when the dashboard fails', async () => {
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(0);
  });
});
