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

    function showClientToast(title, body) {
        const key = String(title) + '|' + String(body || '');
        const now = Date.now();
        if (key === lastToastKey && now - lastToastAt < 2000) {
            return;
        }
        lastToastKey = key;
        lastToastAt = now;

        const host = ensureToastHost();
        const el = document.createElement('div');
        el.className = 'tl-inbox-toast tl-inbox-toast--success';
        el.setAttribute('role', 'status');

        const icon = document.createElement('div');
        icon.className = 'tl-inbox-toast__icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML =
            '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>';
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

    function bootFromDom() {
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
