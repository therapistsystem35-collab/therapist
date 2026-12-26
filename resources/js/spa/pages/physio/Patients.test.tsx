// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { invalid, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, flush, hasText, press, textOf, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioPatientsPage } from './Patients';

/*
 * Characterisation test (UI standardization, Phase 0). It records what the page does today, so the
 * redesign can be checked against it: requests, payloads, navigation and the states it can be in.
 * It never looks at classes or markup shape. jsdom is 1024 px wide, so the table renders, not the
 * phone list.
 *
 * Written to survive the presentation refactor: field labels are matched by prefix (a "*" or
 * "(optional)" suffix may follow), "More filters" is pressed only when it exists (on desktop the
 * filters may show inline), and the caseload counts are looked for anywhere on the page.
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

/** The list payload. `extra` replaces top-level keys (meta, total); `data` replaces keys inside `data` (stats, pin_sort). */
function list(rows: Row[], extra: Record<string, unknown> = {}, data: Record<string, unknown> = {}) {
  return {
    data: {
      rows,
      stats: { caseload: rows.length, open_cases: rows.length, closed_cases: 0, pinned_count: rows.filter((r) => r.is_pinned).length, pin_limit: 2 },
      pin_sort: true,
      phone_countries: [],
      ...data,
    },
    meta: { per_page: 20, next_cursor: null, prev_cursor: null, has_more: false },
    total: rows.length,
    ...extra,
  };
}

/** The whole add-patient form as the page posts it: the blank form plus what the test typed. */
function form(overrides: Record<string, unknown> = {}) {
  return {
    phone: '',
    email: '',
    first_name: '',
    middle_name: '',
    last_name: '',
    date_of_birth: '',
    gender: '',
    is_clinic_patient: true,
    is_private_patient: false,
    has_guardian: false,
    guardian_first_name: '',
    guardian_last_name: '',
    guardian_phone: '',
    guardian_relationship: '',
    ...overrides,
  };
}

/** True when some visible leaf element shows `value` as a whole number (a badge, a stat tile), wherever it sits. */
function showsNumber(root: ParentNode, value: string): boolean {
  const whole = new RegExp(`(^|[^\\d])${value}([^\\d]|$)`);
  return Array.from(root.querySelectorAll<HTMLElement>('*')).some(
    (element) => element.children.length === 0 && element.closest('[aria-hidden="true"], [hidden], [inert]') === null && whole.test(textOf(element)),
  );
}

/** The patient rows in the order the page shows them. */
function rowNames(root: ParentNode): string[] {
  return allByRole(root, 'link', /^View details for /).map((element) => (element.getAttribute('aria-label') ?? '').replace('View details for ', ''));
}

/** jsdom has no DataTransfer: a stub that keeps what dragstart set, for drop to read. */
function dataTransfer(): DataTransfer {
  const store: Record<string, string> = {};
  return {
    dropEffect: 'move',
    effectAllowed: 'all',
    types: [],
    setData: (format: string, value: string) => {
      store[format] = value;
    },
    getData: (format: string) => store[format] ?? '',
    clearData: () => undefined,
    setDragImage: () => undefined,
  } as unknown as DataTransfer;
}

async function drag(type: 'dragstart' | 'dragover' | 'drop', target: Element | null, transfer: DataTransfer): Promise<void> {
  if (!target) throw new Error(`Nothing to ${type} on.`);
  await act(async () => {
    const event = new Event(type, { bubbles: true, cancelable: true });
    Object.defineProperty(event, 'dataTransfer', { value: transfer });
    target.dispatchEvent(event);
  });
}

/** Opens "More filters" when the page has the button; on a page with inline filters there is nothing to open. */
async function openMoreFilters(root: ParentNode): Promise<void> {
  const more = byRole(root, 'button', /^(Filters|More filters)/);
  if (more) await press(more);
}

/** Runs `run` with the window as wide as a phone (the kit's useIsMobile reads innerWidth), then puts it back. */
async function atWidth<T>(width: number, run: () => Promise<T>): Promise<T> {
  const before = window.innerWidth;
  Object.defineProperty(window, 'innerWidth', { value: width, configurable: true });
  try {
    return await run();
  } finally {
    Object.defineProperty(window, 'innerWidth', { value: before, configurable: true });
  }
}

/** The visible label text of the field with this id, without the "*" or "(optional)" markers. */
function labelOf(root: ParentNode, id: string): string {
  return textOf(root.querySelector(`label[for="${id}"]`)).replace(/\(optional\)|\*/g, '').trim();
}

/** The raw label text of the field with this id, markers included. */
function rawLabelOf(root: ParentNode, id: string): string {
  return textOf(root.querySelector(`label[for="${id}"]`));
}

const URL = '/physio-dashboard/patients';
const LIST = 'GET /physio/patients';
const PINS = 'POST /physio/patients/pins';

describe('physio patients list', () => {
  it('reads its filters from the URL and sends them with the list request', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: `${URL}?q=ali&case=open&account=active&practice=clinic`,
      routes: { [LIST]: list([row('p1', 'Ali Haddad')]), 'GET /physio/recent-patients': { data: [] } },
    });

    await waitFor(() => hasText(page.root, 'Ali Haddad'));
    expect(page.api.last(LIST)?.params).toEqual({ q: 'ali', case: 'open', account: 'active', practice: 'clinic', cursor: undefined });
    expect(page.meta().title).toBe('Patients');
    expect(page.api.unmatched).toEqual([]);
  });

  it('shows the caseload, open and closed counts from the server stats', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      routes: { [LIST]: list([row('p1', 'Ali Haddad')], {}, { stats: { caseload: 12, open_cases: 7, closed_cases: 5, pinned_count: 0, pin_limit: 10 } }) },
    });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    expect(showsNumber(page.root, '12')).toBe(true);
    expect(showsNumber(page.root, '7')).toBe(true);
    expect(showsNumber(page.root, '5')).toBe(true);
  });

  it('applies the filters to the URL and the next request at once, and clears them', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    await typeInto(byRole(page.root, 'textbox', 'Name, phone, or email…'), 'noor');
    await openMoreFilters(page.root);
    await choose(byLabel(page.root, /^Case status/), 'closed');
    await waitFor(() => page.api.last(LIST)?.params?.q === 'noor' && page.api.last(LIST)?.params?.case === 'closed');

    expect(page.location().search).toBe('?q=noor&case=closed');
    expect(page.api.last(LIST)?.params).toMatchObject({ q: 'noor', case: 'closed', account: 'all', practice: 'all' });

    // Clear waits while the list is fetching.
    await press(await waitFor(() => { const clear = byRole(page.root, 'button', 'Clear filters'); return clear && !clear.hasAttribute('disabled') ? clear : null; }));
    await flush();
    expect(page.location().search).toBe('');
    expect(page.api.last(LIST)?.params).toMatchObject({ q: '', case: 'all', account: 'all', practice: 'all' });
    expect((byLabel(page.root, 'Name, phone, or email…') as HTMLInputElement).value).toBe('');
    expect(byRole(page.root, 'button', 'Clear filters')).toBeNull();
  });

  it('removes phone display separators from the list query while keeping the entered search visible', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      routes: { [LIST]: list([row('p1', 'Sarah Gg Demo', { phone: '+961 70 000 222' })]) },
    });
    await waitFor(() => hasText(page.root, 'Sarah Gg Demo'));

    const search = byRole(page.root, 'textbox', 'Name, phone, or email…') as HTMLInputElement;
    await typeInto(search, ' 000 222 ');
    await waitFor(() => page.api.last(LIST)?.params?.q === '000222', 'the normalized phone search');

    expect(page.api.last(LIST)?.params?.q).toBe('000222');
    expect((byRole(page.root, 'textbox', 'Name, phone, or email…') as HTMLInputElement).value).toBe(' 000 222 ');
    expect(hasText(page.root, 'Search: 000 222')).toBe(true);
  });

  it('has no Apply button, and no Clear button while nothing is filtered', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));
    await openMoreFilters(page.root);

    expect(byRole(page.root, 'button', 'Apply')).toBeNull();
    expect(byRole(page.root, 'button', 'Clear filters')).toBeNull();
  });

  it('names active filters in empty results and offers one clear action', async () => {
    const empty = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([]) } });
    await waitFor(() => hasText(empty.root, 'No patients yet.'));
    empty.unmount();

    const filtered = await renderPage(<PhysioPatientsPage />, { path: `${URL}?case=open`, routes: { [LIST]: list([]) } });
    await waitFor(() => hasText(filtered.root, 'No patients match the current filters.'));
    expect(hasText(filtered.root, 'No patients yet.')).toBe(false);
    expect(hasText(filtered.root, 'Case: Open')).toBe(true);
    await press(byRole(filtered.root, 'button', 'Clear filters'));
    expect(filtered.location().search).toBe('');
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

    expect(byRole(page.root, 'button', 'Pin Carl Daou')?.hasAttribute('disabled')).toBe(true);
    const unpin = byRole(page.root, 'button', 'Unpin Ali Haddad');
    expect(unpin).not.toBeNull();
    if (!unpin) return;
    expect(unpin.getAttribute('aria-pressed')).toBe('true');

    await press(unpin);
    expect(page.api.calls('POST /physio/patients/:id/pin').map((r) => r.url)).toEqual(['/physio/patients/a/pin']);
    expect(page.location().pathname).toBe(URL);
  });

  it('puts pinned rows first when the server sorts by pin, and keeps the server order when it does not', async () => {
    const rows = [row('c', 'Carl Daou'), row('a', 'Ali Haddad', { is_pinned: true }), row('b', 'Bella Nasr'), row('d', 'Dana Khoury', { is_pinned: true })];

    const sorted = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list(rows) } });
    await waitFor(() => hasText(sorted.root, 'Dana Khoury'));
    expect(rowNames(sorted.root)).toEqual(['Ali Haddad', 'Dana Khoury', 'Carl Daou', 'Bella Nasr']);
    sorted.unmount();

    const unsorted = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list(rows, {}, { pin_sort: false }) } });
    await waitFor(() => hasText(unsorted.root, 'Dana Khoury'));
    expect(rowNames(unsorted.root)).toEqual(['Carl Daou', 'Ali Haddad', 'Bella Nasr', 'Dana Khoury']);
  });

  it('saves the new pinned order when a pinned row is dragged onto another', async () => {
    const rows = [row('a', 'Ali Haddad', { is_pinned: true }), row('b', 'Bella Nasr'), row('d', 'Dana Khoury', { is_pinned: true })];
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list(rows), [PINS]: { data: { saved: true } } } });
    await waitFor(() => hasText(page.root, 'Dana Khoury'));

    const transfer = dataTransfer();
    await drag('dragstart', byRole(page.root, 'link', 'View details for Dana Khoury'), transfer);
    await drag('dragover', byRole(page.root, 'link', 'View details for Ali Haddad'), transfer);
    await drag('drop', byRole(page.root, 'link', 'View details for Ali Haddad'), transfer);

    await waitFor(() => page.api.calls(PINS).length > 0, 'the pin order request');
    expect(page.api.calls(PINS)).toHaveLength(1);
    expect(page.api.last(PINS)?.data).toEqual({ ids: ['d', 'a'] });
    expect(page.location().pathname).toBe(URL);
  });

  it('does not reorder pins when the server does not sort by pin', async () => {
    const rows = [row('a', 'Ali Haddad', { is_pinned: true }), row('d', 'Dana Khoury', { is_pinned: true })];
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list(rows, {}, { pin_sort: false }), [PINS]: { data: { saved: true } } } });
    await waitFor(() => hasText(page.root, 'Dana Khoury'));

    const transfer = dataTransfer();
    await drag('dragstart', byRole(page.root, 'link', 'View details for Dana Khoury'), transfer);
    await drag('dragover', byRole(page.root, 'link', 'View details for Ali Haddad'), transfer);
    await drag('drop', byRole(page.root, 'link', 'View details for Ali Haddad'), transfer);
    await flush();

    expect(page.api.calls(PINS)).toEqual([]);
  });

  it('pages with the cursor the server sent', async () => {
    const first = list([row('a', 'Ali Haddad')], { meta: { per_page: 1, next_cursor: 'CUR2', prev_cursor: null, has_more: true }, total: 2 });
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: (request: RecordedRequest) => (request.params?.cursor === 'CUR2' ? list([row('b', 'Bella Nasr')]) : first) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => hasText(page.root, 'Bella Nasr'));
    expect(page.api.last(LIST)?.params?.cursor).toBe('CUR2');
  });

  it('goes back with the previous cursor, and a new search starts again without a cursor', async () => {
    const first = list([row('a', 'Ali Haddad')], { meta: { per_page: 1, next_cursor: 'CUR2', prev_cursor: null, has_more: true }, total: 2 });
    const second = list([row('b', 'Bella Nasr')], { meta: { per_page: 1, next_cursor: null, prev_cursor: 'CUR1', has_more: false }, total: 2 });
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: (request: RecordedRequest) => (request.params?.cursor === 'CUR2' ? second : first) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => hasText(page.root, 'Bella Nasr'));

    await press(await waitFor(() => { const prev = byRole(page.root, 'button', /previous/i); return prev && !prev.hasAttribute('disabled') ? prev : null; }));
    await waitFor(() => hasText(page.root, 'Ali Haddad'));
    expect(page.api.last(LIST)?.params?.cursor).toBe('CUR1');

    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => hasText(page.root, 'Bella Nasr'));
    await typeInto(byRole(page.root, 'textbox', 'Name, phone, or email…'), 'ali');
    await waitFor(() => page.api.last(LIST)?.params?.q === 'ali', 'the search request');
    expect(page.api.last(LIST)?.params?.cursor).toBeUndefined();
  });
  it('has an accessible "Patients" heading and one "Add patient" button that opens the dialog', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    const heading = byRole(page.root, 'heading', 'Patients');
    expect(heading?.tagName).toBe('H1');
    const add = allByRole(page.root, 'button', 'Add patient');
    expect(add).toHaveLength(1);

    await press(add[0]);
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    expect(textOf(dialog)).toContain('Add patient');
  });

  it('uses the caseload count cards to set and clear the Case filter while keeping the select in sync', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      routes: { [LIST]: list([row('p1', 'Ali Haddad')], {}, { stats: { caseload: 12, open_cases: 7, closed_cases: 5, pinned_count: 0, pin_limit: 10 } }) },
    });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    const total = byRole(page.root, 'button', /12\s+Total/);
    const open = byRole(page.root, 'button', /7\s+Open/);
    const closed = byRole(page.root, 'button', /5\s+Closed/);
    expect(total?.getAttribute('aria-pressed')).toBe('true');
    expect(open?.getAttribute('aria-pressed')).toBe('false');
    expect(closed?.getAttribute('aria-pressed')).toBe('false');

    await press(open);
    await waitFor(() => page.api.last(LIST)?.params?.case === 'open');
    expect(page.location().search).toBe('?case=open');
    expect(byRole(page.root, 'button', /7\s+Open/)?.getAttribute('aria-pressed')).toBe('true');
    expect((byLabel(page.root, /^Case status/) as HTMLSelectElement).value).toBe('open');

    await press(byRole(page.root, 'button', /7\s+Open/));
    await waitFor(() => page.location().search === '');
    expect(byRole(page.root, 'button', /12\s+Total/)?.getAttribute('aria-pressed')).toBe('true');

    const headers = Array.from(page.root.querySelectorAll('th')).map((cell) => textOf(cell));
    expect(headers).toContain('Name');
    expect(headers).toContain('Case');
    expect(headers.filter((header) => /^(Name|Case)\b/.test(header) && /\d/.test(header))).toEqual([]);
  });

  it('shows the filters inline on desktop, with no "More filters" to press', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    expect(byRole(page.root, 'button', /^More filters/)).toBeNull();
    expect(byLabel(page.root, /^Portal status/)).not.toBeNull();
    expect(byLabel(page.root, /^Practice type/)).not.toBeNull();

    await choose(byLabel(page.root, /^Case status/), 'open');
    await waitFor(() => page.api.last(LIST)?.params?.case === 'open', 'the filtered request');
    expect(page.location().search).toBe('?case=open');
  });

  it('folds the filters into "More filters" on a phone, counting the active one', async () => {
    await atWidth(500, async () => {
      const page = await renderPage(<PhysioPatientsPage />, { path: `${URL}?case=open`, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
      await waitFor(() => hasText(page.root, 'Ali Haddad'));

      const more = byRole(page.root, 'button', 'More filters (1)');
      expect(more).not.toBeNull();
      await press(more);
      const select = await waitFor(() => byLabel(page.root, /^Case status/), 'the case filter in the drawer');
      expect((select as HTMLSelectElement).value).toBe('open');
    });
  });

  it('shows "Case: Open" on the closed select after choosing Open, and keeps the open options plain', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    const caseSelect = byLabel(page.root, /^Case status/) as HTMLSelectElement;
    const portal = byLabel(page.root, /^Portal status/) as HTMLSelectElement;
    const practice = byLabel(page.root, /^Practice type/) as HTMLSelectElement;
    await choose(caseSelect, 'open');

    const trigger = (select: HTMLSelectElement) => `${textOf(select.closest('[data-slot="native-select-wrapper"]')?.previousElementSibling)} ${select.selectedOptions[0]?.textContent}`;
    expect(trigger(byLabel(page.root, /^Case status/) as HTMLSelectElement)).toBe('Case: Open');
    expect(byLabel(page.root, /^Case status/)?.closest('[data-active]')).not.toBeNull();
    expect(portal.closest('[data-active]')).toBeNull();
    expect(trigger(portal)).toBe('Portal: All');
    expect(trigger(practice)).toBe('Practice: All');
    expect(Array.from(caseSelect.options).map((option) => option.textContent)).toEqual(['All', 'Open', 'Closed']);
    expect(Array.from(practice.options).map((option) => option.textContent)).toEqual(['All', 'Clinic', 'Private', 'Clinic + Private']);
  });

  it('shows placeholders, not zeros, in the count cards while the list loads', async () => {
    let release: () => void = () => undefined;
    const gate = new Promise<void>((resolve) => { release = resolve; });
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      routes: { [LIST]: async () => { await gate; return list([row('p1', 'Ali Haddad')], {}, { stats: { caseload: 1, open_cases: 1, closed_cases: 0, pinned_count: 0, pin_limit: 10 } }); } },
    });

    const summary = await waitFor(() => page.root.querySelector<HTMLElement>('[aria-label="Caseload summary"]'), 'the count cards');
    expect(summary.getAttribute('aria-busy')).toBe('true');
    expect(allByRole(summary, 'button').map((button) => textOf(button).trim().startsWith('—'))).toEqual([true, true, true]);

    release();
    await waitFor(() => hasText(page.root, 'Ali Haddad'));
    expect(allByRole(page.root.querySelector('[aria-label="Caseload summary"]')!, 'button').map((button) => button.getAttribute('aria-label')?.split(' ')[0])).toEqual(['1', '1', '0']);
  });

  it('keeps recently opened patients in a toolbar menu when filters are active', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: `${URL}?case=open`,
      routes: {
        [LIST]: list([row('p1', 'Ali Haddad')]),
        'GET /physio/recent-patients': { data: [
          { id: 'recent/1', name: 'Sarah Demo', initials: 'SD', file_no: 'F-91' },
          { id: 'recent/2', name: 'Omar Nasr', initials: 'ON', file_no: null },
        ] },
      },
    });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    const trigger = await waitFor(() => byRole(page.root, 'button', 'Recently opened'));
    await press(trigger);
    const menu = await waitFor(() => byRole(page.root, 'dialog', 'Recently opened'));
    expect(trigger.getAttribute('aria-expanded')).toBe('true');
    const sarah = byRole(menu, 'link', 'Sarah Demo · F-91');
    const omar = byRole(menu, 'link', 'Omar Nasr');
    expect(allByRole(menu, 'link')).toEqual([sarah, omar]);
    expect(textOf(sarah)).toContain('F-91');
    expect(omar?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=recent%2F2');
    await press(sarah);
    expect(page.location().search).toBe('?patient_id=recent%2F1');
  });

  it('draws the column headers muted and the row number muted', async () => {
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list([row('p1', 'Ali Haddad')]) } });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    expect(page.root.querySelector('thead')?.getAttribute('data-header-tone')).toBe('muted');
    const firstRow = byRole(page.root, 'link', 'View details for Ali Haddad');
    expect(firstRow?.querySelector('td')?.getAttribute('data-tone')).toBe('muted');
    expect(textOf(firstRow?.querySelector('td'))).toBe('1');
  });

  it('names each pin button after its patient, and marks only the pinned one pressed', async () => {
    const rows = [row('a', 'Sarah Demo', { is_pinned: true }), row('b', 'Bella Nasr')];
    const page = await renderPage(<PhysioPatientsPage />, { path: URL, routes: { [LIST]: list(rows, {}, { stats: { caseload: 2, open_cases: 2, closed_cases: 0, pinned_count: 1, pin_limit: 10 } }) } });
    await waitFor(() => hasText(page.root, 'Bella Nasr'));

    expect(byRole(page.root, 'button', 'Unpin Sarah Demo')?.getAttribute('aria-pressed')).toBe('true');
    expect(byRole(page.root, 'button', 'Pin Bella Nasr')?.getAttribute('aria-pressed')).toBe('false');
    expect(byRole(page.root, 'button', 'Pin Bella Nasr')?.hasAttribute('disabled')).toBe(false);
  });

  it('draws every avatar fallback on the page in one tone', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      routes: { [LIST]: list([row('a', 'Ali Haddad', { initials: 'AH' }), row('b', 'Bella Nasr', { initials: 'BN' }), row('c', 'Carl Daou', { initials: 'CD' })]) },
    });
    await waitFor(() => hasText(page.root, 'Carl Daou'));
    page.api.on('POST /physio/patients/search', {
      data: {
        state: 'results',
        results: [
          { encrypted_user_id: 'U9', full_name: 'Noor Saab', initials: 'NS', phone: '+961 3 000 000', email: null, already_mine: false, profile_url: null },
          { encrypted_user_id: 'U8', full_name: 'Zeina Kassab', initials: 'ZK', phone: '+961 3 000 001', email: null, already_mine: true, profile_url: null },
        ],
      },
    });

    await press(byRole(page.root, 'button', 'Add patient'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await typeInto(byLabel(dialog, /^First name/), 'N');
    await press(byRole(dialog, 'button', /Find patient/));
    await waitFor(() => hasText(dialog, 'Zeina Kassab'), 'the search hits');
    expect(hasText(dialog, 'Already on your list')).toBe(true);

    const fallbacks = Array.from(page.root.querySelectorAll('[data-slot="avatar-fallback"]'));
    expect(fallbacks.length).toBeGreaterThanOrEqual(5);
    const looks = new Set(fallbacks.map((element) => element.getAttribute('class') ?? ''));
    expect(looks.size).toBe(1);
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

  it('searches with the whole form, then creates a new patient with the same form and opens the profile', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', { data: { state: 'notfound', results: [] } });
    page.api.on('POST /physio/patients', { data: { id: 'new1', message: 'Patient created.' } });

    await typeInto(byLabel(dialog, /^First name/), 'Noor');
    await typeInto(byLabel(dialog, /^Last name/), 'Saab');
    await press(byRole(dialog, 'button', /Find patient/));
    await waitFor(() => byRole(dialog, 'button', 'Create new patient'));

    const expected = form({ first_name: 'Noor', last_name: 'Saab' });
    expect(page.api.last('POST /physio/patients/search')?.data).toEqual(expected);

    await press(byRole(dialog, 'button', 'Create new patient'));
    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/profile');
    expect(page.api.last('POST /physio/patients')?.data).toEqual(expected);
    expect(page.location().search).toBe('?patient_id=new1');
  });

  it('links an existing record instead of creating one, posting the form and the account id', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', {
      data: {
        state: 'results',
        results: [{ encrypted_user_id: 'U9', full_name: 'Noor Saab', initials: 'NS', phone: '+961 3 000 000', email: null, already_mine: false, profile_url: null }],
      },
    });
    page.api.on('POST /physio/patients/link', { data: { id: 'linked1', message: 'Added.' } });

    await typeInto(byLabel(dialog, /^First name/), 'Noor');
    await press(byRole(dialog, 'button', /Find patient/));
    await press(await waitFor(() => byRole(dialog, 'button', 'Add to my list')));

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/profile');
    expect(page.location().search).toBe('?patient_id=linked1');
    expect(page.api.calls('POST /physio/patients/link')).toHaveLength(1);
    expect(page.api.last('POST /physio/patients/link')?.data).toEqual({ ...form({ first_name: 'Noor' }), encrypted_user_id: 'U9' });
    expect(page.api.calls('POST /physio/patients')).toHaveLength(0);
  });

  it('keeps the modal open and shows the server message on a 422', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', invalid({ phone: ['The phone is required.'] }));

    await press(byRole(dialog, 'button', /Find patient/));

    await waitFor(() => hasText(page.root, 'The phone is required.'));
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  const fieldErrors = {
    first_name: ['The first name is required.'],
    last_name: ['The last name is required.'],
    email: ['The email must be a valid email address.'],
    is_clinic_patient: ['Choose clinic or private.'],
  };

  it.each(['search', 'create'] as const)('shows each field error from a 422 on %s and keeps the modal open', async (step) => {
    const { page, dialog } = await open();
    if (step === 'search') {
      page.api.on('POST /physio/patients/search', invalid(fieldErrors));
    } else {
      page.api.on('POST /physio/patients/search', { data: { state: 'notfound', results: [] } });
      page.api.on('POST /physio/patients', invalid(fieldErrors));
    }

    await press(byRole(dialog, 'button', /Find patient/));
    if (step === 'create') {
      await press(await waitFor(() => byRole(dialog, 'button', 'Create new patient')));
    }

    await waitFor(() => hasText(page.root, 'The first name is required.'), 'the first name error');
    for (const [message] of Object.values(fieldErrors)) {
      expect(hasText(page.root, message)).toBe(true);
    }
    expect(byLabel(dialog, /^First name/)?.getAttribute('aria-invalid')).toBe('true');
    expect(byLabel(dialog, /^Last name/)?.getAttribute('aria-invalid')).toBe('true');
    expect(byLabel(dialog, /^Email/)?.getAttribute('aria-invalid')).toBe('true');
    expect(byRole(page.root, 'dialog')).not.toBeNull();
    expect(page.location().pathname).toBe(URL);
  });

  it('starts as a clinic patient, and posts false for both when both are unticked', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', { data: { state: 'notfound', results: [] } });
    page.api.on('POST /physio/patients', { data: { id: 'new1', message: 'Patient created.' } });

    const clinic = byRole(dialog, 'button', /^Clinic/);
    const priv = byRole(dialog, 'button', /^Private/);
    expect(clinic?.getAttribute('aria-pressed')).toBe('true');
    expect(priv?.getAttribute('aria-pressed')).toBe('false');

    await press(clinic);
    expect(byRole(dialog, 'button', /^Clinic/)?.getAttribute('aria-pressed')).toBe('false');

    await press(byRole(dialog, 'button', /Find patient/));
    await press(await waitFor(() => byRole(dialog, 'button', 'Create new patient')));
    await waitFor(() => page.api.calls('POST /physio/patients').length > 0, 'the create request');

    expect(page.api.last('POST /physio/patients/search')?.data).toMatchObject({ is_clinic_patient: false, is_private_patient: false });
    expect(page.api.last('POST /physio/patients')?.data).toMatchObject({ is_clinic_patient: false, is_private_patient: false });
  });

  it('goes back to Find patient from the results with "Search again"', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', {
      data: {
        state: 'results',
        results: [{ encrypted_user_id: 'U9', full_name: 'Noor Saab', initials: 'NS', phone: '+961 3 000 000', email: null, already_mine: false, profile_url: null }],
      },
    });

    await typeInto(byLabel(dialog, /^First name/), 'Noor');
    await press(byRole(dialog, 'button', /Find patient/));
    const again = await waitFor(() => byRole(dialog, 'button', /Search again/));
    expect(byRole(dialog, 'button', /Find patient/)).toBeNull();
    expect(hasText(dialog, 'Noor Saab')).toBe(true);

    await press(again);

    expect(byRole(dialog, 'button', /Find patient/)).not.toBeNull();
    expect(byRole(dialog, 'button', /Search again/)).toBeNull();
    expect(byRole(dialog, 'button', 'Add to my list')).toBeNull();
    expect(byRole(dialog, 'button', 'Create new patient')).toBeNull();
    expect((byLabel(dialog, /^First name/) as HTMLInputElement).value).toBe('Noor');
    expect(page.api.calls('POST /physio/patients/link')).toHaveLength(0);
  });

  it('keeps the Find patient button and warns when there are too many matches', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', { data: { state: 'toomany', results: [] } });

    await typeInto(byLabel(dialog, /^First name/), 'Ali');
    await press(byRole(dialog, 'button', /Find patient/));
    await waitFor(() => hasText(dialog, 'Too many matches.'), 'the too-many warning');

    expect(byRole(dialog, 'button', /Find patient/)).not.toBeNull();
    expect(byRole(dialog, 'button', /Search again/)).toBeNull();
    expect(byRole(dialog, 'button', 'Create new patient')).toBeNull();

    await typeInto(byLabel(dialog, /^Last name/), 'Haddad');
    await press(byRole(dialog, 'button', /Find patient/));
    await waitFor(() => page.api.calls('POST /physio/patients/search').length === 2, 'the second search');
    expect(page.api.last('POST /physio/patients/search')?.data).toMatchObject({ first_name: 'Ali', last_name: 'Haddad' });
  });

  it('shows the guardian fields only when the guardian switch is on', async () => {
    const { dialog } = await open();

    const guardian = byRole(dialog, 'switch', /^Patient has a guardian/);
    expect(guardian?.getAttribute('aria-checked')).toBe('false');
    expect(byLabel(dialog, /^Guardian first name/)).toBeNull();
    await press(guardian);
    expect(byRole(dialog, 'switch', /^Patient has a guardian/)?.getAttribute('aria-checked')).toBe('true');
    expect(byLabel(dialog, /^Guardian first name/)).not.toBeNull();
    expect(byRole(dialog, 'heading', 'Guardian')).not.toBeNull();
  });

  it('lays the fields out as phone, email, first and last name, middle name, date of birth, gender and practice setting', async () => {
    const { dialog } = await open();
    const ids = ['ap-phone', 'ap-email', 'ap-first', 'ap-last', 'ap-middle', 'ap-date_of_birth', 'ap-gender', 'ap-practice'];
    const inOrder = Array.from(dialog.querySelectorAll('label[for]'))
      .map((label) => label.getAttribute('for') ?? '')
      .filter((id) => ids.includes(id));

    expect(inOrder).toEqual(ids);
    expect(ids.map((id) => labelOf(dialog, id))).toEqual(['Phone', 'Email', 'First name', 'Last name', 'Middle name', 'Date of birth', 'Gender', 'Practice setting']);
    expect(byRole(dialog, 'heading', 'Patient information')).toBeNull();
  });

  it('stars only the required fields, marks them aria-required, and explains the star once', async () => {
    const { dialog } = await open();

    expect(hasText(dialog, '(optional)')).toBe(false);
    expect(hasText(dialog, '* Required')).toBe(true);
    for (const id of ['ap-email', 'ap-middle', 'ap-date_of_birth', 'ap-gender']) {
      expect(rawLabelOf(dialog, id)).not.toContain('*');
    }
    for (const id of ['ap-phone', 'ap-first', 'ap-last']) {
      expect(rawLabelOf(dialog, id)).toContain('*');
    }
    expect(byLabel(dialog, /^First name/)?.getAttribute('aria-required')).toBe('true');
    expect(byLabel(dialog, /^Last name/)?.getAttribute('aria-required')).toBe('true');
    expect(dialog.querySelector('#ap-phone-local')?.getAttribute('aria-required')).toBe('true');
    expect(byLabel(dialog, /^Email/)?.hasAttribute('aria-required')).toBe(false);
  });

  it('hints each name field with an example, the guardian ones differing from the patient ones, and keeps the email one', async () => {
    const { dialog } = await open();
    await press(byRole(dialog, 'switch', /^Patient has a guardian/));
    const hint = (id: string) => dialog.querySelector(`#${id}`)?.getAttribute('placeholder') ?? '';

    for (const id of ['ap-first', 'ap-middle', 'ap-last', 'ap-g-first', 'ap-g-last']) {
      expect(hint(id)).not.toBe('');
    }
    const patient = ['ap-first', 'ap-middle', 'ap-last'].map(hint);
    for (const id of ['ap-g-first', 'ap-g-last']) {
      expect(patient).not.toContain(hint(id));
    }
    expect(hint('ap-g-first')).not.toBe(hint('ap-g-last'));
    expect(byLabel(dialog, /^Email/)?.getAttribute('placeholder')).toBe('name@example.com');
  });

  it('offers Create patient beside Find patient from the start, and creates without a search first', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients', { data: { id: 'new2', message: 'Patient created.' } });

    expect(byRole(dialog, 'button', /Find patient/)).not.toBeNull();
    await typeInto(byLabel(dialog, /^First name/), 'Noor');
    await typeInto(byLabel(dialog, /^Last name/), 'Saab');
    await press(byRole(dialog, 'button', 'Create patient'));

    await waitFor(() => page.location().pathname === '/physio-dashboard/patients/profile');
    expect(page.api.calls('POST /physio/patients/search')).toHaveLength(0);
    expect(page.api.calls('POST /physio/patients')).toHaveLength(1);
    expect(page.api.last('POST /physio/patients')?.data).toEqual(form({ first_name: 'Noor', last_name: 'Saab' }));
    expect(page.location().search).toBe('?patient_id=new2');
  });

  it('goes back to the lookup and keeps the phone message when a create is refused over the phone', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients', invalid({ phone: ['This phone number is already registered.'] }));

    await press(byRole(dialog, 'button', 'Create patient'));

    await waitFor(() => hasText(page.root, 'This phone number is already registered.'), 'the phone error');
    expect(byRole(dialog, 'button', /Find patient/)).not.toBeNull();
    expect(byRole(dialog, 'button', /Search again/)).toBeNull();
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('shows the patient limit message in the dialog, which stays open, when a create hits the limit', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients', invalid({ patient: ['You have reached your patient limit.'] }));

    await press(byRole(dialog, 'button', 'Create patient'));

    await waitFor(() => hasText(dialog, 'You have reached your patient limit.'), 'the limit message');
    expect(byRole(page.root, 'dialog')).not.toBeNull();
    expect(page.location().pathname).toBe(URL);
  });

  it('shows the patient limit message when linking a record hits the limit', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', {
      data: { state: 'results', results: [{ encrypted_user_id: 'U9', full_name: 'Noor Saab', initials: 'NS', phone: '+961 3 000 000', email: null, already_mine: false, profile_url: null }] },
    });
    page.api.on('POST /physio/patients/link', invalid({ patient: ['You have reached your patient limit.'] }));

    await typeInto(byLabel(dialog, /^First name/), 'Noor');
    await press(byRole(dialog, 'button', /Find patient/));
    await press(await waitFor(() => byRole(dialog, 'button', 'Add to my list')));

    await waitFor(() => hasText(dialog, 'You have reached your patient limit.'), 'the limit message');
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('shows exactly one create button once nothing matched', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', { data: { state: 'notfound', results: [] } });

    await press(byRole(dialog, 'button', /Find patient/));
    await waitFor(() => byRole(dialog, 'button', 'Create new patient'));

    expect(allByRole(dialog, 'button', /^Create/)).toHaveLength(1);
    expect(byRole(dialog, 'button', 'Create patient')).toBeNull();
  });

  it('lays the guardian out as first and last name, then phone and relationship', async () => {
    const { dialog } = await open();
    await press(byRole(dialog, 'switch', /^Patient has a guardian/));
    const ids = ['ap-g-first', 'ap-g-last', 'ap-g-phone', 'ap-g-rel'];
    const inOrder = Array.from(dialog.querySelectorAll('label[for]'))
      .map((label) => label.getAttribute('for') ?? '')
      .filter((id) => ids.includes(id));

    expect(inOrder).toEqual(ids);
  });

  it('keeps the help button, which opens the search and create rules', async () => {
    const { dialog } = await open();
    const help = byRole(dialog, 'button', 'About this form');
    expect(help?.getAttribute('aria-expanded')).toBe('false');

    await press(help);
    expect(byRole(dialog, 'button', 'About this form')?.getAttribute('aria-expanded')).toBe('true');
    expect(hasText(dialog, /Search needs a phone or any 2 fields/)).toBe(true);
  });

  it('drops the phone star once a guardian is included, and stars the guardian fields', async () => {
    const { dialog } = await open();
    expect(rawLabelOf(dialog, 'ap-phone')).toContain('*');

    await press(byRole(dialog, 'switch', /^Patient has a guardian/));

    expect(rawLabelOf(dialog, 'ap-phone')).not.toContain('*');
    expect(dialog.querySelector('#ap-phone-local')?.hasAttribute('aria-required')).toBe(false);
    for (const id of ['ap-g-first', 'ap-g-last', 'ap-g-phone', 'ap-g-rel']) {
      expect(rawLabelOf(dialog, id)).toContain('*');
    }
  });

  it('explains the lookup, keeps Find patient, and closes on Cancel without a request', async () => {
    const { page, dialog } = await open();

    expect(hasText(dialog, 'We search for an existing patient first, so no one is added twice.')).toBe(true);
    expect(byRole(dialog, 'button', /Find patient/)).not.toBeNull();

    await press(byRole(dialog, 'button', 'Cancel'));
    await waitForGone(() => byRole(page.root, 'dialog'), 'the add patient dialog');

    expect(page.api.calls('POST /physio/patients/search')).toHaveLength(0);
    expect(page.api.calls('POST /physio/patients')).toHaveLength(0);
    expect(page.api.calls('POST /physio/patients/link')).toHaveLength(0);
  });

  it('sends the picked date of birth as yyyy-MM-dd', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', { data: { state: 'notfound', results: [] } });

    const trigger = byRole(dialog, 'button', 'Pick a date');
    await press(trigger);
    const calendar = await waitFor(() => allByRole(page.root, 'dialog').find((element) => !element.contains(trigger)) ?? null, 'the calendar');
    // Month and year selects (captionLayout="dropdown"): a birth date is decades back.
    expect(calendar.querySelectorAll('select')).toHaveLength(2);
    await choose(calendar.querySelectorAll('select')[1], '1990');
    await choose(calendar.querySelectorAll('select')[0], '4');
    await press(await waitFor(() => byRole(calendar, 'button', /May 15th, 1990/), 'the 15th of May 1990'));

    await press(byRole(dialog, 'button', /Find patient/));
    await waitFor(() => page.api.calls('POST /physio/patients/search').length > 0, 'the search request');
    expect(page.api.last('POST /physio/patients/search')?.data).toEqual(form({ date_of_birth: '1990-05-15' }));
  });

  it('explains the practice setting, and posts true for both when Private is switched on too', async () => {
    const { page, dialog } = await open();
    page.api.on('POST /physio/patients/search', { data: { state: 'notfound', results: [] } });

    expect(hasText(dialog, 'A patient can be both clinic and private.')).toBe(true);
    await press(byRole(dialog, 'button', /^Private/));
    expect(byRole(dialog, 'button', /^Private/)?.getAttribute('aria-pressed')).toBe('true');
    expect(byRole(dialog, 'button', /^Clinic/)?.getAttribute('aria-pressed')).toBe('true');

    await press(byRole(dialog, 'button', /Find patient/));
    await waitFor(() => page.api.calls('POST /physio/patients/search').length > 0, 'the search request');
    expect(page.api.last('POST /physio/patients/search')?.data).toMatchObject({ is_clinic_patient: true, is_private_patient: true });
  });
});

describe('physio patients: Arabic parity', () => {
  it('isolates the phone and email, and names the portal badge from its status code, not the API label', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      locale: 'ar',
      routes: { [LIST]: list([row('p1', 'Ali Haddad', { portal_label: 'Not activated', portal_variant: 'disabled' }), row('p2', 'Sara Khalil')]) },
    });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    const isolated = [...page.root.querySelectorAll('bdi[dir="ltr"]')].map((node) => node.textContent);
    expect(isolated).toContain('+961 70 111 222');
    expect(isolated).toContain('p1@example.test');
    expect(hasText(page.root, 'Not activated')).toBe(false);
    expect(hasText(page.root, 'نشط')).toBe(true);
    expect(hasText(page.root, 'غير مفعّل')).toBe(true);
  });

  it('keeps the English badge label and isolates the phone in English too', async () => {
    const page = await renderPage(<PhysioPatientsPage />, {
      path: URL,
      routes: { [LIST]: list([row('p1', 'Ali Haddad', { portal_label: 'Not activated', portal_variant: 'disabled' })]) },
    });
    await waitFor(() => hasText(page.root, 'Ali Haddad'));

    expect(hasText(page.root, 'Not activated')).toBe(true);
    expect([...page.root.querySelectorAll('bdi[dir="ltr"]')].map((node) => node.textContent)).toContain('+961 70 111 222');
  });
});
