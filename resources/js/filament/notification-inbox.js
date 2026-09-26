/**
 * Private-channel inbox Echo listener + DOM toast (Filament success look).
 * Booted from notification-inbox-echo blade via #tl-inbox-echo-boot.
 */

let subscribed = false;
let toastHost = null;
let lastUnreadCount = null;
let lastToastKey = '';
let lastToastAt = 0;
let debugOn = false;
let channelName = '';

function log(...args) {
    if (!debugOn) {
        return;
    }
    console.log('[TheraLink inbox]', ...args);
}

function normalize(raw) {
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

/** DOM toast — styled like Filament success CRUD flashes. */
function showClientToast(title, body) {
    const key = String(title) + '|' + String(body || '');
    const now = Date.now();
    if (key === lastToastKey && now - lastToastAt < 2000) {
        log('toast debounced');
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
    log('toast shown', { title, body });
}

function handleInboxEvent(raw) {
    const payload = normalize(raw);
    const card = payload.notification;
    const unread = payload.unread_count;

    log('event', {
        reason: payload.reason,
        unread_count: unread,
        lastUnreadCount,
        title: card && card.title,
    });

    if (unread !== null) {
        lastUnreadCount = unread;
    }

    // Toast when a slim card is present (count-only pushes have null card).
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
        // Inbox page refetch only when the notifications UI is open.
        if (/\/notifications(\/|$|\?)/.test(window.location.pathname || '')) {
            window.Livewire.dispatch('notification-inbox-updated', raw || {});
        }
    }
}

function subscribeInbox() {
    if (subscribed || !window.Echo || typeof window.Echo.private !== 'function') {
        return;
    }
    if (!channelName) {
        return;
    }
    subscribed = true;
    try {
        window.Echo.private(channelName).listen('.notification.inbox.updated', (event) => {
            handleInboxEvent(event || {});
        });
        log('subscribed', channelName);
    } catch (e) {
        subscribed = false;
        console.warn('[TheraLink inbox] subscribe failed', e);
    }
}

function bootFromDom() {
    const el = document.getElementById('tl-inbox-echo-boot');
    if (!el) {
        return;
    }

    channelName = el.dataset.channel || '';
    debugOn = el.dataset.debug === '1';

    const start = () => {
        subscribeInbox();
        if (!subscribed) {
            window.addEventListener('EchoLoaded', subscribeInbox, { once: true });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}

bootFromDom();
