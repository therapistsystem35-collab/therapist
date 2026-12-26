// @vitest-environment jsdom
import { act } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flush } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { queryKeys } from '../api/queryKeys';
import { fetchExportDownloadUrl } from '../api/shared/notifications';
import { clientToast } from '../toast/toast';
import { getEcho, listenInbox, type InboxUpdatedPayload } from './echo';
import { useShellRealtime } from './useRealtime';

vi.mock('./echo', () => ({ getEcho: vi.fn(() => null), listenInbox: vi.fn(() => () => undefined) }));
vi.mock('../api/shared/notifications', () => ({
  INBOX_UPDATED_WINDOW_EVENT: 'notification-inbox-updated',
  fetchExportDownloadUrl: vi.fn(async (_panel: string, id: number) => `/downloads/${id}.pdf`),
}));
vi.mock('../toast/toast', () => ({ clientToast: vi.fn(), toast: vi.fn() }));

let inbox: ((payload: InboxUpdatedPayload) => void) | undefined;

function Shell({ channel }: { channel?: string }) {
  useShellRealtime('physio', channel);
  return null;
}

async function receive(payload: unknown): Promise<void> {
  await act(async () => {
    inbox?.(payload as InboxUpdatedPayload);
  });
  await flush();
}

beforeEach(() => {
  vi.clearAllMocks();
  inbox = undefined;
  vi.mocked(listenInbox).mockImplementation((_channel, onUpdate) => {
    inbox = onUpdate;
    return () => {
      inbox = undefined;
    };
  });
});

describe('useShellRealtime inbox', () => {
  it('toasts the card, sets the unread badge and tells the Notifications page', async () => {
    const page = await renderPage(<Shell channel="App.Models.User.1" />);
    const updated = vi.fn();
    window.addEventListener('notification-inbox-updated', updated);

    const payload = { unread_count: 4, notification: { id: 9, title: 'New booking', body: 'Rana booked Monday 10:00' } };
    await receive(payload);

    expect(listenInbox).toHaveBeenCalledWith('App.Models.User.1', expect.any(Function));
    expect(clientToast).toHaveBeenCalledWith('New booking', 'Rana booked Monday 10:00');
    expect(page.client.getQueryData(queryKeys.unreadCount('physio'))).toBe(4);
    expect(updated.mock.calls[0][0].detail).toEqual(payload);
    window.removeEventListener('notification-inbox-updated', updated);
  });

  it('reads a JSON string payload with nested data, and stays quiet without a card', async () => {
    const page = await renderPage(<Shell channel="inbox" />);

    await receive(JSON.stringify({ data: JSON.stringify({ unreadCount: '2', notification: {} }) }));

    expect(page.client.getQueryData(queryKeys.unreadCount('physio'))).toBe(2);
    expect(clientToast).not.toHaveBeenCalled();
  });

  it('refetches the badge when the event carries no count', async () => {
    const page = await renderPage(<Shell channel="inbox" />);
    const invalidate = vi.spyOn(page.client, 'invalidateQueries');

    await receive({ notification: { id: 3, body: 'Exercise program updated' } });

    expect(clientToast).toHaveBeenCalledWith('New notification', 'Exercise program updated');
    expect(invalidate).toHaveBeenCalledWith({ queryKey: queryKeys.unreadCount('physio') });
  });

  it('downloads a ready export once, in a hidden frame', async () => {
    const page = await renderPage(<Shell channel="inbox" />);
    const ready = { unread_count: 1, notification: { id: 71, type: 'export_ready', title: 'Your export is ready' } };

    await receive(ready);
    await receive(ready);

    expect(fetchExportDownloadUrl).toHaveBeenCalledTimes(1);
    expect(fetchExportDownloadUrl).toHaveBeenCalledWith('physio', 71);
    const frame = page.root.querySelector('iframe[src="/downloads/71.pdf"]');
    expect(frame?.getAttribute('aria-hidden')).toBe('true');
  });

  it('downloads the export the Notifications page asks for', async () => {
    const page = await renderPage(<Shell channel="inbox" />);

    window.dispatchEvent(new CustomEvent('download-notification-export', { detail: { url: '/downloads/report.xlsx' } }));

    expect(page.root.querySelector('iframe[src="/downloads/report.xlsx"]')).not.toBeNull();
  });

  it('does not listen without an inbox channel, and stops listening on unmount', async () => {
    const none = await renderPage(<Shell />);
    expect(listenInbox).not.toHaveBeenCalled();
    none.unmount();

    const page = await renderPage(<Shell channel="inbox" />);
    expect(inbox).toBeTypeOf('function');
    page.unmount();
    expect(inbox).toBeUndefined();
  });
});

describe('useShellRealtime presence', () => {
  it('counts each signed-in user once by role, and leaves the channel on unmount', async () => {
    const handlers: Record<string, () => void> = {};
    const members = { '1': { role: 'therapist' }, '2': { role: 'admin' }, '3': { role: 'patient' }, '4': { role: 'therapist' }, '0': { role: 'admin' }, x: { role: 'admin' } };
    const channel = {
      subscription: { members: { members } },
      here: (callback: () => void) => ((handlers.here = callback), channel),
      joining: (callback: () => void) => ((handlers.joining = callback), channel),
      leaving: (callback: () => void) => ((handlers.leaving = callback), channel),
      error: (callback: () => void) => ((handlers.error = callback), channel),
    };
    const echo = { join: vi.fn(() => channel), leave: vi.fn() };
    vi.mocked(getEcho).mockReturnValue(echo as unknown as ReturnType<typeof getEcho>);
    const online = vi.fn();
    window.addEventListener('theralink:presence-online', online);

    const page = await renderPage(<Shell />);
    handlers.here();

    expect(echo.join).toHaveBeenCalledWith('online');
    expect(window.__theralinkPresenceOnline).toEqual({ total: 4, therapists: 2, patients: 1, admins: 1, therapistIds: [1, 4], adminIds: [2] });
    expect(online).toHaveBeenCalledTimes(1);

    handlers.error();
    expect(window.__theralinkPresenceOnline).toMatchObject({ total: 0, therapistIds: [] });

    page.unmount();
    expect(echo.leave).toHaveBeenCalledWith('online');
    window.removeEventListener('theralink:presence-online', online);
  });
});
