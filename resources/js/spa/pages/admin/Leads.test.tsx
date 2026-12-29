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
  instagram_handle: '',
  email: '',
  website: '',
  type: '',
  type_label: null,
  city: '',
  region: '',
  found_at: '',
  import_batch: null,
  last_contacted_at_label: null,
  record_line: 'Added 1 Oct 2026',
  converted_user_id: null,
  contact_links: { tel: 'tel:+96170123456', whatsapp: 'https://wa.me/96170123456', instagram: null, email: null, website: null },
  ...extra,
});

function list(rows: unknown[], extra: { filtered?: boolean; total?: number; lastPage?: number; page?: number } = {}) {
  return {
    data: {
      rows,
      status_options: [{ value: 'not_contacted', label: 'Not contacted' }, { value: 'contacted', label: 'Contacted' }],
      source_options: [{ value: 'referral', label: 'Referral' }, { value: 'event', label: 'Event' }],
      type_options: [],
      region_options: [],
      batch_options: [],
      contact_options: [],
      per_page_options: [25, 50, 100],
      new_this_week_days: 7,
      import: { sheet: 'New leads', max_file_kb: 5120 },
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
  await press(byRole(page.root, 'button', `Edit ${name}`));
  return waitFor(() => byRole(page.root, 'dialog', 'Edit lead'), 'the edit dialog');
}

/** How a person deletes a row: the confirmation comes next. */
async function actDelete(page: { root: HTMLElement }, name: string) {
  await press(byRole(page.root, 'button', `Delete ${name}`));
  return waitFor(() => byRole(page.root, 'alertdialog', 'Delete lead?'), 'the delete confirmation');
}

/** How a person narrows the list by a status: it applies at once, with no Apply button. */
async function actFilterStatus(page: { root: HTMLElement }, value: string) {
  await choose(byLabel(page.root, 'Status'), value);
}

const CARD_LABELS: Record<string, string> = { total: 'Total leads', new_this_week: 'New this week', contacted: 'Contacted', interested: 'Interested', subscribed: 'Subscribed', overdue: 'Overdue' };
const cards = (page: { root: HTMLElement }) => Array.from(page.root.querySelectorAll<HTMLButtonElement>('section[aria-label="Lead summary"] [data-slot="stat-card-link"] > button'));
const card = (page: { root: HTMLElement }, key: string) => cards(page).find((button) => button.getAttribute('aria-label')?.startsWith(`${CARD_LABELS[key]}:`)) ?? null;
const rana = () => lead('l1', 'Dr. Rana Aoun');

describe('admin leads: list', () => {
  it('asks for the first page with no filters, and titles the page', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual(params);
    expect(page.meta().title).toBe('Leads');
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);
    expect(hasText(page.root, 'Referral')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('shows six summary cards over all leads that set filters without toggling them off, and Total resets them', async () => {
    const page = await open([rana()], {}, { filtered: true, total: 1 });

    expect(cards(page)).toHaveLength(6);
    expect(card(page, 'total')?.parentElement?.textContent).toContain('Total leads57');
    expect(card(page, 'total')?.getAttribute('aria-pressed')).toBe('true');
    await press(card(page, 'contacted'));
    await waitFor(() => page.api.last(LIST)?.params?.status === 'contacted');
    await press(card(page, 'contacted'));
    await flush();
    expect(card(page, 'contacted')?.getAttribute('aria-pressed')).toBe('true');
    expect(page.api.last(LIST)?.params?.status).toBe('contacted');

    await press(card(page, 'new_this_week'));
    await waitFor(() => page.api.last(LIST)?.params?.new_this_week === 1);
    expect(page.api.last(LIST)?.params?.status).toBe('all');
    expect(byRole(page.root, 'button', 'Remove filter New this week')).not.toBeNull();

    await press(card(page, 'total'));
    await waitFor(() => page.api.last(LIST)?.params?.new_this_week === 0);
    expect(page.api.last(LIST)?.params).toEqual(params);
  });

  it('shows main\'s two empty states, and no add button while filtered', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'Nothing here yet')).toBe(true);
    expect(hasText(none.root, 'Add therapists you have talked to, or import the weekly lead file.')).toBe(true);
    expect(byRole(none.root, 'button', 'Add your first lead')).not.toBeNull();

    await actFilterStatus(none, 'contacted');
    await waitFor(() => hasText(none.root, 'No leads match your filters.'));
    expect(byRole(none.root, 'button', 'Add your first lead')).toBeNull();
  });

  it('has main\'s columns, with no Followers column and no New this week checkbox', async () => {
    const page = await open();

    const headers = [...page.root.querySelectorAll('thead th')].map((th) => th.textContent ?? '');
    expect(headers).toHaveLength(7);
    expect(headers.join('|')).not.toContain('Followers');
    expect(hasText(page.root, 'New this week only')).toBe(false);
    expect(hasText(page.root, '#1')).toBe(true);
  });

  it('sorts on the server from the headers, keeping sort and page size in the URL', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', /^Lead, sort ascending/));
    await waitFor(() => page.api.last(LIST)?.params?.sort === 'name');
    await press(byRole(page.root, 'button', /^Lead, sorted ascending/));
    await waitFor(() => page.api.last(LIST)?.params?.direction === 'desc');
    expect(page.root.querySelector('th[aria-sort]')?.getAttribute('aria-sort')).toBe('descending');

    await choose(byLabel(page.root, 'Per page'), '50');
    await waitFor(() => page.api.last(LIST)?.params?.per_page === 50);
    await choose(byLabel(page.root, 'Sort by'), '');
    await waitFor(() => page.api.last(LIST)?.params?.sort === undefined);
    expect(page.api.last(LIST)?.params?.direction).toBe('asc');
  });

  it('changes status and follow-up date in the row', async () => {
    const page = await open([rana()], { 'PATCH /admin/leads/:id/status': {}, 'PATCH /admin/leads/:id/follow-up': {} });

    await choose(byLabel(page.root, 'Status for Dr. Rana Aoun'), 'contacted');
    await waitFor(() => page.api.last('PATCH /admin/leads/:id/status'));
    expect(page.api.last('PATCH /admin/leads/:id/status')?.data).toEqual({ status: 'contacted' });

    await typeInto(page.root.querySelector('td input[type="date"]'), '2026-10-05');
    await waitFor(() => page.api.last('PATCH /admin/leads/:id/follow-up'));
    expect(page.api.last('PATCH /admin/leads/:id/follow-up')?.data).toEqual({ follow_up_date: '2026-10-05' });
  });

  it('opens the drawer from the name, with no Delete there, and Edit lead closes it first', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Dr. Rana Aoun'));
    const drawer = await waitFor(() => byRole(page.root, 'dialog', 'Dr. Rana Aoun'), 'the drawer');
    expect(hasText(drawer, 'No notes yet.')).toBe(true);
    expect(hasText(drawer, 'Added 1 Oct 2026')).toBe(true);
    expect(hasText(drawer, 'Not recorded: type, city, region, Instagram, email, website, followers, found date')).toBe(true);
    expect(byRole(drawer, 'button', /delete/i)).toBeNull();

    await press(byRole(drawer, 'button', 'Edit lead'));
    await waitFor(() => byRole(page.root, 'dialog', 'Edit lead'), 'the edit dialog');
    expect(byRole(page.root, 'dialog', 'Dr. Rana Aoun')).toBeNull();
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

    await press(byRole(page.root, 'button', 'Next page'));
    await waitFor(() => page.api.last(LIST)?.params?.page === 2);
  });

  it('applies a filter at once, with no Apply button, and goes back to page one', async () => {
    const page = await open([lead('l1', 'Dr. Rana Aoun')], {}, { total: 40, lastPage: 2 });
    expect(byRole(page.root, 'button', 'Apply')).toBeNull();

    await press(byRole(page.root, 'button', 'Next page'));
    await waitFor(() => page.api.last(LIST)?.params?.page === 2);

    await actFilterStatus(page, 'contacted');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'contacted');
    expect(page.api.last(LIST)?.params).toEqual({ ...params, status: 'contacted', page: 1 });
  });

  it('sends the search after a pause in typing, trimmed, and shows Clear only while something is set', async () => {
    const page = await open();
    expect(byRole(page.root, 'button', 'Clear all')).toBeNull();

    await typeInto(byLabel(page.root, 'Search leads'), '  rana ');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'rana', 'the debounced search');
    expect(page.api.last(LIST)?.params).toEqual({ ...params, search: 'rana' });
  });

  it('clears every filter, the search box and the page with one Clear', async () => {
    const page = await open();

    await actFilterStatus(page, 'contacted');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'contacted');
    await press(await waitFor(() => { return byRole(page.root, 'button', 'Clear all'); }));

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

describe('admin leads: bulk bar', () => {
  it('applies to the selection, shows main\'s errors, and clears the selection after a write', async () => {
    const page = await open([rana()], { 'POST /admin/leads/bulk-update': { data: { updated: true, count: 1 } } });

    await press(byLabel(page.root, 'Select Dr. Rana Aoun'));
    expect(hasText(page.root, '1 lead selected')).toBe(true);
    await press(byRole(page.root, 'button', 'Apply'));
    expect(hasText(page.root, 'Choose a status to apply.')).toBe(true);
    await press(byRole(page.root, 'button', 'Set date'));
    expect(hasText(page.root, 'Choose a follow-up date, or use Clear date.')).toBe(true);
    expect(page.api.calls('POST /admin/leads/bulk-update')).toHaveLength(0);

    await press(byRole(page.root, 'button', 'Clear date'));
    await waitFor(() => page.api.last('POST /admin/leads/bulk-update'));
    expect(page.api.last('POST /admin/leads/bulk-update')?.data).toEqual({ ids: ['l1'], change_follow_up: true, follow_up_date: null });
    await waitFor(() => !hasText(page.root, '1 lead selected'), 'the selection to clear');
  });

  it('confirms a bulk delete, and drops the selection on a page change', async () => {
    const page = await open([rana()], { 'POST /admin/leads/bulk-delete': { data: { deleted: true, count: 1 } } }, { total: 40, lastPage: 2 });

    await press(byLabel(page.root, /^Select all leads on this page/));
    await press(byRole(page.root, 'button', 'Next page'));
    await flush();
    expect(hasText(page.root, '1 lead selected')).toBe(false);

    await press(byLabel(page.root, 'Select Dr. Rana Aoun'));
    await press(byRole(page.root, 'button', 'Delete'));
    const ask = await waitFor(() => byRole(page.root, 'alertdialog', 'Delete selected leads?'));
    expect(hasText(ask, 'Permanently delete 1 lead? This cannot be undone.')).toBe(true);
    await press(byRole(ask, 'button', 'Delete leads'));
    await waitFor(() => page.api.last('POST /admin/leads/bulk-delete'));
    expect(page.api.last('POST /admin/leads/bulk-delete')?.data).toEqual({ ids: ['l1'] });
  });
});

describe('admin leads: import', () => {
  it('previews as soon as a file is chosen, then imports and shows the result in the same modal', async () => {
    const row = { row: 2, name: 'Dr. Noor Saab', phone: '+96170999888', instagram_handle: '', email: '', city: '', warnings: [] };
    const page = await open([rana()], {
      'POST /admin/leads/import/preview': {
        data: {
          token: 't', file_name: 'leads.xlsx', batch: 'B1', list_limit: 50, warning_count: 0, warnings: [],
          counts: { new: 60, duplicate: 0, already_therapist: 0, invalid: 0, total: 60 },
          new: [row], duplicates: [], already_therapist: [], invalid: [],
        },
      },
      'POST /admin/leads/import/confirm': { data: { file_name: 'leads.xlsx', batch: 'B1', counts: { created: 60, filled: 0, skipped_duplicates: 0, skipped_already_therapist: 0, invalid: 0 } } },
    });

    await press(byRole(page.root, 'button', 'Import leads'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Import leads'));
    const input = dialog.querySelector('input[type="file"]') as HTMLInputElement;
    Object.defineProperty(input, 'files', { configurable: true, value: [new File(['x'], 'leads.xlsx')] });
    await act(async () => {
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    await waitFor(() => hasText(dialog, 'Showing the first 1 of 60.'), 'the preview');
    expect(hasText(dialog, 'leads.xlsx: 60 rows read. Batch B1.')).toBe(true);
    expect(byRole(dialog, 'button', 'Choose another file')).not.toBeNull();
    await press(byRole(dialog, 'button', 'Import 60 new leads'));
    await waitFor(() => hasText(dialog, 'Import finished'));
    expect(page.api.last('POST /admin/leads/import/confirm')?.data).toEqual({ token: 't', file_name: 'leads.xlsx' });
    await press(byRole(dialog, 'button', 'Done'));
    await waitFor(() => byRole(page.root, 'dialog', 'Import leads') === null);
  });
});
