// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byRole, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioAnalysisPage } from './AnalysisPage';
import { IncomeStatementPage } from './IncomeStatementPage';

/** The browser tab and header crumb read the title a page registers; these pages used to register none. */
describe('physio page titles', () => {
  it('titles the analysis page', async () => {
    const page = await renderPage(<PhysioAnalysisPage />, { path: '/physio-dashboard/analysis', routes: { 'GET /physio/analysis': reply(500, {}) } });
    await waitFor(() => byRole(page.root, 'alert'));

    expect(page.meta().title).toBe('Analytics');
  });

  it('titles the income statement page', async () => {
    const page = await renderPage(<IncomeStatementPage />, { path: '/physio-dashboard/income-statement', routes: { 'GET /physio/income-statement': reply(500, {}) } });
    await waitFor(() => byRole(page.root, 'alert'));

    expect(page.meta().title).toBe('Income statement');
  });
});
