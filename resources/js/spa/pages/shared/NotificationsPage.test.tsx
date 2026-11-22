// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler, type RecordedRequest } from '@/test/api';
import { allByRole, byRole, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { queryKeys } from '@/lib/api/queryKeys';
import { renderPage } from '@/test/renderPage';
import type { NotificationRow } from '../../lib/api/shared/notifications';
import type { Panel } from '../../lib/spaConfig';
import { NotificationsPage } from './NotificationsPage';

const INBOX = '/me/notifications';

const row = (id: string, title: string, extra: Partial<NotificationRow> = {}): NotificationRow => ({
  id,
  title,
  preview: `${title} preview`,
  from: 'TheraLink',
  type: 'activity',
  unread: false,
  createdAt: '2026-11-07T09:00:00Z',
  dateLabel: '9:00 AM',
  fullDate: 'Nov 7, 2026 9:00 AM',
  group: 'TODAY',
  exportReady: false,
  exportFailed: false,
  ...extra,
});

const rows = [
  row('n1', 'Session booked', { unread: true }),
  row('n2', 'Export ready', { type: 'export_ready', exportReady: true, group: 'EARLIER' }),
  row('sec1', 'New sign-in from Chrome', { type: 'security', unread: true }),
];

function inbox(list: NotificationRow[] = rows, meta = { current_page: 1, last_page: 1, per_page: 20, total: list.length }, globalUnread = 2) {
  return { data: { rows: list, counts: { total: list.length, unread: 2, system: 1, activity: 2 }, globalUnread }, meta };
}

const open = (routes: Record<string, Handler> = {}, panel: Panel = 'physio') =>
  renderPage(<NotificationsPage />, { path: '/physio-dashboard/notifications', panel, routes: { [`GET ${INBOX}`]: inbox(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}, panel?: Panel) {
  const page = await open(routes, panel);
  await waitFor(() => hasText(page.root, 'Session booked'), 'the inbox');
  return page;
}

const rowButton = (root: HTMLElement, title: string) => byRole(root, 'button', new RegExp(`notification: ${title}`, 'i'));
const pick = (root: HTMLElement, index: number) => press(allByRole(root, 'checkbox', 'Select notification')[index]);

describe('NotificationsPage', () => {
  it('pins unread security alerts above the inbox, grouped by day', async () => {
    const page = await loaded();

    expect(page.api.last(`GET ${INBOX}`)?.params).toEqual({ tab: 'all', range: 'all_time', from: undefined, to: undefined, search: undefined, page: 1 });
    expect(page.meta().title).toBe('Notifications');
    const headings = allByRole(page.root, 'heading').map((heading) => heading.textContent);
    expect(headings).toEqual(expect.arrayContaining(['Security alerts', 'TODAY', 'EARLIER']));
    expect(headings.indexOf('Security alerts')).toBeLessThan(headings.indexOf('TODAY'));
  });

  it('opens a notification in the detail sheet', async () => {
    const page = await loaded({
      [`GET ${INBOX}/n1`]: { data: { notification: { id: 'n1', title: 'Session booked', body: 'Rana booked Monday at 10:00.', subtitle: 'Nov 7', type: 'activity' }, downloadUrl: null, actionUrl: null, actionExpired: false } },
    });

    await press(rowButton(page.root, 'Session booked'));

    const sheet = await waitFor(() => byRole(page.root, 'dialog', /Session booked/), 'the detail');
    expect(hasText(sheet, 'Rana booked Monday at 10:00.')).toBe(true);
  });

  it('keeps every row checked after select-all when opening a row refetches with new encrypted ids', async () => {
    let inboxHits = 0;
    const page = await loaded({
      [`GET ${INBOX}`]: () => {
        inboxHits += 1;
        const suffix = inboxHits === 1 ? '' : `-r${inboxHits}`;
        return inbox([
          row(`n1${suffix}`, 'Session booked', { unread: inboxHits === 1 }),
          row(`n2${suffix}`, 'Export ready', { type: 'export_ready', exportReady: true, group: 'EARLIER' }),
          row(`sec1${suffix}`, 'New sign-in from Chrome', { type: 'security', unread: true }),
        ]);
      },
      [`GET ${INBOX}/n1`]: { data: { notification: { id: 'n1', title: 'Session booked', body: 'Opened.', subtitle: 'Nov 7', type: 'activity' }, downloadUrl: null, actionUrl: null, actionExpired: false } },
    });

    await press(byRole(page.root, 'checkbox', 'Select all notifications'));
    expect(allByRole(page.root, 'checkbox', 'Select notification').every((box) => box.getAttribute('aria-checked') === 'true')).toBe(true);

    await press(rowButton(page.root, 'Session booked'));
    const sheet = await waitFor(() => byRole(page.root, 'dialog', /Session booked/), 'the detail');
    await waitFor(() => inboxHits >= 2, 'the inbox refetch after open');
    await press(byRole(sheet, 'button', 'Close'));
    await waitFor(() => byRole(page.root, 'dialog', /Session booked/) === null, 'the detail to close');

    expect(byRole(page.root, 'checkbox', 'Select all notifications')?.getAttribute('aria-checked')).toBe('true');
    expect(allByRole(page.root, 'checkbox', 'Select notification').every((box) => box.getAttribute('aria-checked') === 'true')).toBe(true);
    expect(hasText(page.root, 'All 3 selected')).toBe(true);
  });

  it('downloads a ready export straight from its row', async () => {
    const page = await loaded({
      [`GET ${INBOX}/n2`]: { data: { notification: { id: 'n2', title: 'Export ready', body: '', subtitle: '', type: 'export_ready' }, downloadUrl: '/downloads/patients.xlsx', actionUrl: null, actionExpired: false } },
    });

    await press(rowButton(page.root, 'Export ready'));

    await waitFor(() => page.root.querySelector('iframe[src="/downloads/patients.xlsx"]'), 'the download frame');
    expect(byRole(page.root, 'dialog')).toBeNull();
  });

  it('marks the picked rows read, or every matching row when all are picked', async () => {
    const page = await loaded({ [`POST ${INBOX}/read`]: { data: { updated: true } } });
    expect(byRole(page.root, 'button', 'Mark read')?.hasAttribute('disabled')).toBe(true);

    await pick(page.root, 1);
    expect(hasText(page.root, '1 selected')).toBe(true);
    await press(byRole(page.root, 'button', 'Mark read'));
    await waitFor(() => page.api.calls(`POST ${INBOX}/read`).length === 1);
    expect(bodyOf(page.api.last(`POST ${INBOX}/read`))).toEqual({ ids: ['n1'] });

    await press(byRole(page.root, 'checkbox', 'Select all notifications'));
    expect(hasText(page.root, 'All 3 selected')).toBe(true);
    await press(byRole(page.root, 'button', 'Mark read'));
    await waitFor(() => page.api.calls(`POST ${INBOX}/read`).length === 2);
    expect(bodyOf(page.api.last(`POST ${INBOX}/read`))).toEqual({ allFiltered: { tab: 'all', range: 'all_time', from: null, to: null, search: '' } });
  });

  it('deletes the picked rows after confirming', async () => {
    const page = await loaded({ [`DELETE ${INBOX}`]: { data: { deleted: true } } });

    await pick(page.root, 0);
    await press(byRole(page.root, 'button', 'Delete'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'permanently delete 1 notification(s)?')).toBe(true);
    await press(byRole(dialog, 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${INBOX}`).length === 1);
    expect(bodyOf(page.api.last(`DELETE ${INBOX}`))).toEqual({ ids: ['sec1'] });
  });

  it('marks everything read after confirming', async () => {
    const page = await loaded({ [`POST ${INBOX}/read-all`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Mark all as read'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'All 2 unread notifications will be marked as read.')).toBe(true);
    await press(byRole(dialog, 'button', 'Mark all as read'));

    await waitFor(() => page.api.calls(`POST ${INBOX}/read-all`).length === 1);
  });

  it('invalidates the sidebar unread count after mark read and mark all read', async () => {
    const page = await loaded({ [`POST ${INBOX}/read`]: { data: { updated: true } }, [`POST ${INBOX}/read-all`]: { data: { updated: true } } });
    const badge = queryKeys.unreadCount('physio');
    const stale = () => page.client.getQueryState(badge)?.isInvalidated === true;

    page.client.setQueryData(badge, 2);
    expect(stale()).toBe(false);
    await pick(page.root, 1);
    await press(byRole(page.root, 'button', 'Mark read'));
    await waitFor(stale, 'the badge to be invalidated by mark read');

    page.client.setQueryData(badge, 2);
    expect(stale()).toBe(false);
    await press(byRole(page.root, 'button', 'Mark all as read'));
    await press(await waitFor(() => byRole(byRole(page.root, 'alertdialog') ?? page.root, 'button', 'Mark all as read'), 'the confirm'));
    await waitFor(stale, 'the badge to be invalidated by mark all');
  });

  it('draws physio rows as on production: unread hook, chevron, from and preview', async () => {
    const page = await loaded();

    const unread = byRole(page.root, 'button', /Unread notification: Session booked/);
    expect(unread?.getAttribute('data-unread')).toBe('true');
    expect(unread?.querySelector('svg')).not.toBeNull();
    expect(unread?.querySelector('.rounded-full.bg-primary')).toBeNull();
    expect(hasText(unread as HTMLElement, 'TheraLink')).toBe(true);
    expect(hasText(unread as HTMLElement, 'Session booked preview')).toBe(true);
    const read = byRole(page.root, 'button', /^Notification: Export ready/);
    expect(read?.getAttribute('data-unread')).toBeNull();
    expect(read?.getAttribute('data-tone')).toBe('export-ready');
    expect(unread?.querySelector('time')?.getAttribute('title')).toBe('Nov 7, 2026 9:00 AM');
  });

  it('opens a row with Enter, and a checkbox click does not open it', async () => {
    const page = await loaded({
      [`GET ${INBOX}/n1`]: { data: { notification: { id: 'n1', title: 'Session booked', body: 'Opened.', subtitle: 'Nov 7', type: 'activity' }, downloadUrl: null, actionUrl: null, actionExpired: false } },
    });

    await pick(page.root, 1);
    expect(page.api.calls(`GET ${INBOX}/n1`)).toHaveLength(0);
    await key(rowButton(page.root, 'Session booked'), 'Enter');
    await waitFor(() => byRole(page.root, 'dialog', /Session booked/), 'the detail');
  });

  it('keeps a screen-reader-only title and no subtitle for physio, a visible header for admin and patient', async () => {
    const physio = await loaded();
    const h1 = byRole(physio.root, 'heading', 'Notifications');
    expect(h1?.tagName).toBe('H1');
    expect(h1?.className).toContain('sr-only');
    expect(hasText(physio.root, 'Alerts, updates')).toBe(false);
    physio.unmount();

    const admin = await loaded({}, 'admin');
    expect(byRole(admin.root, 'heading', 'Notifications')?.className).not.toContain('sr-only');
    expect(hasText(admin.root, 'Platform alerts and system activity across TheraLink.')).toBe(true);
    admin.unmount();

    const patient = await loaded({}, 'patient');
    // Production's patient page draws no visible title or subtitle.
    expect(byRole(patient.root, 'heading', 'Notifications')?.className).toContain('sr-only');
    expect(hasText(patient.root, 'Your notifications and activity updates.')).toBe(false);
  });

  it('searches after the typing settles, and asks for two characters first', async () => {
    const page = await loaded();
    const search = byRole(page.root, 'textbox', 'Search notifications…');

    await typeInto(search, 'b');
    expect(hasText(page.root, 'Type at least 2 characters to search')).toBe(true);
    await typeInto(search, 'booked');
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 350));
    });

    await waitFor(() => page.api.last(`GET ${INBOX}`)?.params?.search === 'booked', 'the search request');
  });

  it('filters by type from the filter panel, which Escape closes', async () => {
    const page = await loaded();

    const opener = () => byRole(page.root, 'button', /^More filters/);
    await press(opener());
    await press(await waitFor(() => byRole(page.root, 'radio', /^Unread/), 'the type chips'));
    await waitFor(() => page.api.last(`GET ${INBOX}`)?.params?.tab === 'unread', 'the unread request');

    await key(opener(), 'Escape');
    await waitFor(() => byRole(page.root, 'radio', /^Unread/) === null, 'the panel to close');
  });

  it('pages through the inbox', async () => {
    const page = await loaded({ [`GET ${INBOX}`]: (request: RecordedRequest) => inbox(request.params?.page === 2 ? [row('n9', 'Older one', { group: 'EARLIER' })] : rows, { current_page: Number(request.params?.page), last_page: 2, per_page: 3, total: 4 }) });

    await press(byRole(page.root, 'button', 'Go to next page'));

    await waitFor(() => hasText(page.root, 'Older one'));
    expect(page.api.last(`GET ${INBOX}`)?.params?.page).toBe(2);
  });

  it('shows the empty state, a retry on failure, and Broadcast only to admins', async () => {
    const empty = await open({ [`GET ${INBOX}`]: inbox([], undefined, 0) });
    await waitFor(() => hasText(empty.root, 'No notifications yet'));
    expect(byRole(empty.root, 'button', 'Broadcast')).toBeNull();
    expect(byRole(empty.root, 'button', 'Mark all as read')).toBeNull();
    empty.unmount();

    const failed = await open({ [`GET ${INBOX}`]: reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
    expect(hasText(failed.root, 'No notifications yet')).toBe(false);
    failed.unmount();

    const admin = await loaded({}, 'admin');
    expect(byRole(admin.root, 'button', 'Broadcast')).not.toBeNull();
  });

  it('draws admin rows with the checkbox beside the open button, never inside it', async () => {
    const admin = await loaded({}, 'admin');

    const open = rowButton(admin.root, 'Session booked') as HTMLElement;
    expect(open.querySelector('button, [role="checkbox"], a')).toBeNull();
    expect(open.closest('[role="button"]')).toBeNull();
    expect(byRole(admin.root, 'button', 'Filters (0)') ?? byRole(admin.root, 'button', 'Filters')).not.toBeNull();
  });
});
