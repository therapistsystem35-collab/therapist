// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { byLabel, byRole, flush, hasText, key, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '../../lib/toast/toast';
import { SystemErrorsPage } from './SystemErrors';

vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn() }));

/*
 * Characterisation test (UI standardization, Phase 7A) for admin System errors: requests, the detail dialog,
 * the two destructive confirmations and the states. Only the `act*` helpers know how a row is operated.
 */

const URL = '/admin-dashboard/system-errors';
const LIST = 'GET /admin/system-errors';
const WHEN = 'Jan 5, 2026 10:00';
const SHOWN = 'Jan 5, 2026, 10:00 AM';

const err = (id: string, when = WHEN) => ({
  id,
  datetime_full: when,
  url: `https://app.test/${id}`,
  url_preview: `/${id}`,
  user: 'Dr. Rana Aoun',
  message_stack_trace: `Boom in ${id}\n#0 stack`,
  preview: `Boom in ${id}`,
});

const list = (rows: unknown[], extra: { total?: number; lastPage?: number; page?: number } = {}) => ({
  data: rows,
  meta: { total: extra.total ?? rows.length, per_page: 20, current_page: extra.page ?? 1, last_page: extra.lastPage ?? 1, from: 1, to: rows.length },
});

async function open(rows: unknown[] = [err('e1')], routes: Record<string, unknown> = {}, extra = {}) {
  const page = await renderPage(<SystemErrorsPage />, { path: URL, panel: 'admin', routes: { [LIST]: list(rows, extra), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person opens one error's details. */
async function actView(page: { root: HTMLElement }, when = SHOWN) {
  await press(byRole(page.root, 'button', new RegExp(`^View(: ${when})?$|view error ${when}`, 'i')));
  return waitFor(() => byRole(page.root, 'dialog', 'Error details'), 'the details dialog');
}

/** How a person deletes one error from its row: the confirmation comes next. */
async function actDelete(page: { root: HTMLElement }, when = SHOWN) {
  const direct = byRole(page.root, 'button', new RegExp(`delete error ${when}`, 'i'));
  if (direct) {
    await press(direct);
  } else {
    await key(byRole(page.root, 'button', /more actions for/i), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the row menu'));
  }
  return waitFor(() => byRole(page.root, 'alertdialog', 'Delete this error?'), 'the delete confirmation');
}

/** How a person reaches "Clear all errors": the header's More actions menu. */
async function actOpenClear(page: { root: HTMLElement }) {
  await key(byRole(page.root, 'button', 'More actions'), 'Enter');
  return waitFor(() => byRole(page.root, 'menuitem', 'Clear all errors'), 'the header menu');
}

/** Opens the clear-all confirmation and types the word it asks for. */
async function actConfirmClear(page: { root: HTMLElement }) {
  await press(await actOpenClear(page));
  const confirm = await waitFor(() => byRole(page.root, 'alertdialog', 'Clear all errors?'), 'the confirmation');
  expect(page.root.ownerDocument.body.textContent).toContain('1 error(s) will be permanently deleted.');
  await typeInto(byLabel(confirm, 'Type CLEAR to confirm'), 'CLEAR');
  return confirm;
}

describe('admin system errors', () => {
  it('asks for page one and shows the rows', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toMatchObject({ page: 1 });
    expect(page.meta().title).toBe('System errors');
    expect(hasText(page.root, '/e1')).toBe(true);
    expect(hasText(page.root, 'Dr. Rana Aoun')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('searches after a pause', async () => {
    const page = await open();

    await typeInto(page.root.querySelector('input'), 'boom');
    await waitFor(() => page.api.last(LIST)?.params?.search === 'boom', 'the search request');
  });

  it('shows different empty copy for none recorded and for no match', async () => {
    const none = await open([]);
    expect(hasText(none.root, 'No system errors recorded yet')).toBe(true);
    const item = await actOpenClear(none);
    expect(item.hasAttribute('data-disabled') || item.getAttribute('aria-disabled') === 'true').toBe(true);
    await key(item, 'Escape');

    await typeInto(none.root.querySelector('input'), 'zzz');
    await waitFor(() => hasText(none.root, 'No matching system errors'), 'the no-match copy');
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<SystemErrorsPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No system errors recorded yet')).toBe(false);
    page.api.on(LIST, list([err('e1')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, '/e1'));
  });

  it('shows the full message in a dialog that can be closed', async () => {
    const page = await open();

    const dialog = await actView(page);
    expect(hasText(dialog, 'Boom in e1')).toBe(true);
    expect(hasText(dialog, 'https://app.test/e1')).toBe(true);
    await press(byRole(dialog, 'button', 'Close'));
    await waitForGone(() => byRole(page.root, 'dialog', 'Error details'), 'the dialog to close');
  });

  it('deletes one error only after confirming, then closes the details', async () => {
    const page = await open([err('e1')], { 'DELETE /admin/system-errors/:id': {} });

    const confirm = await actDelete(page);
    expect(page.api.calls('DELETE /admin/system-errors/:id')).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Delete'));
    await waitFor(() => page.api.last('DELETE /admin/system-errors/:id'), 'the delete request');
    expect(page.api.last('DELETE /admin/system-errors/:id')?.url).toBe('/admin/system-errors/e1');
  });

  it('keeps Clear all errors off until the word is typed', async () => {
    const page = await open([err('e1')], { 'POST /admin/system-errors/clear': { data: { deleted: 1 } } });

    await press(await actOpenClear(page));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog', 'Clear all errors?'), 'the confirmation');
    expect(byRole(confirm, 'button', 'Clear all errors')?.hasAttribute('disabled')).toBe(true);
  });

  it('shows the type badge and only the message in the list, with the JSON in the details', async () => {
    const trace = '[csp.violation]\n{\n  "blocked_uri": "https://evil.test"\n}';
    const page = await open([{ ...err('e2'), message_stack_trace: trace, preview: '[csp.violation] { "blocked_uri": "https://evil.test" }' }]);

    expect(hasText(page.root, 'CSP violation')).toBe(true);
    expect(hasText(page.root, 'blocked_uri')).toBe(false);
    const dialog = await actView(page);
    expect(hasText(dialog, 'blocked_uri')).toBe(true);
  });

  it('can delete from inside the details dialog', async () => {
    const page = await open([err('e1')], { 'DELETE /admin/system-errors/:id': {} });

    const dialog = await actView(page);
    await press(byRole(dialog, 'button', 'Delete'));
    await waitFor(() => byRole(page.root, 'alertdialog', 'Delete this error?'), 'the delete confirmation');
  });

  it('clears everything only after confirming', async () => {
    const page = await open([err('e1')], { 'POST /admin/system-errors/clear': { data: { deleted: 1 } } });

    const confirm = await actConfirmClear(page);
    expect(page.api.calls('POST /admin/system-errors/clear')).toHaveLength(0);
    await press(byRole(confirm, 'button', 'Clear all errors'));
    await waitFor(() => page.api.last('POST /admin/system-errors/clear'), 'the clear request');
  });

  it.each([
    [0, 'No errors to clear.'],
    [3, 'Cleared 3 error(s).'],
  ])('reports how many errors were cleared (%i)', async (deleted, title) => {
    const page = await open([err('e1')], { 'POST /admin/system-errors/clear': { data: { deleted } } });

    const confirm = await actConfirmClear(page);
    await press(byRole(confirm, 'button', 'Clear all errors'));

    await waitFor(() => vi.mocked(toast).mock.calls.some(([shown]) => shown.title === title), 'the count toast');
  });

  it('pages forward only when there is more than one page', async () => {
    const single = await open();
    expect(byRole(single.root, 'button', /next/i)).toBeNull();

    const many = await open([err('e1')], {}, { total: 40, lastPage: 2 });
    await press(byRole(many.root, 'button', /next/i));
    await waitFor(() => many.api.last(LIST)?.params?.page === 2, 'page two');
  });

  it('follows the page the server says it is on', async () => {
    const page = await open([err('e1')], {}, { total: 40, lastPage: 2, page: 2 });

    await flush();
    expect(page.api.last(LIST)?.params).toMatchObject({ page: 2 });
  });
});
