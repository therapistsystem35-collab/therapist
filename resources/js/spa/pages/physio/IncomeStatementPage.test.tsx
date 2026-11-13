// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { clearSessionUiPrefs, writeSessionPref } from '@/lib/uiPrefs/sessionStore';
import type { IncomeStatement, IncomeTransaction } from '../../lib/api/physio/income';
import { IncomeStatementPage } from './IncomeStatementPage';

// jsdom has no canvas; the charts have their own tests (analysisCharts.test.ts).
vi.mock('@/components/common/canvas/charts/ChartJs', () => ({ ChartJs: () => <div data-chart="" /> }));

beforeEach(() => {
  clearSessionUiPrefs();
});

afterEach(() => {
  clearSessionUiPrefs();
});

const LIST = 'GET /physio/income-statement';

const income: IncomeTransaction = {
  id: 't1',
  type: 'income',
  description: 'Session: Rana Haddad',
  category: 'Sessions',
  category_id: 'cat-income',
  date: '2 Nov 2026',
  transaction_date: '2026-11-02',
  amount: '$50.00',
  amount_input: '50.00',
};
const expense: IncomeTransaction = {
  id: 't2',
  type: 'expense',
  description: 'Clinic rent',
  category: null,
  category_id: 'cat-expense',
  date: '1 Nov 2026',
  transaction_date: '2026-11-01',
  amount: '$400.00',
  amount_input: '400.00',
};

function statement(rows: IncomeTransaction[], meta = { per_page: 20, next_cursor: null as string | null, prev_cursor: null as string | null, has_more: false }): { data: IncomeStatement } {
  return {
    data: {
      period: 'monthly',
      date_from: '2026-11-01',
      date_to: '2026-11-30',
      period_label: 'November 2026',
      currency: 'USD',
      symbol: '$',
      lbp_rate: 89500,
      statement: {
        totalRevenue: 2400,
        totalExpenses: 600,
        netProfit: 1800,
        marginPercent: 75,
        expenseBreakdown: [],
        series: [{ label: 'Nov', income: 0, expense: 0 }],
        revenue: '$2,400.00',
        expenses: '$600.00',
        profit: '$1,800.00',
      },
      transactions: { total: rows.length, meta, rows },
    },
  };
}

const open = (answer: unknown = statement([income, expense])) =>
  renderPage(<IncomeStatementPage />, {
    path: '/physio-dashboard/income-statement',
    routes: {
      [LIST]: answer,
      'GET /physio/settings/categories': { data: { type: 'income', rows: [{ id: 'cat-income', name: 'Session Fees', isSystem: true, transactionCount: 0 }] } },
      'POST /physio/income-statement/transactions': { data: { id: 't3' } },
      'PUT /physio/income-statement/transactions/:id': { data: { updated: true } },
      'DELETE /physio/income-statement/transactions/:id': { data: { deleted: true } },
      'POST /physio/ui-prefs/period': { data: { period: 'yearly' } },
      'PUT /physio/income-statement/currency': { data: { currency: 'LBP', symbol: 'L.L.' } },
      'POST /physio-dashboard/exports/income-statement': { status: 'queued', title: 'Export queued' },
    },
  });

async function loaded(answer?: unknown) {
  const page = await open(answer);
  await waitFor(() => hasText(page.root, 'Clinic rent'), 'the transactions');
  return page;
}

async function openFilters(root: HTMLElement) {
  await press(byRole(root, 'button', 'Filters'));
  await waitFor(() => byRole(root, 'radio', 'Yearly'), 'the period filters');
}

describe('IncomeStatementPage', () => {
  it('lists the transactions as credits and debits', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Session: Rana Haddad · Sessions')).toBe(true);
    expect(hasText(page.root, '+$50.00')).toBe(true);
    expect(hasText(page.root, '-$400.00')).toBe(true);
    const table = page.root.querySelector('table');
    expect(table?.querySelector('thead')?.textContent).toContain('#');
    const cells = [...(table?.querySelectorAll('tbody tr td:first-child') ?? [])].map((cell) => cell.textContent);
    expect(cells).toEqual(['1', '2']);
  });

  it('shows the totals and the margin in the analytics view, with empty charts when there is nothing to draw', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'radio', 'Analytics'));

    expect(hasText(page.root, '$1,800.00')).toBe(true);
    expect(hasText(page.root, '75% margin')).toBe(true);
    expect(hasText(page.root, 'Income and expenses over the selected period.')).toBe(true);
    expect(hasText(page.root, 'Share of expenses by category.')).toBe(true);
    expect(hasText(page.root, 'No transactions in this period')).toBe(true);
    expect(hasText(page.root, 'No expenses in this period')).toBe(true);
  });

  it('remembers the selected tab for a day and restores it on the next visit', async () => {
    const first = await loaded();
    await press(byRole(first.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(first.root, 'Quick Entry'));
    first.unmount();

    const again = await open();
    await waitFor(() => hasText(again.root, 'Quick Entry'), 'the restored accounting tab');
    expect(byRole(again.root, 'radio', 'Accounting')?.getAttribute('aria-checked')).toBe('true');
  });

  it('starts on sessions again after the session prefs are cleared (logout)', async () => {
    writeSessionPref('income-statement.view', 'analytics');
    clearSessionUiPrefs();

    const page = await loaded();
    expect(byRole(page.root, 'radio', 'Sessions')?.getAttribute('aria-checked')).toBe('true');
    expect(hasText(page.root, 'Quick Entry')).toBe(false);
  });

  it('saves a quick entry from the accounting view', async () => {
    const page = await loaded();
    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Quick Entry'));
    const category = await waitFor(
      () => page.root.querySelector<HTMLSelectElement>('#quick-tx-category option[value="cat-income"]') && byLabel(page.root, /^Category/),
      'the income categories',
    );

    await choose(category, 'cat-income');
    await typeInto(byLabel(page.root, /^Amount/), '120');
    await press(byRole(page.root, 'button', 'Save'));

    await waitFor(() => page.api.calls('POST /physio/income-statement/transactions').length === 1, 'the create request');
    expect(bodyOf(page.api.last('POST /physio/income-statement/transactions'))).toMatchObject({
      type: 'income',
      transaction_category_id: 'cat-income',
      amount: '120',
    });
  });

  it('switches the period and remembers it, and changes the currency', async () => {
    const page = await loaded();

    await openFilters(page.root);
    await press(byRole(page.root, 'radio', 'Yearly'));
    await waitFor(() => page.api.calls(LIST).some((request: RecordedRequest) => request.params?.period === 'yearly'));
    expect(bodyOf(page.api.last('POST /physio/ui-prefs/period'))).toEqual({ period: 'yearly' });

    await press(byRole(page.root, 'radio', 'LBP (L.L.)') ?? byRole(page.root, 'button', 'LBP (L.L.)'));
    await waitFor(() => page.api.calls('PUT /physio/income-statement/currency').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/income-statement/currency'))).toEqual({ currency: 'LBP' });
  });

  it('opens a custom range without a request, and applies it once both dates are set', async () => {
    // As PhysioPeriodInput: `period` is a pill only.
    const page = await loaded((request: RecordedRequest) => (request.params?.period === 'custom' ? invalid({ period: ['The selected period is invalid.'] }) : statement([income, expense])));
    const before = page.api.calls(LIST).length;

    await openFilters(page.root);
    await press(byRole(page.root, 'radio', 'Custom'));
    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
    expect(page.api.calls(LIST)).toHaveLength(before);

    // The two date buttons are named by what they hold ("Pick a date" until one is chosen), so take both first.
    // The filters Popover is also a dialog, so pick the calendar by its day buttons (names end with the year).
    const triggers = allByRole(page.root, 'button', /^(Pick a date|From date|To date)/);
    for (const [trigger, index] of [[triggers[0], 0], [triggers[1], 6]] as const) {
      await press(trigger);
      const day = await waitFor(() => allByRole(page.root, 'button', /\d{4}$/)[index] ?? null, 'a calendar day');
      await press(day);
    }
    await press(byRole(page.root, 'button', 'Apply'));

    await waitFor(() => page.api.calls(LIST).length > before, 'the custom range request');
    expect(page.api.last(LIST)?.params?.period).toBeUndefined();
    expect(page.api.last(LIST)?.params?.dateFrom).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('pages with the cursor the server sent', async () => {
    const first = statement([income, expense], { per_page: 2, next_cursor: 'CUR2', prev_cursor: null, has_more: true });
    const second = statement([{ ...income, id: 't3', description: 'Session: Omar Khalil' }], { per_page: 2, next_cursor: null, prev_cursor: 'CUR1', has_more: false });
    const page = await loaded((request: RecordedRequest) => (request.params?.cursor === 'CUR2' ? second : first));

    await press(byRole(page.root, 'button', 'Go to next page'));
    await waitFor(() => hasText(page.root, 'Session: Omar Khalil'));
    expect(page.api.last(LIST)?.params?.cursor).toBe('CUR2');
  });

  it('queues the PDF with the period and the currency', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Export PDF'));

    await waitFor(() => page.api.calls('POST /physio-dashboard/exports/income-statement').length === 1);
    expect(bodyOf(page.api.last('POST /physio-dashboard/exports/income-statement'))).toEqual({ period: 'monthly', date_from: '', date_to: '', currency: 'USD' });
  });

  it('shows a retryable error when the statement fails', async () => {
    const page = await open(reply(500, {}));
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(LIST, statement([expense]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Clinic rent'));
  });
});
