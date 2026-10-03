/**
 * Filament panel realtime: notification inbox + presence-online.
 * Booted from filament-realtime-echo blade via #tl-realtime-echo-boot.
 */

(() => {
    if (window.__theralinkFilamentRealtimeBooted) {
        return;
    }
    window.__theralinkFilamentRealtimeBooted = true;

    // —— Inbox (private channel) ————————————————————————————————

    let inboxSubscribed = false;
    let toastHost = null;
    let lastUnreadCount = null;
    let lastToastKey = '';
    let lastToastAt = 0;
    let inboxChannelName = '';
    /** @type {Set<number>} */
    const autoDownloadedExportIds = new Set();

    function normalizeInbox(raw) {
        let payload = raw;
        if (typeof payload === 'string') {
            try {
                payload = JSON.parse(payload);
            } catch {
                return {};
            }
        }
        if (!payload || typeof payload !== 'object') {
            return {};
        }
        if (typeof payload.data === 'string') {
            try {
                const nested = JSON.parse(payload.data);
                if (nested && typeof nested === 'object') {
                    payload = nested;
                }
            } catch {
                // keep outer payload
            }
        }
        let card = payload.notification;
        if (card && typeof card === 'object' && !Array.isArray(card) && Object.keys(card).length === 0) {
            card = null;
        }
        let unread = payload.unread_count ?? payload.unreadCount;
        unread = unread === undefined || unread === null ? null : Number(unread);
        if (unread !== null && Number.isNaN(unread)) {
            unread = null;
        }

        return {
            reason: payload.reason || null,
            unread_count: unread,
            notification: card && typeof card === 'object' && !Array.isArray(card) ? card : null,
        };
    }

    function ensureToastHost() {
        if (toastHost && document.body.contains(toastHost)) {
            return toastHost;
        }
        toastHost = document.getElementById('tl-inbox-toast-host');
        if (!toastHost) {
            toastHost = document.createElement('div');
            toastHost.id = 'tl-inbox-toast-host';
            toastHost.className = 'tl-inbox-toast-host';
            toastHost.setAttribute('aria-live', 'polite');
            document.body.appendChild(toastHost);
        }
        return toastHost;
    }

    /**
     * @param {string} title
     * @param {string|null|undefined} body
     * @param {'success'|'pending'} [variant='success']
     */
    function showClientToast(title, body, variant = 'success') {
        const tone = variant === 'pending' ? 'pending' : 'success';
        const key = String(title) + '|' + String(body || '') + '|' + tone;
        const now = Date.now();
        if (key === lastToastKey && now - lastToastAt < 2000) {
            return;
        }
        lastToastKey = key;
        lastToastAt = now;

        const host = ensureToastHost();
        const el = document.createElement('div');
        el.className = 'tl-inbox-toast tl-inbox-toast--' + tone;
        el.setAttribute('role', 'status');

        const icon = document.createElement('div');
        icon.className = 'tl-inbox-toast__icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML =
            tone === 'pending'
                ? '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>'
                : '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>';
        el.appendChild(icon);

        const main = document.createElement('div');
        main.className = 'tl-inbox-toast__main';

        const titleEl = document.createElement('p');
        titleEl.className = 'tl-inbox-toast__title';
        titleEl.textContent = title || 'New notification';
        main.appendChild(titleEl);

        if (body) {
            const bodyEl = document.createElement('p');
            bodyEl.className = 'tl-inbox-toast__body';
            bodyEl.textContent = body;
            main.appendChild(bodyEl);
        }

        el.appendChild(main);

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'tl-inbox-toast__close';
        close.setAttribute('aria-label', 'Dismiss');
        close.innerHTML =
            '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>';
        el.appendChild(close);

        host.appendChild(el);
        requestAnimationFrame(() => {
            el.classList.add('is-shown');
        });

        const remove = () => {
            el.classList.add('is-leaving');
            el.classList.remove('is-shown');
            setTimeout(() => {
                if (el.parentNode) {
                    el.parentNode.removeChild(el);
                }
            }, 220);
        };

        close.addEventListener('click', remove);
        setTimeout(remove, 8000);
    }

    window.__theralinkShowClientToast = showClientToast;

    /**
     * Queue a physio/admin export via fetch (no full-page reload / logo gate).
     * Shows the queued toast immediately on click for snappy UX.
     *
     * @param {HTMLFormElement} form
     * @param {{ title?: string, body?: string }} [options]
     * @returns {Promise<object>}
     */
    window.__theralinkQueueExportForm = async function therlinkQueueExportForm(form, options = {}) {
        if (!form || !(form instanceof HTMLFormElement)) {
            throw new Error('Export form is required');
        }

        const title = options.title || 'Export queued';
        const body =
            options.body ||
            "We'll add a Download notification to your bell menu when it's ready.";

        showClientToast(title, body, 'pending');

        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        let data = {};
        try {
            data = await response.json();
        } catch {
            data = {};
        }

        if (!response.ok) {
            showClientToast(
                data.title ? String(data.title) : 'Export failed',
                data.body ? String(data.body) : 'Please try again.',
            );
            throw new Error(data.body || 'Export request failed');
        }

        if (data.status === 'already_in_progress') {
            showClientToast(
                data.title ? String(data.title) : 'Export already in progress',
                data.body ? String(data.body) : '',
                'pending',
            );
        }

        return data;
    };

    function requestExportAutoDownload(card) {
        if (!card || typeof card !== 'object') {
            return;
        }
        if (String(card.type || '') !== 'export_ready') {
            return;
        }
        const id = Number(card.id);
        if (!Number.isFinite(id) || id <= 0 || autoDownloadedExportIds.has(id)) {
            return;
        }
        if (!window.Livewire || typeof window.Livewire.dispatch !== 'function') {
            return;
        }
        autoDownloadedExportIds.add(id);
        window.Livewire.dispatch('export-ready-auto-download', { id });
    }

    let lastOpenedDownloadUrl = '';
    let lastOpenedDownloadAt = 0;

    /**
     * Trigger a file download in-place (hidden iframe).
     * Avoids window.open blank/grey tabs over the panel.
     */
    function openExportDownloadUrl(url) {
        if (!url || typeof url !== 'string') {
            return;
        }
        const trimmed = url.trim();
        if (!trimmed) {
            return;
        }
        const now = Date.now();
        if (trimmed === lastOpenedDownloadUrl && now - lastOpenedDownloadAt < 1500) {
            return;
        }
        lastOpenedDownloadUrl = trimmed;
        lastOpenedDownloadAt = now;

        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        frame.src = trimmed;
        frame.style.cssText = 'position:fixed;width:0;height:0;border:0;visibility:hidden;pointer-events:none;';
        document.body.appendChild(frame);
        window.setTimeout(() => {
            if (frame.parentNode) {
                frame.parentNode.removeChild(frame);
            }
        }, 60_000);
    }

    // Expose for Alpine on the notifications page (dedupe with the window listener).
    window.__theralinkOpenExportUrl = openExportDownloadUrl;

    function handleInboxEvent(raw) {
        const payload = normalizeInbox(raw);
        const card = payload.notification;
        const unread = payload.unread_count;

        if (unread !== null) {
            lastUnreadCount = unread;
        }

        if (card && (card.title || card.body || card.id)) {
            showClientToast(
                card.title ? String(card.title) : 'New notification',
                card.body ? String(card.body) : null,
            );
        }

        requestExportAutoDownload(card);

        if (window.Livewire && typeof window.Livewire.dispatch === 'function') {
            if (unread !== null && !Number.isNaN(unread)) {
                window.Livewire.dispatch('notification-inbox-unread', { count: unread });
            } else {
                window.Livewire.dispatch('refresh-sidebar');
            }
            if (/\/notifications(\/|$|\?)/.test(window.location.pathname || '')) {
                window.Livewire.dispatch('notification-inbox-updated', raw || {});
            }
        }
    }

    function subscribeInbox() {
        if (inboxSubscribed || !window.Echo || typeof window.Echo.private !== 'function') {
            return;
        }
        if (!inboxChannelName) {
            return;
        }
        inboxSubscribed = true;
        try {
            window.Echo.private(inboxChannelName).listen('.notification.inbox.updated', (event) => {
                handleInboxEvent(event || {});
            });
        } catch {
            inboxSubscribed = false;
        }
    }

    // —— Presence (aggregates for admin dashboard) ————————————————
    // Always rebuild from Echo's members hash (keyed by auth user_id). That way
    // multi-tab connections for the same user count as one online person.

    let presenceJoined = false;

    function publishPresence(detail) {
        window.__theralinkPresenceOnline = detail;
        window.dispatchEvent(new CustomEvent('theralink:presence-online', { detail }));
    }

    function emptyPresence() {
        return {
            total: 0,
            therapists: 0,
            patients: 0,
            admins: 0,
            therapistIds: [],
            adminIds: [],
        };
    }

    /**
     * @param {object|null|undefined} channel Echo presence channel
     */
    function syncPresenceFromChannel(channel) {
        const hash = channel?.subscription?.members?.members;
        let therapists = 0;
        let patients = 0;
        let admins = 0;
        const therapistIds = [];
        const adminIds = [];

        if (hash && typeof hash === 'object') {
            Object.keys(hash).forEach((userId) => {
                const id = Number(userId);
                if (!Number.isFinite(id) || id <= 0) {
                    return;
                }
                const info = hash[userId];
                const role = info && info.role != null ? String(info.role) : '';
                if (role === 'therapist') {
                    therapists++;
                    therapistIds.push(id);
                } else if (role === 'patient') {
                    patients++;
                } else if (role === 'admin') {
                    admins++;
                    adminIds.push(id);
                }
            });
        }

        publishPresence({
            total: therapists + patients + admins,
            therapists,
            patients,
            admins,
            therapistIds,
            adminIds,
        });
    }

    function joinPresence() {
        if (presenceJoined || !window.Echo || typeof window.Echo.join !== 'function') {
            return;
        }
        presenceJoined = true;
        try {
            const channel = window.Echo.join('online');
            const sync = () => syncPresenceFromChannel(channel);
            channel
                .here(sync)
                .joining(sync)
                .leaving(sync)
                .error(() => {
                    presenceJoined = false;
                    publishPresence(emptyPresence());
                });
        } catch {
            presenceJoined = false;
            publishPresence(emptyPresence());
        }
    }

    // —— Boot ————————————————————————————————————————————————

    function bindExportDownloadListener() {
        if (window.__theralinkExportDownloadBound) {
            return;
        }
        window.__theralinkExportDownloadBound = true;
        window.addEventListener('download-notification-export', (event) => {
            const detail = event && event.detail && typeof event.detail === 'object' ? event.detail : {};
            const url = detail.url != null ? String(detail.url) : '';
            openExportDownloadUrl(url);
        });
    }

    function bootFromDom() {
        // Always bind download chrome; Echo subscribe still needs the boot node.
        bindExportDownloadListener();

        const el = document.getElementById('tl-realtime-echo-boot');
        if (!el) {
            return;
        }

        inboxChannelName = el.dataset.channel || '';

        const start = () => {
            subscribeInbox();
            joinPresence();
            if (!inboxSubscribed || !presenceJoined) {
                window.addEventListener(
                    'EchoLoaded',
                    () => {
                        subscribeInbox();
                        joinPresence();
                    },
                    { once: true },
                );
            }
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', start, { once: true });
        } else {
            start();
        }
    }

    bootFromDom();
})();
