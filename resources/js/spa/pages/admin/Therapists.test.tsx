// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '../../lib/toast/toast';
import { TherapistsPage } from './Therapists';

vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn() }));

/*
 * Characterisation test (UI standardization, Phase 7B) for admin Therapists: requests, filters, the active switch,
 * copy email, delete with confirmation and the states. Only the `act*` helpers know how filters are applied and
 * rows operated.
 */

const URL = '/admin-dashboard/therapists';
const LIST = 'GET /admin/therapists';

const therapist = (id: string, name: string, extra: Record<string, unknown> = {}) => ({
  id,
  name,
  initials: name.slice(0, 2).toUpperCase(),
  type: 'Physiotherapist',
  phone_display: '+961 70 123 456',
  email: `${id}@example.test`,
  subscription: { label: 'Pro · ends Jan 5', variant: 'success' },
  is_active: true,
  ...extra,
});

function list(rows: unknown[], extra: { total?: number; lastPage?: number } = {}) {
  return {
    data: rows,
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: 1, last_page: extra.lastPage ?? 1 },
    stats: { total: 31, active: 28, expiring_soon: 2 },
    plans: [{ id: 'p1', name: 'Pro' }],
    phone_countries: [],
  };
}

async function open(rows: unknown[] = [therapist('t1', 'Dr. Rana Aoun')], routes: Record<string, unknown> = {}, extra = {}) {
  const page = await renderPage(<TherapistsPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

type Opened = { root: HTMLElement; api: { last: (key: string) => { params?: Record<string, unknown> } | undefined } };

/** The three filter selects, in order: account status, plan, ending. */
const selects = (page: { root: HTMLElement }) => Array.from(page.root.querySelectorAll('select')) as HTMLSelectElement[];

/** How a person narrows the list: Apply is pressed when the page has one, otherwise it applies by itself. */
async function actFilter(page: Opened, change: { search?: string; status?: string; plan?: string; ending?: string }, expected: Record<string, unknown>) {
  if (change.search !== undefined) await typeInto(page.root.querySelector('input'), change.search);
  if (change.status !== undefined) await choose(selects(page)[0], change.status);
  if (change.plan !== undefined) await choose(selects(page)[1], change.plan);
  if (change.ending !== undefined) await choose(selects(page)[2], change.ending);
  const apply = byRole(page.root, 'button', 'Apply');
  if (apply) await press(apply);
  await waitFor(() => Object.entries(expected).every(([name, value]) => page.api.last(LIST)?.params?.[name] === value), 'the filtered request');
}

/** How a person deletes a row: the confirmation comes next. */
async function actDelete(page: { root: HTMLElement }, name: string) {
  const direct = byRole(page.root, 'button', 'Delete');
  if (direct) {
    await press(direct);
  } else {
    await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu'));
  }
  return waitFor(() => byRole(page.root, 'alertdialog', 'Delete therapist'), 'the delete confirmation');
}

describe('admin therapists: list', () => {
  it('asks for page one with the default filters, and shows the row', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual({ page: 1, search: '', status: 'all', ending_within: 'all' });
    expect(page.meta().title).toBe('Therapists');
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);
    expect(hasText(page.root, 'Pro · ends Jan 5')).toBe(true);
    expect(hasText(page.root, '31')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('has main’s subtitle, stat captions and filter labels, and no card the server does not count', async () => {
    const page = await open();

    expect(hasText(page.root, 'Manage therapist accounts, subscriptions, and platform access.')).toBe(true);
    expect(hasText(page.root, 'All therapists on the platform')).toBe(true);
    expect(hasText(page.root, 'Accounts currently active')).toBe(true);
    expect(hasText(page.root, 'Subscriptions expiring within 30 days')).toBe(true);
    expect(hasText(page.root, 'Total therapists')).toBe(true);
    expect(Array.from(page.root.querySelectorAll('label, [role="group"] span')).some((node) => node.textContent === 'Suspended')).toBe(false);
    expect(byLabel(page.root, 'Status')).not.toBeNull();
    expect(byLabel(page.root, 'Subscription')).not.toBeNull();
    expect(byLabel(page.root, 'Ending')).not.toBeNull();
  });

  it('links the name to the therapist, with the id encoded', async () => {
    const page = await open();

    expect(byRole(page.root, 'link', 'Dr. Rana Aoun')?.getAttribute('href')).toBe('/admin-dashboard/therapist-details?therapist_id=t1');
    expect(Array.from(page.root.querySelectorAll('a')).some((a) => a.getAttribute('href') === '/admin-dashboard/therapist-details?therapist_id=t1' && /view/i.test(a.getAttribute('aria-label') || a.textContent || ''))).toBe(true);
  });

  it('filters by search, status, plan and ending, each starting at page one', async () => {
    const page = await open([therapist('t1', 'Dr. Rana Aoun')], {}, { total: 40, lastPage: 2 });

    await actFilter(page, { search: 'rana', status: 'suspended' }, { search: 'rana', status: 'suspended', page: 1 });
    await waitFor(() => selects(page)[1].querySelector('option[value="p1"]'), 'the plan choices');
    await actFilter(page, { plan: 'p1', ending: 'week' }, { plan_id: 'p1', ending_within: 'week', status: 'suspended', page: 1 });
  });

  it('shows the plan state with the time left, and filters by it', async () => {
    const page = await open([{ ...therapist('t1', 'Dr. Rana Aoun'), plan_state: { state: 'grace' as const, days: 2 } }]);

    expect(hasText(page.root, 'Grace days left: 2')).toBe(true);
    await choose(selects(page)[3], 'read_only');
    await waitFor(() => page.api.last(LIST)?.params?.plan_state === 'read_only', 'the filtered request');
  });

  it('shows the empty copy, and a retryable error when the list fails', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'No therapists found')).toBe(true);
    none.unmount();

    const page = await renderPage(<TherapistsPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });
    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No therapists found')).toBe(false);
    page.api.on(LIST, list([therapist('t1', 'Dr. Rana Aoun')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Dr. Rana Aoun'));
  });

  it('pages forward only when there is more than one page', async () => {
    const page = await open([therapist('t1', 'Dr. Rana Aoun')], {}, { total: 40, lastPage: 2 });

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => page.api.last(LIST)?.params?.page === 2, 'page two');
  });
});

describe('admin therapists: row actions', () => {
  it('suspends an account only after confirming, and says so in the toast', async () => {
    const page = await open([therapist('t1', 'Dr. Rana Aoun')], { 'PATCH /admin/therapists/:id/active': { data: { is_active: false } } });

    await key(byRole(page.root, 'button', 'More actions for Dr. Rana Aoun'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Suspend account'), 'the row menu'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog', 'Suspend account'), 'the suspend confirmation');
    expect(hasText(confirm, 'They are signed out of every device')).toBe(true);
    expect(page.api.calls('PATCH /admin/therapists/:id/active')).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Suspend account'));
    await waitFor(() => page.api.last('PATCH /admin/therapists/:id/active'), 'the suspend request');
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.url).toBe('/admin/therapists/t1/active');
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.data).toEqual({ is_active: false });
    await waitFor(() => vi.mocked(toast).mock.calls.length > 0, 'the toast');
    expect(vi.mocked(toast).mock.calls[0][0]).toMatchObject({ title: 'Therapist suspended', status: 'warning' });
  });

  it('activates a suspended account from the row menu after confirming', async () => {
    const page = await open([therapist('t1', 'Dr. Rana Aoun', { is_active: false })], { 'PATCH /admin/therapists/:id/active': { data: { is_active: true } } });

    expect(hasText(page.root, 'Suspended')).toBe(true);
    await key(byRole(page.root, 'button', 'More actions for Dr. Rana Aoun'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Activate account'), 'the row menu'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog', 'Activate account'), 'the activate confirmation');
    await press(byRole(confirm, 'button', 'Activate account'));
    await waitFor(() => page.api.last('PATCH /admin/therapists/:id/active'), 'the activate request');
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.data).toEqual({ is_active: true });
  });

  it('copies the email to the clipboard', async () => {
    const written: string[] = [];
    Object.defineProperty(window.navigator, 'clipboard', { value: { writeText: async (text: string) => { written.push(text); } }, configurable: true });
    const page = await open();

    await press(byRole(page.root, 'button', /copy.*t1@example\.test/i));
    await waitFor(() => written.length > 0, 'the copy');
    expect(written).toEqual(['t1@example.test']);
  });

  it('deletes only after confirming, and names the therapist', async () => {
    const page = await open([therapist('t1', 'Dr. Rana Aoun')], { 'DELETE /admin/therapists/:id': {} });

    const confirm = await actDelete(page, 'Dr. Rana Aoun');
    expect(hasText(confirm, 'Are you sure you want to delete Dr. Rana Aoun?')).toBe(true);
    expect(hasText(confirm, 'This action cannot be undone.')).toBe(true);
    expect(page.api.calls('DELETE /admin/therapists/:id')).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Delete therapist'));
    await waitFor(() => page.api.last('DELETE /admin/therapists/:id'), 'the delete request');
    expect(page.api.last('DELETE /admin/therapists/:id')?.url).toBe('/admin/therapists/t1');
  });

  it('opens the therapist when a row is clicked, but not from its action menu', async () => {
    const page = await open([therapist('t1', 'Dr. Rana Aoun')], { 'DELETE /admin/therapists/:id': {} });

    await actDelete(page, 'Dr. Rana Aoun');
    expect(page.location().pathname).toBe('/admin-dashboard/therapists');

    await press(byRole(page.root, 'button', 'Cancel'));
    await press(page.root.querySelector('tbody tr') as HTMLElement);
    await waitFor(() => page.location().pathname === '/admin-dashboard/therapist-details', 'the details page');
    expect(page.location().search).toBe('?therapist_id=t1');
  });

  it('opens the add therapist dialog', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Add therapist'));
    await waitFor(() => byRole(page.root, 'dialog'), 'the add dialog');
  });
});

describe('admin therapists: summary cards', () => {
  it('show as loading, not as zero, until the list arrives', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<TherapistsPage />, {
      path: '/admin-dashboard/therapists',
      panel: 'admin',
      routes: { 'GET /admin/therapists': () => new Promise((resolve) => { release = resolve; }) },
    });

    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBeGreaterThanOrEqual(1);

    release({
      data: [],
      meta: { total: 0, per_page: 20, current_page: 1, last_page: 1 },
      stats: { total: 31, active: 28, expiring_soon: 2 },
      plans: [],
      phone_countries: [],
    });
    await waitFor(() => hasText(page.root, '31'), 'the total therapists number');
    await flush();
    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(0);
  });
});
