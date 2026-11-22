/**
 * Laravel Echo → Reverb.
 *
 * Config comes from the server (window.__theralinkSpa.echo = config('broadcasting.echo')).
 * Private/presence channels authorise through
 * the web route /broadcasting/auth with the session cookie + csrf meta of the host document.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { spaConfig } from '../spaConfig';

/** App\Domains\Notifications\Events\NotificationInboxUpdated (broadcastAs). */
export const INBOX_EVENT = '.notification.inbox.updated';

/** App\Domains\Appointments\Events\TherapistCalendarUpdated (broadcastAs). */
export const CALENDAR_EVENT = '.calendar.updated';

export type InboxUpdatedPayload = {
  unread_count?: number;
  notification?: { title?: string; body?: string; [key: string]: unknown } | null;
  [key: string]: unknown;
};

let echo: Echo<'reverb'> | null = null;

/** The shared Echo client, or null when Reverb is not configured. */
export function getEcho(): Echo<'reverb'> | null {
  if (echo) {
    return echo;
  }

  const config = spaConfig().echo;

  if (!config) {
    return null;
  }

  (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

  echo = new Echo({
    ...config,
    broadcaster: 'reverb',
    wsPort: Number(config.wsPort),
    wssPort: Number(config.wssPort),
  });

  return echo;
}

/** Listen to the user's private inbox channel (MeResource.inbox_channel). Returns an unsubscribe function. */
export function listenInbox(channel: string, onUpdate: (payload: InboxUpdatedPayload) => void): () => void {
  const client = getEcho();

  if (!client) {
    return () => {};
  }

  client.private(channel).listen(INBOX_EVENT, onUpdate);

  return () => client.private(channel).stopListening(INBOX_EVENT, onUpdate);
}

/** Listen for calendar feed bumps on the same private user channel. Returns an unsubscribe function. */
export function listenCalendar(channel: string, onUpdate: () => void): () => void {
  const client = getEcho();

  if (!client) {
    return () => {};
  }

  client.private(channel).listen(CALENDAR_EVENT, onUpdate);

  return () => client.private(channel).stopListening(CALENDAR_EVENT, onUpdate);
}
