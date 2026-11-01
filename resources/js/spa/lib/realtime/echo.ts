/**
 * Laravel Echo → Reverb, same channels and events as resources/js/filament/filament-realtime.js.
 * See _shared/scripts.md §3.
 *
 * Config comes from the server (window.__theralinkSpa.echo = config('filament.broadcasting.echo')),
 * so the SPA talks to the same Reverb host as the panels. Private/presence channels authorise through
 * the web route /broadcasting/auth with the session cookie + csrf meta of spa.blade.php.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { spaConfig } from '../spaConfig';

/** App\Domains\Notifications\Events\NotificationInboxUpdated (broadcastAs). */
export const INBOX_EVENT = '.notification.inbox.updated';
/** Presence channel joined by every panel user (routes/channels.php). */
export const ONLINE_CHANNEL = 'online';

export type InboxUpdatedPayload = {
  unread_count?: number;
  notification?: { title?: string; body?: string; [key: string]: unknown } | null;
  [key: string]: unknown;
};

export type OnlineMember = { id: string; info: { role: string } };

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

/** Join the `online` presence channel (Admin dashboard "Live" card). Returns a leave function. */
export function joinOnline(handlers: {
  here?: (members: OnlineMember[]) => void;
  joining?: (member: OnlineMember) => void;
  leaving?: (member: OnlineMember) => void;
}): () => void {
  const client = getEcho();

  if (!client) {
    return () => {};
  }

  const channel = client.join(ONLINE_CHANNEL);
  if (handlers.here) channel.here(handlers.here);
  if (handlers.joining) channel.joining(handlers.joining);
  if (handlers.leaving) channel.leaving(handlers.leaving);

  return () => client.leave(ONLINE_CHANNEL);
}
