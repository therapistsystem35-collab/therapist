// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply } from '@/test/api';
import { byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CompanyExpensesPage } from './CompanyExpenses';

/*
 * Characterisation test (UI standardization, Phase 7A) for admin Company expenses: requests, filters, the
 * expense create / edit / delete flows and the category manager. Only the `act*` helpers know how filters are
 * applied and rows operated. Picking a calendar date is not driven here (edit starts from a saved date).
 */

const URL = '/admin-dashboard/company-expenses';
const LIST = 'GET /admin/company-expenses';
const BASE = '/admin/company-expenses';

const expense = (id: string, payee: string, extra: Record<string, unknown> = {}) => ({
  id,
  category_id: 'c1',
  category_name: 'Hosting',
  payee,
  description: 'Monthly plan',
  description_short: 'Monthly plan',
  amount: '120.00',
  amount_label: '$120.00',
  paid_at: '2026-01-05',
  paid_at_label: 'Jan 5, 2026',
  ...extra,
});

const CATEGORIES = [
  { id: 'c1', name: 'Hosting', is_active: true },
  { id: 'c2', name: 'Contractors', is_active: true },
  { id: 'c3', name: 'Old stuff', is_active: false },
];

function list(rows: unknown[], extra: { filtered?: boolean; total?: number; lastPage?: number } = {}) {
  return {
    data: { expenses: rows, categories: CATEGORIES, filters: { category: 'all', preset: 'all', date_from: '', date_to: '', has_active_filters: extra.filtered ?? false } },
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: 1, last_page: extra.lastPage ?? 1 },
  };
}

async function open(rows: unknown[] = [expense('x1', 'Cloudflare')], routes: Record<string, unknown> = {}, extra = {}) {
  const page = await renderPage(<CompanyExpensesPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

const PRESET_LABEL: Record<string, string> = { all: 'All time', last_7: 'Last 7 days', last_30: 'Last 30 days', last_90: 'Last 90 days' };

/** How a person narrows the list: Apply is pressed when the page has one, otherwise it applies by itself. */
async function actFilter(page: { root: HTMLElement; api: { last: (key: string) => { params?: Record<string, unknown> } | undefined } }, change: { category?: string; preset?: string }, expected: Record<string, unknown>) {
  if (change.category !== undefined) {
    await choose(byLabel(page.root, 'Category'), change.category);
  }
  if (change.preset !== undefined) {
    const select = byLabel(page.root, 'Paid date');
    if (select instanceof HTMLSelectElement) {
      await choose(select, change.preset);
    } else {
      await press(byRole(page.root, 'radio', PRESET_LABEL[change.preset]));
    }
  }
  const apply = byRole(page.root, 'button', 'Apply');
  if (apply) await press(apply);
  await waitFor(() => Object.entries(expected).every(([name, value]) => page.api.last(LIST)?.params?.[name] === value), 'the filtered request');
}

/** How a person edits a row. */
async function actEdit(page: { root: HTMLElement }, payee: string) {
  await press(byRole(page.root, 'button', new RegExp(`^(Edit ${payee}|Edit: ${payee})$`)));
  return waitFor(() => byRole(page.root, 'dialog', 'Edit expense'), 'the edit dialog');
}

/** How a person deletes a row: the confirmation comes next. */
async function actDelete(page: { root: HTMLElement }, payee: string) {
  const direct = byRole(page.root, 'button', new RegExp(`^Delete ${payee}$`));
  if (direct) {
    await press(direct);
  } else {
    await key(byRole(page.root, 'button', `More actions for ${payee}`), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu'));
  }
  return waitFor(() => byRole(page.root, 'alertdialog', 'Delete expense?'), 'the delete confirmation');
}

async function openCategories(page: { root: HTMLElement }) {
  await press(byRole(page.root, 'button', 'Categories'));
  return waitFor(() => byRole(page.root, 'dialog', 'Manage categories'), 'the categories dialog');
}

describe('admin company expenses: list', () => {
  it('asks for page one with no filters, and shows the row', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual({ category: 'all', preset: 'all', date_from: '', date_to: '', page: 1 });
    expect(page.meta().title).toBe('Company Expenses');
    expect(hasText(page.root, 'Cloudflare')).toBe(true);
    expect(hasText(page.root, '$120.00')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('filters by category and by a date preset', async () => {
    const page = await open();

    await actFilter(page, { category: 'c2' }, { category: 'c2', preset: 'all', page: 1 });
    await actFilter(page, { preset: 'last_30' }, { category: 'c2', preset: 'last_30', page: 1 });
  });

  it('says the range is incomplete, and lists everything, until a custom range is applied', async () => {
    const page = await open();

    await press(byRole(page.root, 'radio', 'Custom range'));

    await waitFor(() => hasText(page.root, 'Incomplete date range'), 'the incomplete range message');
    expect(hasText(page.root, 'Set both From and To dates, then click Apply — or use a period pill.')).toBe(true);
    expect(page.api.last(LIST)?.params?.preset).toBe('all');
  });

  it('offers only active categories as a filter', async () => {
    const page = await open();

    const select = byLabel(page.root, 'Category') as HTMLSelectElement;
    expect(Array.from(select.options).map((option) => option.value)).toEqual(['all', 'c1', 'c2']);
  });

  it('shows different empty copy for none yet and for no match, with a record button only for none', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'No expenses yet')).toBe(true);
    expect(byRole(none.root, 'button', 'Record expense')).not.toBeNull();
    none.unmount();

    const filtered = await open([], {}, { filtered: true });
    expect(hasText(filtered.root, 'No expenses match these filters')).toBe(true);
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<CompanyExpensesPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No expenses yet')).toBe(false);
    page.api.on(LIST, list([expense('x1', 'Cloudflare')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Cloudflare'));
  });

  it('pages forward only when there is more than one page', async () => {
    const many = await open([expense('x1', 'Cloudflare')], {}, { total: 40, lastPage: 2 });

    await press(byRole(many.root, 'button', /next/i));
    await waitFor(() => many.api.last(LIST)?.params?.page === 2, 'page two');
  });
});

describe('admin company expenses: create, edit, delete', () => {
  it('records an expense, offering only active categories', async () => {
    const page = await open([], { [`POST ${BASE}`]: {} });

    await press(byRole(page.root, 'button', 'Record expense'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Record expense'), 'the create dialog');
    const category = byLabel(dialog, /^Category/) as HTMLSelectElement;
    expect(Array.from(category.options).map((option) => option.value)).toEqual(['', 'c1', 'c2']);
    await choose(category, 'c2');
    await typeInto(byLabel(dialog, /^Payee/), 'Freelancer');
    await typeInto(byLabel(dialog, /^Amount/), '75.50');
    await press(byRole(dialog, 'button', 'Record expense'));

    await waitFor(() => page.api.last(`POST ${BASE}`), 'the create request');
    expect(bodyOf(page.api.last(`POST ${BASE}`))).toMatchObject({ expense_category_id: 'c2', payee: 'Freelancer', amount: '75.50', description: '' });
  });

  it('keeps the dialog open with the server message when the save is refused', async () => {
    const page = await open([], { [`POST ${BASE}`]: invalid({ payee: ['The payee is required.'] }) });

    await press(byRole(page.root, 'button', 'Record expense'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Record expense'), 'the create dialog');
    await press(byRole(dialog, 'button', 'Record expense'));
    await waitFor(() => hasText(dialog, 'The payee is required.'), 'the field error');
  });

  it('edits an expense from its saved values', async () => {
    const page = await open([expense('x1', 'Cloudflare')], { [`PUT ${BASE}/:id`]: {} });

    const dialog = await actEdit(page, 'Cloudflare');
    expect((byLabel(dialog, /^Payee/) as HTMLInputElement).value).toBe('Cloudflare');
    await typeInto(byLabel(dialog, /^Amount/), '130.00');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last(`PUT ${BASE}/:id`), 'the update request');
    expect(page.api.last(`PUT ${BASE}/:id`)?.url).toBe(`${BASE}/x1`);
    expect(bodyOf(page.api.last(`PUT ${BASE}/:id`))).toEqual({ expense_category_id: 'c1', payee: 'Cloudflare', description: 'Monthly plan', amount: '130.00', paid_at: '2026-01-05' });
  });

  it('keeps an inactive category selectable on an expense that already uses it', async () => {
    const page = await open([expense('x2', 'Legacy', { category_id: 'c3', category_name: 'Old stuff' })]);

    const dialog = await actEdit(page, 'Legacy');
    const category = byLabel(dialog, /^Category/) as HTMLSelectElement;
    expect(Array.from(category.options).map((option) => option.value)).toContain('c3');
    expect(category.value).toBe('c3');
  });

  it('deletes only after confirming, and names the payee', async () => {
    const page = await open([expense('x1', 'Cloudflare')], { [`DELETE ${BASE}/:id`]: {} });

    const confirm = await actDelete(page, 'Cloudflare');
    expect(hasText(confirm, 'Cloudflare')).toBe(true);
    expect(page.api.calls(`DELETE ${BASE}/:id`)).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Delete'));
    await waitFor(() => page.api.last(`DELETE ${BASE}/:id`), 'the delete request');
    expect(page.api.last(`DELETE ${BASE}/:id`)?.url).toBe(`${BASE}/x1`);
  });
});

describe('admin company expenses: categories', () => {
  it('lists every category and marks the inactive one', async () => {
    const page = await open();

    const dialog = await openCategories(page);
    expect(hasText(dialog, 'Hosting')).toBe(true);
    expect(hasText(dialog, 'Old stuff')).toBe(true);
    expect(hasText(dialog, 'Inactive')).toBe(true);
  });

  it('adds a category by name', async () => {
    const page = await open([expense('x1', 'Cloudflare')], { [`POST ${BASE}/categories`]: {} });

    const dialog = await openCategories(page);
    await typeInto(byLabel(dialog, 'New category name'), 'Legal');
    await press(byRole(dialog, 'button', 'Add'));
    await waitFor(() => page.api.last(`POST ${BASE}/categories`), 'the create request');
    expect(bodyOf(page.api.last(`POST ${BASE}/categories`))).toEqual({ name: 'Legal' });
  });

  it('shows the server message when a category name is refused', async () => {
    const page = await open([expense('x1', 'Cloudflare')], { [`POST ${BASE}/categories`]: invalid({ name: ['That category exists.'] }) });

    const dialog = await openCategories(page);
    await typeInto(byLabel(dialog, 'New category name'), 'Hosting');
    await press(byRole(dialog, 'button', 'Add'));
    await waitFor(() => hasText(dialog, 'That category exists.'), 'the field error');
  });

  it('renames a category', async () => {
    const page = await open([expense('x1', 'Cloudflare')], { [`PUT ${BASE}/categories/:id`]: {} });

    const dialog = await openCategories(page);
    await press(byRole(dialog, 'button', /^Edit Hosting$/));
    const input = await waitFor(() => Array.from(dialog.querySelectorAll('input[type="text"]')).find((el) => (el as HTMLInputElement).value === 'Hosting') as HTMLInputElement | undefined, 'the rename field');
    await typeInto(input, 'Cloud hosting');
    await press(byRole(dialog, 'button', 'Save'));
    await waitFor(() => page.api.last(`PUT ${BASE}/categories/:id`), 'the update request');
    expect(page.api.last(`PUT ${BASE}/categories/:id`)?.url).toBe(`${BASE}/categories/c1`);
    expect(bodyOf(page.api.last(`PUT ${BASE}/categories/:id`))).toEqual({ name: 'Cloud hosting', is_active: true });
  });

  it('deactivates and reactivates a category', async () => {
    const page = await open([expense('x1', 'Cloudflare')], { [`POST ${BASE}/categories/:id/deactivate`]: {}, [`PUT ${BASE}/categories/:id`]: {} });

    const dialog = await openCategories(page);
    await press(byRole(dialog, 'button', /^Deactivate Hosting$/));
    await waitFor(() => page.api.last(`POST ${BASE}/categories/:id/deactivate`), 'the deactivate request');
    expect(page.api.last(`POST ${BASE}/categories/:id/deactivate`)?.url).toBe(`${BASE}/categories/c1/deactivate`);

    await press(byRole(dialog, 'button', 'Reactivate'));
    await waitFor(() => page.api.last(`PUT ${BASE}/categories/:id`), 'the reactivate request');
    expect(bodyOf(page.api.last(`PUT ${BASE}/categories/:id`))).toEqual({ name: 'Old stuff', is_active: true });
  });
});
