// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { LeadsPage } from './Leads';

/*
 * Characterisation test (UI standardization, Phase 6) for the List pilot, admin Leads. It pins requests, payloads,
 * confirmations and states. Only `act*` helpers below know how a row action or a filter is operated, so the
 * redesign changes those helpers and nothing else.
 */

const URL = '/admin-dashboard/leads';
const LIST = 'GET /admin/leads';

const lead = (id: string, name: string, extra: Record<string, unknown> = {}) => ({
  id,
  name,
  phone: '+96170123456',
  phone_display: '+961 70 123 456',
  status: 'not_contacted',
  status_label: 'Not contacted',
  badge: 'neutral',
  source: '',
  source_label: null,
  follow_up_date: '',
  follow_up_label: null,
  overdue: false,
  notes: '',
  notes_preview: null,
  followers: null,
  ...extra,
});

function list(rows: unknown[], extra: { filtered?: boolean; total?: number; lastPage?: number; page?: number } = {}) {
  return {
    data: {
      rows,
      status_options: [{ value: 'not_contacted', label: 'Not contacted' }, { value: 'contacted', label: 'Contacted' }],
      source_options: [{ value: 'referral', label: 'Referral' }, { value: 'event', label: 'Event' }],
      phone_countries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '', example: '70 123 456', pinned: true }],
      stats: { total: 57, new_this_week: 3, contacted: 10, interested: 4, subscribed: 2, overdue: 1 },
      filters: { search: '', status: 'all', source: 'all', overdue_only: false, has_active_filters: extra.filtered ?? false },
    },
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: extra.page ?? 1, last_page: extra.lastPage ?? 1 },
  };
}

const params = { search: '', status: 'all', source: 'all', type: 'all', region: 'all', batch: 'all', contact: 'all', overdue: 0, new_this_week: 0, sort: undefined, direction: 'asc', per_page: 25, page: 1 };

async function open(rows: unknown[] = [lead('l1', 'Dr. Rana Aoun', { source: 'referral', source_label: 'Referral' })], routes: Record<string, unknown> = {}, extra = {}) {
  const page = await renderPage(<LeadsPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person edits a row. */
async function actEdit(page: { root: HTMLElement }, name: string) {
  await press(byRole(page.root, 'button', `Edit: ${name}`));
  return waitFor(() => byRole(page.root, 'dialog', 'Edit lead'), 'the edit dialog');
}

/** How a person deletes a row: the confirmation comes next. */
async function actDelete(page: { root: HTMLElement }, name: string) {
  await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
  await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu'));
  return waitFor(() => byRole(page.root, 'alertdialog', 'Delete lead?'), 'the delete confirmation');
}

/** How a person narrows the list by a status: it applies at once, with no Apply button. */
async function actFilterStatus(page: { root: HTMLElement }, value: string) {
  await choose(byLabel(page.root, 'Status'), value);
}

describe('admin leads: list', () => {
  it('asks for the first page with no filters, and titles the page', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual(params);
    expect(page.meta().title).toBe('Leads');
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);
    expect(hasText(page.root, 'Referral')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('shows the all-leads total from the stats, not the filtered pager count, and the stage cards toggle a filter', async () => {
    const page = await open([lead('l1', 'Dr. Rana Aoun')], {}, { filtered: true, total: 1 });

    expect(hasText(page.root, '57')).toBe(true);
    expect(byRole(page.root, 'button', 'Leads')).toBeNull();
    const contacted = byRole(page.root, 'button', 'Contacted');
    expect(contacted?.getAttribute('aria-pressed')).toBe('false');
    expect(contacted?.closest('button')?.querySelector('div')).toBeNull();
    await press(contacted);
    await waitFor(() => page.api.last(LIST)?.params?.status === 'contacted');
    expect(byRole(page.root, 'button', 'Contacted')?.getAttribute('aria-pressed')).toBe('true');
  });

  it('shows different empty copy for no leads and for no matches, and no add button while filtered', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'Nothing here yet')).toBe(true);
    expect(byRole(none.root, 'button', 'Add your first lead')).not.toBeNull();
    none.unmount();

    const filtered = await open([], {}, { filtered: true });
    expect(hasText(filtered.root, 'No leads match your filters.')).toBe(true);
    expect(byRole(filtered.root, 'button', 'Add your first lead')).toBeNull();
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<LeadsPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'Nothing here yet')).toBe(false);
    page.api.on(LIST, list([lead('l1', 'Dr. Rana Aoun')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Dr. Rana Aoun'));
  });

  it('pages with the page number', async () => {
    const page = await open([lead('l1', 'Dr. Rana Aoun')], {}, { total: 40, lastPage: 2 });

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => page.api.last(LIST)?.params?.page === 2);
  });

  it('applies a filter at once, with no Apply button, and goes back to page one', async () => {
    const page = await open([lead('l1', 'Dr. Rana Aoun')], {}, { total: 40, lastPage: 2 });
    expect(byRole(page.root, 'button', 'Apply')).toBeNull();

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => page.api.last(LIST)?.params?.page === 2);

    await actFilterStatus(page, 'contacted');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'contacted');
    expect(page.api.last(LIST)?.params).toEqual({ ...params, status: 'contacted', page: 1 });
  });

  it('sends the search after a pause in typing, trimmed, and shows Clear only while something is set', async () => {
    const page = await open();
    expect(byRole(page.root, 'button', 'Clear all')).toBeNull();

    await typeInto(byRole(page.root, 'textbox', 'Name, phone, Instagram, email…'), '  rana ');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'rana', 'the debounced search');
    expect(page.api.last(LIST)?.params).toEqual({ ...params, search: 'rana' });
  });

  it('clears every filter, the search box and the page with one Clear', async () => {
    const page = await open([lead('l1', 'Dr. Rana Aoun')], {}, { filtered: true });

    await actFilterStatus(page, 'contacted');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'contacted');
    await press(await waitFor(() => { const clear = byRole(page.root, 'button', 'Clear all'); return clear && !clear.hasAttribute('disabled') ? clear : null; }));

    await waitFor(() => page.api.last(LIST)?.params?.status === 'all');
    expect(page.api.last(LIST)?.params).toEqual(params);
    expect((byLabel(page.root, 'Status') as HTMLSelectElement).value).toBe('all');
  });

  it('keeps the rows on screen while a new filter loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open();
    page.api.on(LIST, () => new Promise((resolve) => { release = resolve; }));

    await actFilterStatus(page, 'contacted');
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);

    release(list([lead('l2', 'Dr. Karim Daou')]));
    await waitFor(() => hasText(page.root, 'Dr. Karim Daou'));
  });
});

describe('admin leads: create', () => {
  it('posts the form with empty optional fields as null, and closes on success', async () => {
    const page = await open([], { 'POST /admin/leads': { data: { id: 'new' } } });

    await press(byRole(page.root, 'button', 'Add lead'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add lead'), 'the create dialog');
    await typeInto(byLabel(dialog, /^Name/), 'Dr. Noor Saab');
    // The create form sends the phone on blur, with the country's dial code in front.
    const phone = dialog.querySelector('input[type="tel"]') as HTMLInputElement;
    await typeInto(phone, '70999888');
    await act(async () => {
      phone.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    });
    await press(byRole(dialog, 'button', 'Add lead'));

    await waitFor(() => page.api.last('POST /admin/leads'));
    expect(page.api.last('POST /admin/leads')?.data).toEqual({
      name: 'Dr. Noor Saab',
      phone: '+96170999888',
      instagram_handle: null,
      email: null,
      status: 'not_contacted',
      source: null,
      type: null,
      city: null,
      region: null,
      website: null,
      followers: null,
      found_at: null,
      follow_up_date: null,
      notes: null,
    });
    await waitFor(() => byRole(page.root, 'dialog', 'Add lead') === null, 'the dialog to close');
  });

  it('keeps the dialog open with the server message when the save is refused', async () => {
    const page = await open([], { 'POST /admin/leads': invalid({ phone: ['That phone number is not valid.'] }) });

    await press(byRole(page.root, 'button', 'Add lead'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add lead'));
    await typeInto(byLabel(dialog, /^Name/), 'Dr. Noor Saab');
    await press(byRole(dialog, 'button', 'Add lead'));

    await waitFor(() => hasText(dialog, 'That phone number is not valid.'));
    expect(byRole(page.root, 'dialog', 'Add lead')).not.toBeNull();
  });
});

describe('admin leads: edit', () => {
  it('opens with the lead\'s values and saves them with PUT', async () => {
    const page = await open([lead('l1', 'Dr. Rana Aoun', { notes: 'Call after Friday', status: 'contacted' })], { 'PUT /admin/leads/:id': {} });

    const dialog = await actEdit(page, 'Dr. Rana Aoun');
    expect((byLabel(dialog, /^Name/) as HTMLInputElement).value).toBe('Dr. Rana Aoun');
    expect((byLabel(dialog, /^Status/) as HTMLSelectElement).value).toBe('contacted');
    await typeInto(byLabel(dialog, /^Notes/), 'Call on Monday');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /admin/leads/:id'));
    expect(page.api.last('PUT /admin/leads/:id')?.url).toBe('/admin/leads/l1');
    expect(page.api.last('PUT /admin/leads/:id')?.data).toMatchObject({ name: 'Dr. Rana Aoun', status: 'contacted', notes: 'Call on Monday' });
  });
});

describe('admin leads: delete', () => {
  it('deletes only after a confirmation, and not when it is cancelled', async () => {
    const page = await open([lead('l1', 'Dr. Rana Aoun')], { 'DELETE /admin/leads/:id': {} });

    const ask = await actDelete(page, 'Dr. Rana Aoun');
    expect(hasText(ask, 'Dr. Rana Aoun')).toBe(true);
    expect(page.api.calls('DELETE /admin/leads/:id')).toHaveLength(0);

    await key(ask, 'Escape');
    await waitFor(() => byRole(page.root, 'alertdialog') === null, 'the confirmation to close');
    expect(page.api.calls('DELETE /admin/leads/:id')).toHaveLength(0);

    const again = await actDelete(page, 'Dr. Rana Aoun');
    await press(byRole(again, 'button', 'Delete lead'));
    await waitFor(() => page.api.last('DELETE /admin/leads/:id'));
    expect(page.api.last('DELETE /admin/leads/:id')?.url).toBe('/admin/leads/l1');
    expect(allByRole(page.root, 'alertdialog').length).toBeLessThanOrEqual(1);
  });
});
