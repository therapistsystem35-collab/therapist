// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, textOf, typeInto, waitFor } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import { clearSessionUiPrefs, writeSessionPref } from '@/lib/uiPrefs/sessionStore';
import type { IncomeStatement, IncomeTransaction } from '../../lib/api/physio/income';
import { IncomeStatementPage } from './IncomeStatementPage';

// jsdom has no canvas; the chart builders have their own tests (income/incomeCharts.test.ts).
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

type Overrides = { total?: number; statement?: Partial<IncomeStatement['statement']>; currency?: string; lbp_rate?: number; period?: string };

function statement(rows: IncomeTransaction[], meta = { per_page: 20, next_cursor: null as string | null, prev_cursor: null as string | null, has_more: false }, overrides: Overrides = {}): { data: IncomeStatement } {
  return {
    data: {
      period: overrides.period ?? 'monthly',
      date_from: '2026-11-01',
      date_to: '2026-11-30',
      period_label: 'Nov 1 – Nov 30, 2026',
      currency: overrides.currency ?? 'USD',
      symbol: '$',
      lbp_rate: overrides.lbp_rate ?? 89500,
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
        ...overrides.statement,
      },
      transactions: { total: overrides.total ?? rows.length, meta, rows },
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

// The page opens on Accounting; the transaction list lives on the Sessions tab.
async function showSessions(root: HTMLElement) {
  await press(await waitFor(() => byRole(root, 'radio', 'Transactions'), 'the Transactions tab'));
}

async function loaded(answer?: unknown) {
  const page = await open(answer);
  await showSessions(page.root);
  await waitFor(() => hasText(page.root, 'Clinic rent'), 'the transactions');
  return page;
}

const FILTER = 'Period, date range, and currency';

async function openFilters(root: HTMLElement) {
  await press(byRole(root, 'button', FILTER));
  await waitFor(() => byLabel(root, 'Filter by period'), 'the period filters');
}

const filterLabel = (root: HTMLElement) => textOf(byRole(root, 'button', FILTER));

const dialog = (root: HTMLElement) => byRole(root, 'dialog');

const none = { per_page: 20, next_cursor: null as string | null, prev_cursor: null as string | null, has_more: false };

describe('IncomeStatementPage', () => {
  it('lists the transactions in a Transactions card as credits and debits, with no row-number column', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Transactions')).toBe(true);
    expect(hasText(page.root, 'Nov 1 – Nov 30, 2026')).toBe(true);
    const table = page.root.querySelector('table');
    const headers = [...(table?.querySelectorAll('thead th') ?? [])].map((cell) => textOf(cell));
    expect(headers).toEqual(['Date', 'Description', 'Credit (Income)', 'Debit (Expense)', 'Actions']);
    const rows = [...(table?.querySelectorAll('tbody tr') ?? [])].map((row) => [...row.querySelectorAll('td')].map((cell) => textOf(cell)));
    expect(rows[0].slice(0, 4)).toEqual(['Nov 02, 2026', 'Session: Rana HaddadSessions', '+$50.00', '—']);
    expect(rows[1].slice(0, 4)).toEqual(['Nov 01, 2026', 'Clinic rent', '—', '-$400.00']);
  });

  it('explains an empty period with the receipt empty state', async () => {
    const page = await open(statement([]));
    await showSessions(page.root);

    await waitFor(() => hasText(page.root, 'No transactions in this period.'), 'the empty state');
    expect(hasText(page.root, 'Add a transaction from the Manage tab or change the period filter.')).toBe(true);
  });

  it('shows the pager text with the total and walks the cursors', async () => {
    const first = statement([income, expense], { per_page: 2, next_cursor: 'CUR2', prev_cursor: null, has_more: true }, { total: 5 });
    const second = statement([{ ...income, id: 't3', description: 'Session: Omar Khalil' }], { per_page: 2, next_cursor: 'CUR3', prev_cursor: 'CUR1', has_more: true }, { total: 5 });
    const page = await loaded((request: RecordedRequest) => (request.params?.cursor === 'CUR2' ? second : first));

    expect(hasText(page.root, 'Showing 1–2 of 5 transactions · Page 1 of 3')).toBe(true);

    await press(byRole(page.root, 'button', 'Go to next page'));
    await waitFor(() => hasText(page.root, 'Session: Omar Khalil'));
    expect(page.api.last(LIST)?.params?.cursor).toBe('CUR2');
    expect(hasText(page.root, 'Showing 3–4 of 5 transactions · Page 2 of 3')).toBe(true);
  });

  it('names the period on the filter button, and applies a period at once and remembers it', async () => {
    const page = await loaded();
    expect(filterLabel(page.root)).toBe('Monthly');

    await openFilters(page.root);
    await choose(byLabel(page.root, 'Filter by period'), 'weekly');
    await waitFor(() => page.api.calls(LIST).some((request: RecordedRequest) => request.params?.period === 'weekly'));
    expect(bodyOf(page.api.last('POST /physio/ui-prefs/period'))).toEqual({ period: 'weekly' });

    await choose(byLabel(page.root, 'Filter by period'), 'yearly');
    await waitFor(() => page.api.calls(LIST).some((request: RecordedRequest) => request.params?.period === 'yearly'));
    expect(bodyOf(page.api.last('POST /physio/ui-prefs/period'))).toEqual({ period: 'yearly' });
  });

  it('shows "This year" for the yearly period', async () => {
    const page = await loaded((request: RecordedRequest) => statement([income, expense], none, { period: request.params?.period === 'yearly' ? 'yearly' : 'monthly' }));

    await openFilters(page.root);
    await choose(byLabel(page.root, 'Filter by period'), 'yearly');

    await waitFor(() => filterLabel(page.root) === 'This year', 'the yearly label');
  });

  it('changes the currency at once', async () => {
    const page = await loaded();

    await openFilters(page.root);
    await press(byRole(page.root, 'radio', 'LBP (L.L.)'));

    await waitFor(() => page.api.calls('PUT /physio/income-statement/currency').length === 1);
    expect(bodyOf(page.api.last('PUT /physio/income-statement/currency'))).toEqual({ currency: 'LBP' });
  });

  it('applies a custom range once both dates are set, tints the button, and clears it again', async () => {
    // As PhysioPeriodInput: `period` is a pill only.
    const page = await loaded((request: RecordedRequest) => (request.params?.period === 'custom' ? invalid({ period: ['The selected period is invalid.'] }) : statement([income, expense])));
    const before = page.api.calls(LIST).length;

    await openFilters(page.root);
    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Clear date range')).toBeNull();

    // The two date buttons are named by what they hold; the calendar's day buttons end with the year.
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
    expect(filterLabel(page.root)).toBe('Custom range');
    expect(byRole(page.root, 'button', FILTER)?.getAttribute('data-active')).toBe('true');
    expect(byRole(page.root, 'alert')).toBeNull();

    await openFilters(page.root);
    await press(byRole(page.root, 'button', 'Clear date range'));
    await waitFor(() => filterLabel(page.root) === 'Monthly', 'the cleared range');
  });

  it('edits a transaction from the Sessions table', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Edit transaction: Clinic rent'));
    const modal = await waitFor(() => dialog(page.root), 'the edit modal');
    expect(hasText(modal, 'Edit Transaction')).toBe(true);
    expect(hasText(modal, 'Update the transaction details.')).toBe(true);
    expect((byLabel(modal, /^Amount/) as HTMLInputElement).value).toBe('400.00');

    await typeInto(byLabel(modal, /^Description/), 'Clinic rent, November');
    await typeInto(byLabel(modal, /^Amount/), '1250.5');
    expect((byLabel(modal, /^Amount/) as HTMLInputElement).value).toBe('1,250.5');
    await press(byRole(modal, 'button', 'Save changes'));

    await waitFor(() => page.api.calls('PUT /physio/income-statement/transactions/:id').length === 1, 'the update request');
    expect(bodyOf(page.api.last('PUT /physio/income-statement/transactions/:id'))).toMatchObject({
      type: 'expense',
      transaction_category_id: 'cat-expense',
      description: 'Clinic rent, November',
      amount: '1250.5',
      transaction_date: '2026-11-01',
    });
  });

  it('deletes a transaction after confirming by name', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Delete transaction: Clinic rent'));
    const modal = await waitFor(() => byRole(page.root, 'alertdialog') ?? dialog(page.root), 'the delete confirmation');
    expect(textOf(modal)).toContain('Delete Transaction');
    expect(textOf(modal)).toContain('Are you sure you want to delete Clinic rent? This action cannot be undone.');
    await press(byRole(modal, 'button', 'Delete'));

    await waitFor(() => page.api.calls('DELETE /physio/income-statement/transactions/:id').length === 1, 'the delete request');
  });

  it('shows only Quick Entry on the Accounting tab, in main\'s field order', async () => {
    const page = await loaded();
    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Quick Entry'));

    expect(page.root.querySelector('table')).toBeNull();
    expect(hasText(page.root, 'Clinic rent')).toBe(false);
    expect(byRole(page.root, 'button', 'Categories')).not.toBeNull();
    const order = [...page.root.querySelectorAll<HTMLElement>('#quick-type, #quick-category, #quick-description, #quick-amount, #quick-date')].map((field) => field.id);
    expect(order).toEqual(['quick-type', 'quick-category', 'quick-description', 'quick-amount', 'quick-date']);
    expect(hasText(page.root, 'Amount ($)')).toBe(true);
    expect(byLabel(page.root, /^Amount/)?.getAttribute('placeholder')).toBe('e.g. 100$');
  });

  it('asks for the LBP amount in L.L on the Accounting tab', async () => {
    const page = await loaded(statement([income, expense], none, { currency: 'LBP' }));
    await press(byRole(page.root, 'radio', 'Accounting'));

    await waitFor(() => hasText(page.root, 'Amount (L.L)'));
    expect(byLabel(page.root, /^Amount/)?.getAttribute('placeholder')).toBe('e.g. 100,000 L.L');
  });

  it('saves a quick entry, adding thousands separators while typing and sending the plain number', async () => {
    const page = await loaded();
    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Quick Entry'));
    const category = await waitFor(
      () => page.root.querySelector<HTMLSelectElement>('#quick-category option[value="cat-income"]') && page.root.querySelector<HTMLSelectElement>('#quick-category'),
      'the income categories',
    );

    await choose(category, 'cat-income');
    await typeInto(page.root.querySelector<HTMLInputElement>('#quick-amount'), '1234567.891');
    expect(page.root.querySelector<HTMLInputElement>('#quick-amount')?.value).toBe('1,234,567.89');
    await press(page.root.querySelector<HTMLButtonElement>('button[type="submit"]'));

    await waitFor(() => page.api.calls('POST /physio/income-statement/transactions').length === 1, 'the create request');
    expect(bodyOf(page.api.last('POST /physio/income-statement/transactions'))).toMatchObject({
      type: 'income',
      transaction_category_id: 'cat-income',
      amount: '1234567.89',
    });
  });

  it('opens an Add Transaction modal from the phone button and saves from it', async () => {
    const restore = mockMedia([], 500);
    try {
      const page = await loaded();
      await press(byRole(page.root, 'radio', 'Accounting'));
      await press(await waitFor(() => byRole(page.root, 'button', 'Add transaction'), 'the add button'));

      const modal = await waitFor(() => dialog(page.root), 'the add modal');
      expect(hasText(modal, 'Add Transaction')).toBe(true);
      expect(hasText(modal, 'Record a new income or expense entry.')).toBe(true);
      await waitFor(() => modal.querySelector('#create-category option[value="cat-income"]'), 'the categories');
      await choose(modal.querySelector<HTMLSelectElement>('#create-category'), 'cat-income');
      await typeInto(modal.querySelector<HTMLInputElement>('#create-amount'), '75');
      await press(byRole(modal, 'button', 'Save'));

      await waitFor(() => page.api.calls('POST /physio/income-statement/transactions').length === 1, 'the create request');
      expect(bodyOf(page.api.last('POST /physio/income-statement/transactions'))).toMatchObject({ transaction_category_id: 'cat-income', amount: '75' });
    } finally {
      restore();
    }
  });

  it('shows the totals, a one-decimal margin and the Revenue vs Expenses empty state below Quick Entry on the Accounting tab', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Total Revenue'), 'the analytics section on the Accounting tab');

    expect(hasText(page.root, 'Quick Entry')).toBe(true);
    expect(hasText(page.root, 'Total Revenue')).toBe(true);
    const quickEntry = [...page.root.querySelectorAll('*')].find((node) => node.children.length === 0 && textOf(node) === 'Quick Entry');
    const revenue = [...page.root.querySelectorAll('*')].find((node) => node.children.length === 0 && textOf(node) === 'Total Revenue');
    expect(quickEntry && revenue && (quickEntry.compareDocumentPosition(revenue) & Node.DOCUMENT_POSITION_FOLLOWING)).toBeTruthy();
    expect(byRole(page.root, 'radio', 'Analytics')).toBeNull();
    expect(page.root.querySelectorAll('[role="radio"]').length).toBe(2);
    expect(hasText(page.root, '$1,800.00')).toBe(true);
    expect(hasText(page.root, '75.0% margin')).toBe(true);
    expect(hasText(page.root, 'Trend')).toBe(true);
    expect(hasText(page.root, 'Breakdown')).toBe(true);
    expect(hasText(page.root, 'No transactions in this period')).toBe(true);
    expect(hasText(page.root, 'No expense data yet')).toBe(true);
    expect(hasText(page.root, 'Add expense transactions to see the breakdown.')).toBe(true);
    expect(hasText(page.root, 'Income and expenses over the selected period.')).toBe(false);
  });

  it('shows a loss, without a margin line when there is no revenue and no margin', async () => {
    const page = await loaded(statement([expense], none, {
      statement: { totalRevenue: 0, totalExpenses: 400, netProfit: -400, marginPercent: 0, revenue: '$0.00', expenses: '$400.00', profit: '-$400.00' },
    }));

    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Total Revenue'), 'the analytics section on the Accounting tab');

    expect(hasText(page.root, '-$400.00')).toBe(true);
    expect(hasText(page.root, 'margin')).toBe(false);
  });

  it('shows a negative margin for a loss with revenue', async () => {
    const page = await loaded(statement([income, expense], none, {
      statement: { totalRevenue: 100, totalExpenses: 150, netProfit: -50, marginPercent: -50, revenue: '$100.00', expenses: '$150.00', profit: '-$50.00' },
    }));

    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Total Revenue'), 'the analytics section on the Accounting tab');

    expect(hasText(page.root, '-50.0% margin')).toBe(true);
  });

  it('lists the expense breakdown with each amount in USD', async () => {
    const page = await loaded(statement([expense], none, {
      statement: { expenseBreakdown: [{ category: 'Rent', total: 400 }, { category: 'Supplies', total: 80.5 }], expenses: '$480.50' },
    }));

    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Total Revenue'), 'the analytics section on the Accounting tab');

    const items = [...page.root.querySelectorAll('li')].map((item) => textOf(item));
    expect(items).toEqual(['Rent$400.00', 'Supplies$80.50']);
    expect(hasText(page.root, 'Total Expenses')).toBe(true);
    expect(hasText(page.root, '$480.50')).toBe(true);
  });

  it('lists the expense breakdown with each amount converted to LBP', async () => {
    const page = await loaded(statement([expense], none, {
      currency: 'LBP',
      lbp_rate: 90000,
      statement: { expenseBreakdown: [{ category: 'Rent', total: 2 }, { category: 'Supplies', total: 0.5 }], expenses: '225,000 L.L' },
    }));

    await press(byRole(page.root, 'radio', 'Accounting'));
    await waitFor(() => hasText(page.root, 'Total Revenue'), 'the analytics section on the Accounting tab');

    const items = [...page.root.querySelectorAll('li')].map((item) => textOf(item));
    expect(items).toEqual(['Rent180,000 L.L', 'Supplies45,000 L.L']);
  });

  it('remembers the selected tab for a day and restores it on the next visit', async () => {
    const first = await loaded();
    first.unmount();

    const again = await open();
    await waitFor(() => hasText(again.root, 'Clinic rent'), 'the restored sessions tab');
    expect(byRole(again.root, 'radio', 'Transactions')?.getAttribute('aria-checked')).toBe('true');
    expect(hasText(again.root, 'Quick Entry')).toBe(false);
  });

  it('starts on Accounting again after the session prefs are cleared (logout)', async () => {
    writeSessionPref('income-statement.view.v2', 'sessions');
    clearSessionUiPrefs();

    const page = await open();
    await waitFor(() => hasText(page.root, 'Quick Entry'), 'the accounting tab');
    expect(byRole(page.root, 'radio', 'Accounting')?.getAttribute('aria-checked')).toBe('true');
  });

  it('maps a stale analytics tab value to Accounting', async () => {
    writeSessionPref('income-statement.view.v2', 'analytics');

    // Accounting shows Quick Entry and the analytics, not the transaction rows, so `loaded()` would wait for rows that are not there.
    const page = await open();
    await waitFor(() => hasText(page.root, 'Quick Entry'), 'the accounting tab');
    expect(byRole(page.root, 'radio', 'Accounting')?.getAttribute('aria-checked')).toBe('true');
    expect(hasText(page.root, 'Total Revenue')).toBe(true);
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
    await showSessions(page.root);
    await waitFor(() => hasText(page.root, 'Clinic rent'));
  });
});
