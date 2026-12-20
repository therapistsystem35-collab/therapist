// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BillingPage } from './Billing';

/*
 * Characterisation test (UI standardization, Phase 7A) for admin Billing: requests, filters resetting the page,
 * the amount edit and its payload, the link to the therapist and the states. Only the `act*` helpers know how a
 * row is operated.
 */

const URL = '/admin-dashboard/billing';
const LIST = 'GET /admin/billing';

const payment = (id: string, name: string, extra: Record<string, unknown> = {}) => ({
  id,
  therapist_id: `t-${id}`,
  therapist_name: name,
  therapist_name_title: '',
  therapist_name_full: name,
  therapist_email: `${id}@example.test`,
  therapist_email_title: '',
  therapist_initials: name.slice(0, 2).toUpperCase(),
  plan_name: 'Pro',
  plan_name_title: '',
  plan_name_full: 'Pro',
  amount: '$49.00',
  amount_raw: '49.00',
  currency: 'USD',
  status_label: 'Paid',
  status_variant: 'success',
  billing_date: 'Jan 1, 2026',
  invoice_number: 'INV-001',
  invoice_number_title: '',
  ...extra,
});

function list(rows: unknown[], extra: { total?: number; unfiltered?: number; hasMore?: boolean } = {}) {
  return {
    data: rows,
    stats: { total_paid_formatted: '$1,234.00', paid_count: 7, failed_count: 2, outstanding_count: 3 },
    meta: { total: extra.total ?? rows.length, unfiltered: extra.unfiltered ?? rows.length, per_page: 20, current_page: 1, has_more: extra.hasMore ?? false },
    plans: [{ id: 'p1', name: 'Pro' }],
  };
}

async function open(rows: unknown[] = [payment('a1', 'Dr. Rana Aoun')], routes: Record<string, unknown> = {}, extra = {}) {
  const page = await renderPage(<BillingPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person edits a payment's amount. */
async function actEditAmount(page: { root: HTMLElement }, name: string) {
  await press(byRole(page.root, 'button', new RegExp(`^(Edit amount: ${name}|Edit amount for ${name})$`)));
  return waitFor(() => byRole(page.root, 'dialog', 'Edit payment amount'), 'the amount dialog');
}

/** How a person reaches the therapist link of a row. */
async function actTherapistLink(page: { root: HTMLElement }, name: string) {
  const direct = byRole(page.root, 'link', 'View therapist');
  if (direct) return direct;
  await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
  const item = await waitFor(() => byRole(page.root, 'menuitem', 'View therapist') ?? byRole(page.root, 'link', 'View therapist'), 'the row menu');
  return item.closest('a') ?? item.querySelector('a');
}

describe('admin billing', () => {
  it('asks for page one with the default filters, and shows the row and the totals', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual({ search: '', status: 'all', plan: 'all', order: 'newest', page: 1 });
    expect(page.meta().title).toBe('Billing');
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);
    expect(hasText(page.root, '$1,234.00')).toBe(true);
    expect(hasText(page.root, '1 payments')).toBe(true);
    expect(byRole(page.root, 'button', 'Edit amount for Dr. Rana Aoun')).toBeTruthy();
    expect(hasText(page.root, 'INV-001')).toBe(true);
    expect(byRole(page.root, 'button', 'Copy invoice INV-001')).toBeTruthy();
    expect(page.api.unmatched).toEqual([]);
  });

  it('filters by search, status, plan and order', async () => {
    const page = await open();

    await typeInto(page.root.querySelector('input'), 'rana');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'rana', 'the search request');
    await choose(byLabel(page.root, 'Payment status'), 'failed');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'failed', 'the status request');
    await waitFor(() => byLabel(page.root, 'Plan')?.querySelector('option[value="p1"]'), 'the plan choices');
    await choose(byLabel(page.root, 'Plan'), 'p1');
    await choose(byLabel(page.root, 'Order'), 'oldest');
    await waitFor(() => page.api.last(LIST)?.params?.order === 'oldest', 'the order request');
    expect(page.api.last(LIST)?.params).toMatchObject({ search: 'rana', status: 'failed', plan: 'p1', order: 'oldest', page: 1 });
  });

  it('goes back to page one when a filter changes', async () => {
    const page = await open([payment('a1', 'Dr. Rana Aoun')], {}, { total: 40, unfiltered: 40, hasMore: true });

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => page.api.last(LIST)?.params?.page === 2, 'page two');
    await choose(byLabel(page.root, 'Payment status'), 'paid');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'paid', 'the status request');
    await waitFor(() => page.api.last(LIST)?.params?.page === 1, 'page one again');
  });

  it('edits the amount and sends it as typed', async () => {
    const page = await open([payment('a1', 'Dr. Rana Aoun')], { 'PUT /admin/billing/payments/:id': {} });

    const dialog = await actEditAmount(page, 'Dr. Rana Aoun');
    const input = dialog.querySelector('input') as HTMLInputElement;
    expect(input.value).toBe('49.00');
    await typeInto(input, '55.50');
    await press(byRole(dialog, 'button', 'Save amount'));
    await waitFor(() => page.api.last('PUT /admin/billing/payments/:id'), 'the update request');
    expect(page.api.last('PUT /admin/billing/payments/:id')?.url).toBe('/admin/billing/payments/a1');
    expect(bodyOf(page.api.last('PUT /admin/billing/payments/:id'))).toEqual({ amount: '55.50' });
  });

  it('shows the server\'s message on the amount when it is refused', async () => {
    const page = await open([payment('a1', 'Dr. Rana Aoun')], { 'PUT /admin/billing/payments/:id': { status: 422, data: { message: 'x', errors: { amount: ['Must be a number.'] } } } });

    const dialog = await actEditAmount(page, 'Dr. Rana Aoun');
    await press(byRole(dialog, 'button', 'Save amount'));
    await waitFor(() => hasText(dialog, 'Must be a number.'), 'the field error');
  });

  it('links a row to its therapist, and only when there is one', async () => {
    const page = await open([payment('a1', 'Dr. Rana Aoun')]);
    const link = await actTherapistLink(page, 'Dr. Rana Aoun');
    expect(link?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=t-a1');
    page.unmount();

    const orphan = await open([payment('a2', 'Deleted user', { therapist_id: null })]);
    expect(byRole(orphan.root, 'link', 'View therapist')).toBeNull();
  });

  it('shows different empty copy for no payments at all and for no match', async () => {
    const none = await open([], {}, { total: 0, unfiltered: 0 });
    expect(hasText(none.root, 'No payments yet')).toBe(true);
    none.unmount();

    const filtered = await open([], {}, { total: 0, unfiltered: 5 });
    expect(hasText(filtered.root, 'No payments match the selected filters')).toBe(true);
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<BillingPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No payments yet')).toBe(false);
    page.api.on(LIST, list([payment('a1', 'Dr. Rana Aoun')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Dr. Rana Aoun'));
  });
});

describe('admin billing: amounts', () => {
  it('marks a payment whose amount Whish did not state', async () => {
    const page = await open([payment('a1', 'Dr. Rana Aoun', { amount_verified: false })]);

    expect(hasText(page.root, 'Amount not verified')).toBe(true);
  });
});
