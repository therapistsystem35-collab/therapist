// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { invalid, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, flush, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioPatientsPage } from './Patients';

/*
 * Characterisation test (UI standardization, Phase 0). It records what the page does today, so the
 * redesign can be checked against it: requests, payloads, navigation and the states it can be in.
 * It never looks at classes or markup shape. Both the table and the phone list render in jsdom
 * (the breakpoint is CSS), so queries take the first match.
 */

type Row = { id: string; name: string; initials: string; phone: string; email: string | null; portal_label: string; portal_variant: string; has_open_case: boolean; is_pinned: boolean };

const row = (id: string, name: string, extra: Partial<Row> = {}): Row => ({
  id,
  name,
  initials: name.slice(0, 2).toUpperCase(),
  phone: '+961 70 111 222',
  email: `${id}@example.test`,
  portal_label: 'Active',
  portal_variant: 'active',
  has_open_case: true,
  is_pinned: false,
  ...extra,
});

function list(rows: Row[], extra: Record<string, unknown> = {}) {
  return {
    data: {
      rows,
      stats: { caseload: rows.length, open_cases: rows.length, closed_cases: 0, pinned_count: rows.filter((r) => r.is_pinned).length, pin_limit: 2 },
      pin_sort: true,
      phone_countries: [],
    },
    meta: { per_page: 20, next_cursor: null, prev_cursor: null, has_more: false },
    total: rows.length,
    ...extra,
  };
}

const URL = '/physio-dashboard/patients';
const LIST = 'GET /physio/patients';

describe('physio patients list', () => {
  it('reads its filters from the URL and sends them with the list request', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: `${URL}?q=ali&case=open&account=active&practice=clinic`,
      routes: { [LIST]: list([row('p1', 'Ali Haddad')]) },
    });

    await waitFor(() => hasText(page.root, 'Ali Haddad'));
    expect(page.api.last(LIST)?.params).toEqual({ q: 'ali', case: 'open', account: 'active', practice: 'clinic', cursor: undefined });
    expect(page.meta().title).toBe('Patients');
    expect(page.api.unmatched).toEqual([]);
  });

  it('applies the filters to the URL and the next request at once, and clears them', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    await typeInto(byRole(page.root, 'textbox', 'Name, phone, or email…'), 'noor');
    await press(byRole(page.root, 'button', /^(Filters|More filters)/));
    await choose(byLabel(page.root, 'Case status'), 'closed');
    // Today Apply sends them together; on the redesigned page there is no Apply and they apply by themselves.
    const apply = byRole(page.root, 'button', 'Apply');
    if (apply) await press(apply);
    await waitFor(() => page.api.last(LIST)?.params?.q === 'noor' && page.api.last(LIST)?.params?.case === 'closed');

    expect(page.location().search).toBe('?q=noor&case=closed');
    expect(page.api.last(LIST)?.params).toMatchObject({ q: 'noor', case: 'closed', account: 'all', practice: 'all' });

    // Clear waits while the list is fetching.
    await press(await waitFor(() => { const clear = byRole(page.root, 'button', 'Clear'); return clear && !clear.hasAttribute('disabled') ? clear : null; }));
    await flush();
    expect(page.location().search).toBe('');
    expect(page.api.last(LIST)?.params).toMatchObject({ q: '', case: 'all', account: 'all', practice: 'all' });
    expect((byLabel(page.root, 'Name, phone, or email…') as HTMLInputElement).value).toBe('');
    expect(byRole(page.root, 'button', 'Clear')).toBeNull();
  });

  it('shows different empty copy for no patients and for no matches', async () => {
    const empty = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([]) } });
    await waitFor(() => hasText(empty.root, 'No patients yet.'));
    empty.unmount();

    const filtered = await renderPage(<PhysioPatientsPage />, { path: `${URL}?case=open`, routes: { [LIST]: list([]) } });
    await waitFor(() => hasText(filtered.root, 'No patients match the current filters.'));
    expect(hasText(filtered.root, 'No patients yet.')).toBe(false);
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: () => ({ status: 500, data: {} }) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'Couldn’t load this')).toBe(true);
    expect(hasText(page.root, 'No patients yet.')).toBe(false);

    page.api.on(LIST, list([row('p1', 'Ali Haddad')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Ali Haddad'));
  });

  it('opens the profile on a row click, with the encrypted id in the URL', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('enc/1+x', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    await press(byRole(page.root, 'link', 'View details for Ali Haddad'));

    expect(page.location().pathname).toBe('/physio-dashboard/patients/profile');
    expect(page.location().search).toBe('?patient_id=enc%2F1%2Bx');
  });

  it('pins a patient without opening the profile, and blocks pinning past the limit', async () => {
    const rows = [row('a', 'Ali Haddad', { is_pinned: true }), row('b', 'Bella Nasr', { is_pinned: true }), row('c', 'Carl Daou')];
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list(rows), 'POST /physio/patients/:id/pin': {} } });
    await waitFor(() => hasText(page.root, 'Carl Daou'));

    expect(allByRole(page.root, 'button', 'Pin patient')[0].hasAttribute('disabled')).toBe(true);
    const unpin = allByRole(page.root, 'button', 'Unpin patient')[0];
    expect(unpin.getAttribute('aria-pressed')).toBe('true');

    await press(unpin);
    expect(page.api.calls('POST /physio/patients/:id/pin').map((r) => r.url)).toEqual(['/physio/patients/a/pin']);
    expect(page.location().pathname).toBe(URL);
  });

  it('pages with the cursor the server sent', async () => {
    const first = list([row('a', 'Ali Haddad')], { meta: { per_page: 1, next_cursor: 'CUR2', prev_cursor: null, has_more: true }, total: 2 });
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: (request: RecordedRequest) => (request.params?.cursor === 'CUR2' ? list([row('b', 'Bella Nasr')]) : first) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => hasText(page.root, 'Bella Nasr'));
    expect(page.api.last(LIST)?.params?.cursor).toBe('CUR2');
  });
});

describe('physio patients: add patient', () => {
  async function open() {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      routes: { [LIST]: list([row('p1', 'Ali Haddad')]) },
    });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));
    await press(byRole(page.root, 'button', 'Add patient'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    return { page, dialog };
  }

  it('searches with the whole form, then creates a new patient and opens the profile', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', { data: { state: 'notfound', results: [] } });
    page.api.on('POST /physio/patients', { data: { id: 'new1', message: 'Patient created.' } });

    await typeInto(byLabel(dialog, 'First name'), 'Noor');
    await typeInto(byLabel(dialog, 'Last name'), 'Saab');
    await press(byRole(dialog, 'button', 'Search'));
    await waitFor(() => byRole(dialog, 'button', 'Create new patient'));

    expect(page.api.last('POST /physio/patients/search')?.data).toMatchObject({
      addForm_firstName: 'Noor',
      addForm_lastName: 'Saab',
      addForm_isClinicPatient: true,
      addForm_isPrivatePatient: false,
      addForm_hasGuardian: false,
    });

    await press(byRole(dialog, 'button', 'Create new patient'));
    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/profile');
    expect(page.api.last('POST /physio/patients')?.data).toMatchObject({ addForm_firstName: 'Noor', addForm_lastName: 'Saab' });
    expect(page.location().search).toBe('?patient_id=new1');
  });

  it('links an existing record instead of creating one', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', {
      data: {
        state: 'results',
        results: [{ encrypted_user_id: 'U9', full_name: 'Noor Saab', initials: 'NS', phone: '+961 3 000 000', email: null, already_mine: false, profile_url: null }],
      },
    });
    page.api.on('POST /physio/patients/link', { data: { id: 'linked1', message: 'Added.' } });

    await typeInto(byLabel(dialog, 'First name'), 'Noor');
    await press(byRole(dialog, 'button', 'Search'));
    await press(await waitFor(() => byRole(dialog, 'button', 'Add to my list')));

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/profile');
    expect(page.api.calls('POST /physio/patients/link')).toHaveLength(1);
    expect(page.api.calls('POST /physio/patients')).toHaveLength(0);
  });

  it('keeps the modal open and shows the server message on a 422', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', invalid({ addForm_phone: ['The phone is required.'] }));

    await press(byRole(dialog, 'button', 'Search'));

    await waitFor(() => hasText(page.root, 'The phone is required.'));
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('shows the guardian fields only when guardian details are included', async () => {
    const { dialog } = await open();

    expect(byLabel(dialog, 'Guardian first name')).toBeNull();
    await press(byRole(dialog, 'checkbox', 'Include guardian details'));
    expect(byLabel(dialog, 'Guardian first name')).not.toBeNull();
  });
});
