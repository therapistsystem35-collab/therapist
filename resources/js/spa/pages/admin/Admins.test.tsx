// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, flush, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '../../lib/toast/toast';
import { AdminsPage } from './Admins';

vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn() }));

/*
 * Characterisation test (UI standardization, Phase 7A) for admin Admins: requests, paging through the address,
 * the create and edit payloads, the always-disabled delete and the states. Only the `act*` helpers know how a
 * row is operated.
 */

const URL = '/admin-dashboard/admins';
const LIST = 'GET /admin/admins';

const admin = (id: string, first: string, last: string) => ({
  id,
  first_name: first,
  middle_name: '',
  last_name: last,
  name: `${first} ${last}`,
  initials: `${first[0]}${last[0]}`,
  email: `${id}@example.test`,
  phone: '+96170123456',
  phone_display: '+961 70 123 456',
  created_at: 'Jan 1, 2026',
});

function list(rows: unknown[], extra: { total?: number; lastPage?: number; page?: number } = {}) {
  return {
    data: rows,
    meta: { total: extra.total ?? rows.length, per_page: 20, current_page: extra.page ?? 1, last_page: extra.lastPage ?? 1 },
    phone_countries: [{ iso: 'LB', name: 'Lebanon', dial: '961', flag: '', example: '70 123 456', pinned: true }],
  };
}

async function open(rows: unknown[] = [admin('a1', 'Rana', 'Aoun')], routes: Record<string, unknown> = {}, extra = {}, path = URL) {
  const page = await renderPage(<AdminsPage />, { path, panel: 'admin', routes: { [LIST]: list(rows, extra), ...routes } as never });
  await waitFor(() => page.api.calls(LIST).length > 0);
  await flush();
  return page;
}

/** How a person edits a row. */
async function actEdit(page: { root: HTMLElement }, name: string) {
  await press(byRole(page.root, 'button', `Edit ${name}`) ?? byRole(page.root, 'button', `Edit: ${name}`));
  return waitFor(() => byRole(page.root, 'dialog', 'Edit admin'), 'the edit dialog');
}

/** The row's delete control, wherever the page keeps it. It never works: deleting is not available yet. */
async function actDeleteControl(page: { root: HTMLElement }, name: string) {
  const direct = byRole(page.root, 'button', new RegExp(`^Delete ${name}`));
  if (direct) return direct;
  await key(byRole(page.root, 'button', `More actions for ${name}`), 'Enter');
  return waitFor(() => byRole(page.root, 'menuitem', /^Delete/), 'the row menu');
}

describe('admin admins: list', () => {
  it('asks for page one and shows the row', async () => {
    const page = await open();

    expect(page.api.last(LIST)?.params).toEqual({ page: 1 });
    expect(page.meta().title).toBe('Admins');
    expect(hasText(page.root, 'Rana Aoun')).toBe(true);
    expect(hasText(page.root, '+961 70 123 456')).toBe(true);
    expect(page.api.unmatched).toEqual([]);
  });

  it('takes the page from the address and pages through it', async () => {
    const page = await open([admin('a1', 'Rana', 'Aoun')], {}, { total: 60, lastPage: 3, page: 2 }, `${URL}?page=2`);

    expect(page.api.last(LIST)?.params).toEqual({ page: 2 });
    await press(byRole(page.root, 'button', /next/i));
    await waitFor(() => page.api.last(LIST)?.params?.page === 3, 'page three');
  });

  it('never lets the delete control do anything', async () => {
    const page = await open();

    const control = await actDeleteControl(page, 'Rana Aoun');
    expect(control.hasAttribute('disabled') || control.getAttribute('aria-disabled') === 'true' || control.hasAttribute('data-disabled')).toBe(true);
  });

  it('shows the empty copy', async () => {
    const page = await open([]);

    expect(hasText(page.root, 'No admin accounts yet')).toBe(true);
  });

  it('shows a retryable error, not the empty state, when the list fails', async () => {
    const page = await renderPage(<AdminsPage />, { path: URL, panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No admin accounts yet')).toBe(false);
    page.api.on(LIST, list([admin('a1', 'Rana', 'Aoun')]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Rana Aoun'));
  });
});

describe('admin admins: create and edit', () => {
  it('creates an admin with the phone in international form, then shows the first page', async () => {
    const page = await open([], { 'POST /admin/admins': { data: { id: 'new' } } });

    await press(byRole(page.root, 'button', 'Create admin'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Create admin'), 'the create dialog');
    await typeInto(byLabel(dialog, /^First name/), 'jane');
    await typeInto(byLabel(dialog, /^Last name/), 'doe');
    await typeInto(byLabel(dialog, /^Email/), 'jane@example.test');
    const phone = dialog.querySelector('input[type="tel"]') as HTMLInputElement;
    await typeInto(phone, '70999888');
    await act(async () => {
      phone.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    });
    await typeInto(byLabel(dialog, /^Password/), 'secret-pass');
    await typeInto(byLabel(dialog, /^Confirm password/), 'secret-pass');
    await press(byRole(dialog, 'button', 'Create admin'));

    await waitFor(() => page.api.last('POST /admin/admins'), 'the create request');
    expect(page.api.last('POST /admin/admins')?.data).toEqual({
      first_name: 'jane',
      middle_name: '',
      last_name: 'doe',
      email: 'jane@example.test',
      phone: '+96170999888',
      password: 'secret-pass',
      password_confirmation: 'secret-pass',
    });
    await waitFor(() => byRole(page.root, 'dialog', 'Create admin') === null, 'the dialog to close');
  });

  it('capitalises a name when its field loses focus', async () => {
    const page = await open([]);

    await press(byRole(page.root, 'button', 'Create admin'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Create admin'), 'the create dialog');
    const first = byLabel(dialog, /^First name/) as HTMLInputElement;
    await typeInto(first, 'mary-jane');
    await act(async () => {
      first.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
    });
    await waitFor(() => (byLabel(dialog, /^First name/) as HTMLInputElement).value === 'Mary-Jane', 'the capitalised name');
  });

  it('keeps the dialog open with the server message when the create is refused', async () => {
    const page = await open([], { 'POST /admin/admins': invalid({ email: ['That email is taken.'] }) });

    await press(byRole(page.root, 'button', 'Create admin'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Create admin'), 'the create dialog');
    await press(byRole(dialog, 'button', 'Create admin'));
    await waitFor(() => hasText(dialog, 'That email is taken.'), 'the field error');
    expect(allByRole(page.root, 'dialog', 'Create admin')).toHaveLength(1);
  });

  it('edits an admin, sending an empty password to keep the current one', async () => {
    const page = await open([admin('a1', 'Rana', 'Aoun')], { 'PUT /admin/admins/:id': { data: { id: 'a1' } } });

    const dialog = await actEdit(page, 'Rana Aoun');
    expect((byLabel(dialog, /^First name/) as HTMLInputElement).value).toBe('Rana');
    await typeInto(byLabel(dialog, /^Last name/), 'Haddad');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.last('PUT /admin/admins/:id'), 'the update request');
    expect(page.api.last('PUT /admin/admins/:id')?.url).toBe('/admin/admins/a1');
    expect(page.api.last('PUT /admin/admins/:id')?.data).toMatchObject({ first_name: 'Rana', last_name: 'Haddad', email: 'a1@example.test', phone: '+96170123456', password: '', password_confirmation: '' });
  });

  it('says the admin is gone, as a toast, when the account was removed meanwhile (404)', async () => {
    const page = await open([admin('a1', 'Rana', 'Aoun')], { 'PUT /admin/admins/:id': reply(404, { message: 'Not found.' }) });

    const dialog = await actEdit(page, 'Rana Aoun');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => vi.mocked(toast).mock.calls.some(([args]) => (args as { title?: string }).title === 'Admin not found'), 'the not found toast');
    expect(vi.mocked(toast).mock.calls.at(-1)?.[0]).toMatchObject({ body: 'That admin account is no longer available.', status: 'danger' });
  });

  it('marks the password fields required only when a new password is being set on edit', async () => {
    const page = await open([admin('a1', 'Rana', 'Aoun')]);

    const dialog = await actEdit(page, 'Rana Aoun');
    const password = byLabel(dialog, /^New password/) as HTMLInputElement;
    const confirm = byLabel(dialog, /^Confirm new password/) as HTMLInputElement;
    expect(confirm.required).toBe(false);
    await typeInto(password, 'abcdefgh');
    await waitFor(() => (byLabel(dialog, /^Confirm new password/) as HTMLInputElement).required, 'the confirmation to become required');
  });
});
