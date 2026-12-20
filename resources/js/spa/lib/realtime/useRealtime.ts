import { t } from '@/lib/i18n/t';
import { useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { queryKeys } from '../api/queryKeys';
import { fetchExportDownloadUrl, INBOX_UPDATED_WINDOW_EVENT } from '../api/shared/notifications';
import { clientToast } from '../toast/toast';
import type { Panel } from '../spaConfig';
import type { getEcho, InboxUpdatedPayload } from './echo';

/** Echo and pusher-js (~26 KB gzipped) load after the shell renders, not with it: nothing here is needed for first paint. */
const loadEcho = () => import('./echo');

/**
 * Shell-level realtime, on every panel page:
 *  - inbox event → toast (title fallback "New notification"), unread badge count, `notification-inbox-updated`
 *    window event for the Notifications page;
 *  - `export_ready` cards → fetch the download URL once and download it in a hidden iframe;
 *  - join the `online` presence channel (members feed the Admin dashboard "Live" card via
 *    window.__theralinkPresenceOnline + `theralink:presence-online`).
 */
export { INBOX_UPDATED_WINDOW_EVENT };

type Card = { id?: number | string; type?: string; title?: string; body?: string } | null;

function normalize(raw: unknown): { unread: number | null; card: Card } {
  let payload = raw as Record<string, unknown> | string | null;
  if (typeof payload === 'string') {
    try {
      payload = JSON.parse(payload) as Record<string, unknown>;
    } catch {
      return { unread: null, card: null };
    }
  }
  if (!payload || typeof payload !== 'object') {
    return { unread: null, card: null };
  }
  if (typeof payload.data === 'string') {
    try {
      const nested = JSON.parse(payload.data) as unknown;
      if (nested && typeof nested === 'object') {
        payload = nested as Record<string, unknown>;
      }
    } catch {
      // keep outer payload
    }
  }
  let card = payload.notification as Card;
  if (card && typeof card === 'object' && !Array.isArray(card) && Object.keys(card).length === 0) {
    card = null;
  }
  const rawUnread = payload.unread_count ?? payload.unreadCount;
  const unread = rawUnread === undefined || rawUnread === null ? null : Number(rawUnread);
  return {
    unread: unread !== null && !Number.isNaN(unread) ? unread : null,
    card: card && typeof card === 'object' && !Array.isArray(card) ? card : null,
  };
}

const downloadedExportIds = new Set<number>();
let lastDownloadUrl = '';
let lastDownloadAt = 0;

/** Same hidden-iframe download as openExportDownloadUrl() (no blank tab over the panel). */
export function openExportDownloadUrl(url: string | null | undefined): void {
  const trimmed = (url ?? '').trim();
  const now = Date.now();
  if (!trimmed || (trimmed === lastDownloadUrl && now - lastDownloadAt < 1500)) {
    return;
  }
  lastDownloadUrl = trimmed;
  lastDownloadAt = now;

  const frame = document.createElement('iframe');
  frame.setAttribute('aria-hidden', 'true');
  frame.tabIndex = -1;
  frame.src = trimmed;
  frame.style.cssText = 'position:fixed;width:0;height:0;border:0;visibility:hidden;pointer-events:none;';
  document.body.appendChild(frame);
  window.setTimeout(() => frame.remove(), 60_000);
}

type PresenceDetail = { total: number; therapists: number; patients: number; admins: number; therapistIds: number[]; adminIds: number[] };

declare global {
  interface Window {
    __theralinkPresenceOnline?: PresenceDetail;
  }
}

/** Joins the `online` presence channel; the dashboard "Live" card reads what it publishes. Returns the leave function. */
function joinPresence(echo: NonNullable<ReturnType<typeof getEcho>>): () => void {
  const publish = (detail: PresenceDetail) => {
    window.__theralinkPresenceOnline = detail;
    window.dispatchEvent(new CustomEvent('theralink:presence-online', { detail }));
  };
  const empty: PresenceDetail = { total: 0, therapists: 0, patients: 0, admins: 0, therapistIds: [], adminIds: [] };

  let leavePresence = () => {};
  try {
    // Rebuild from the members hash (keyed by user id) so several tabs of one user count once.
    // Pusher stores user_info ({ role }) as the hash value — see routes/channels.php.
    const channel = echo.join('online') as unknown as {
      subscription?: { members?: { members?: Record<string, { role?: string } | undefined> } };
      here: (cb: () => void) => typeof channel;
      joining: (cb: () => void) => typeof channel;
      leaving: (cb: () => void) => typeof channel;
      error: (cb: () => void) => typeof channel;
    };
    const sync = () => {
      const hash = channel.subscription?.members?.members ?? {};
      const detail: PresenceDetail = { ...empty, therapistIds: [], adminIds: [] };
      Object.entries(hash).forEach(([userId, info]) => {
        const id = Number(userId);
        if (!Number.isFinite(id) || id <= 0) return;
        const role = info?.role != null ? String(info.role) : '';
        if (role === 'therapist') {
          detail.therapists += 1;
          detail.therapistIds.push(id);
        } else if (role === 'patient') {
          detail.patients += 1;
        } else if (role === 'admin') {
          detail.admins += 1;
          detail.adminIds.push(id);
        }
      });
      detail.total = detail.therapists + detail.patients + detail.admins;
      publish(detail);
    };
    channel.here(sync).joining(sync).leaving(sync).error(() => publish(empty));
    leavePresence = () => echo.leave('online');
  } catch {
    publish(empty);
  }

  return leavePresence;
}

export function useShellRealtime(panel: Panel, inboxChannel: string | undefined): void {
  const queryClient = useQueryClient();

  // Presence is independent of the inbox channel. The dashboard "Live" card reads window.__theralinkPresenceOnline; it must not wait on me.inbox_channel.
  useEffect(() => {
    let cancelled = false;
    let leavePresence = () => {};

    void loadEcho().then(({ getEcho }) => {
      const echo = getEcho();
      if (cancelled || !echo) {
        return;
      }
      leavePresence = joinPresence(echo);
    }).catch(() => undefined);

    return () => {
      cancelled = true;
      leavePresence();
    };
  }, []);

  useEffect(() => {
    if (!inboxChannel) {
      return;
    }

    const onInbox = (raw: InboxUpdatedPayload) => {
      const { unread, card } = normalize(raw);

      if (card && (card.title || card.body || card.id)) {
        clientToast(card.title ? String(card.title) : t('kit.lib_realtime_use_realtime.new_notification'), card.body ? String(card.body) : null);
      }

      if (card && String(card.type ?? '') === 'export_ready') {
        const id = Number(card.id);
        if (Number.isFinite(id) && id > 0 && !downloadedExportIds.has(id)) {
          downloadedExportIds.add(id);
          void fetchExportDownloadUrl(panel, id)
            .then(openExportDownloadUrl)
            .catch(() => undefined);
        }
      }

      if (unread !== null) {
        queryClient.setQueryData(queryKeys.unreadCount(panel), unread);
      } else {
        void queryClient.invalidateQueries({ queryKey: queryKeys.unreadCount(panel) });
      }

      window.dispatchEvent(new CustomEvent(INBOX_UPDATED_WINDOW_EVENT, { detail: raw ?? {} }));
    };

    let cancelled = false;
    let stopInbox = () => {};
    void loadEcho().then(({ listenInbox }) => {
      if (!cancelled) {
        stopInbox = listenInbox(inboxChannel, onInbox);
      }
    }).catch(() => undefined);

    // Same window event the Notifications page listens to for export downloads.
    const onDownload = (event: Event) => {
      const detail = (event as CustomEvent<{ url?: string }>).detail;
      openExportDownloadUrl(detail?.url != null ? String(detail.url) : '');
    };
    window.addEventListener('download-notification-export', onDownload);

    return () => {
      cancelled = true;
      stopInbox();
      window.removeEventListener('download-notification-export', onDownload);
    };
  }, [panel, inboxChannel, queryClient]);
}
