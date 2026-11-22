// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { byLabel, byRole, choose, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { CaseBriefLimitsPage } from './CaseBriefLimits';

/*
 * Characterisation test (UI standardization, Phase 7A) for admin AI brief limits: requests, payloads, the
 * toggle confirmation and the states. Only the `act*` helpers know how filters are applied and rows operated.
 */

const URL = '/admin-dashboard/ai-brief-limits';
const LIST = 'GET /admin/ai-brief-limits';

const limit = (id: string, name: string, extra: Record<string, unknown> = {}) => ({
  id,
  therapist_name: name,
  therapist_email: `${id}@example.test`,
  used: 3,
  request_limit: 40,
  status: 'active',
  status_label: 'Active',
  min_limit: 3,
  ...extra,
});

function list(rows: unknown[], extra: { filtered?: boolean; total?: number; lastPage?: number } = {}) {
  return {
    data: {
      rows,
      eligible_therapists: [{ id: 'th1', label: 'Dr. Lina Haddad · lina@example.test' }],
      default_limit: 40,
      max_limit: 500,
      filters: { search: '', status: 'all', has_active_filters: extra.filtered ?? false },
    },
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: 1, last_page: extra.lastPage ?? 1 },
  };
}

async function open(rows: unknown[] = [limit('b1', 'Dr. Rana Aoun')], routes: Record<string, unknown> = {}, extra = {}) {
  const page = await renderPage(<CaseBriefLimitsPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person narrows the list: Apply is pressed when the page has one, otherwise it applies by itself. */
async function actFilter(page: { root: HTMLElement; api: { last: (key: string) => { params?: Record<string, unknown> } | undefined } }, change: { search?: string; status?: string }, expected: Record<string, unknown>) {
  if (change.search !== undefined) {
    await typeInto(page.root.querySelector('input'), change.search);
  }
  if (change.status !== undefined) {
    await choose(byLabel(page.root, 'Status'), change.status);
  }
  const apply = byRole(page.root, 'button', 'Apply');
  if (apply) await press(apply);
  await waitFor(() => Object.entries(expected).every(([name, value]) => page.api.last(LIST)?.params?.[name] === value), 'the filtered request');
}

/** How a person edits a row's limit. */
async function actEdit(page: { root: HTMLElement }, name: string) {
  await press(byRole(page.root, 'button', new RegExp(`^Edit(: ${name})?$`)));
  return waitFor(() => byRole(page.root, 'dialog', 'Update request limit'), 'the edit dialog');
}

/** How a person starts switching a row on or off: the confirmation comes next. */
async function actToggle(page: { root: HTMLElement }, name: string, label: 'Activate' | 'Deactivate') {
  const direct = byRole(page.root, 'button', label);
  if (direct) {
    await press(direct);
  } else {
    await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', label), 'the row menu'));
  }
  return waitFor(() => byRole(page.root, 'alertdialog', 'Change access'), 'the confirmation');
}

describe('admin AI brief limits', () => {
  it('asks for page one with no filters, and shows the row', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual({ search: '', status: 'all', page: 1 });
    expect(page.meta().title).toBe('AI Brief Limits');
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);
    expect(hasText(page.root, '3 / 40')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('filters by search and status, starting at page one', async () => {
    const page = await open([limit('b1', 'Dr. Rana Aoun')], {}, { total: 40, lastPage: 2 });

    await actFilter(page, { search: 'rana', status: 'inactive' }, { search: 'rana', status: 'inactive', page: 1 });
  });

  it('shows different empty copy for none yet and for no match, with an add button only for none', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'No case brief access yet')).toBe(true);
    expect(byRole(none.root, 'button', 'Add access')).not.toBeNull();
    none.unmount();

    const filtered = await open([], {}, { filtered: true });
    expect(hasText(filtered.root, 'No therapists match your filters')).toBe(true);
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<CaseBriefLimitsPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No case brief access yet')).toBe(false);
    page.api.on(LIST, list([limit('b1', 'Dr. Rana Aoun')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Dr. Rana Aoun'));
  });

  it('adds access with the default limit prefilled, sending the limit as a number', async () => {
    const page = await open([limit('b1', 'Dr. Rana Aoun')], { 'POST /admin/ai-brief-limits': {} });

    await press(byRole(page.root, 'button', 'Add access'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add case brief access'), 'the add dialog');
    expect((byLabel(dialog, /^Request limit/) as HTMLInputElement).value).toBe('40');
    await choose(byLabel(dialog, /^Therapist/), 'th1');
    await press(byRole(dialog, 'button', 'Add access'));
    await waitFor(() => page.api.last('POST /admin/ai-brief-limits'), 'the create request');
    expect(bodyOf(page.api.last('POST /admin/ai-brief-limits'))).toEqual({ therapist_id: 'th1', request_limit: 40 });
  });

  it('edits the limit, with the used count as the lowest allowed', async () => {
    const page = await open([limit('b1', 'Dr. Rana Aoun')], { 'PUT /admin/ai-brief-limits/:id': {} });

    const dialog = await actEdit(page, 'Dr. Rana Aoun');
    const input = byLabel(dialog, /^Request limit/) as HTMLInputElement;
    expect(input.getAttribute('min')).toBe('3');
    expect(input.value).toBe('40');
    await typeInto(input, '60');
    await press(byRole(dialog, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /admin/ai-brief-limits/:id'), 'the update request');
    expect(page.api.last('PUT /admin/ai-brief-limits/:id')?.url).toBe('/admin/ai-brief-limits/b1');
    expect(bodyOf(page.api.last('PUT /admin/ai-brief-limits/:id'))).toEqual({ request_limit: 60 });
  });

  it('shows the server\'s message on the limit field when the edit is rejected', async () => {
    const page = await open([limit('b1', 'Dr. Rana Aoun')], { 'PUT /admin/ai-brief-limits/:id': { status: 422, data: { message: 'x', errors: { request_limit: ['Too low.'] } } } });

    const dialog = await actEdit(page, 'Dr. Rana Aoun');
    await press(byRole(dialog, 'button', 'Save changes'));
    await waitFor(() => hasText(dialog, 'Too low.'), 'the field error');
  });

  it('switches access only after confirming', async () => {
    const page = await open([limit('b1', 'Dr. Rana Aoun')], { 'POST /admin/ai-brief-limits/:id/toggle': { data: { id: 'b1', status: 'inactive' } } });

    const confirm = await actToggle(page, 'Dr. Rana Aoun', 'Deactivate');
    expect(hasText(confirm, 'Dr. Rana Aoun')).toBe(true);
    expect(page.api.calls('POST /admin/ai-brief-limits/:id/toggle')).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Deactivate'));
    await waitFor(() => page.api.last('POST /admin/ai-brief-limits/:id/toggle'), 'the toggle request');
    expect(page.api.last('POST /admin/ai-brief-limits/:id/toggle')?.url).toBe('/admin/ai-brief-limits/b1/toggle');
  });

  it('offers Activate for an inactive row', async () => {
    const page = await open([limit('b2', 'Dr. Sami Khoury', { status: 'inactive', status_label: 'Inactive' })]);

    await actToggle(page, 'Dr. Sami Khoury', 'Activate');
    expect(hasText(page.root, 'Activate case brief access for Dr. Sami Khoury')).toBe(true);
  });
});
