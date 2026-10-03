/**
 * Presence-channel join for live "users online" (admin dashboard).
 * Booted from presence-online-echo blade via #tl-presence-online-boot.
 *
 * Served from public/js/filament/presence-online.js (asset URL). Keep both in sync.
 */

let joined = false;
let debugOn = false;
/** @type {Map<number, string>} */
const members = new Map();

function log(...args) {
    if (!debugOn) {
        return;
    }
    console.log('[TheraLink presence]', ...args);
}

function memberSnapshot() {
    return Array.from(members.entries()).map(([id, role]) => ({ id, role }));
}

function publish() {
    const detail = { members: memberSnapshot() };
    // Stash for late listeners (Alpine mounts after first .here()).
    window.__theralinkPresenceOnline = detail;
    window.dispatchEvent(new CustomEvent('theralink:presence-online', { detail }));
    log('published', detail.members.length);
}

function upsertMember(raw) {
    if (!raw || typeof raw !== 'object') {
        return;
    }
    const id = Number(raw.id);
    if (!Number.isFinite(id) || id <= 0) {
        return;
    }
    const role = raw.role == null ? '' : String(raw.role);
    members.set(id, role);
}

function removeMember(raw) {
    if (!raw || typeof raw !== 'object') {
        return;
    }
    const id = Number(raw.id);
    if (!Number.isFinite(id) || id <= 0) {
        return;
    }
    members.delete(id);
}

function joinPresence() {
    if (joined || !window.Echo || typeof window.Echo.join !== 'function') {
        return;
    }
    joined = true;
    try {
        window.Echo.join('online')
            .here((users) => {
                members.clear();
                (Array.isArray(users) ? users : []).forEach(upsertMember);
                publish();
            })
            .joining((user) => {
                upsertMember(user);
                publish();
            })
            .leaving((user) => {
                removeMember(user);
                publish();
            })
            .error((err) => {
                joined = false;
                console.warn('[TheraLink presence] join error', err);
            });
        log('joined online');
    } catch (e) {
        joined = false;
        console.warn('[TheraLink presence] join failed', e);
    }
}

function bootFromDom() {
    const el = document.getElementById('tl-presence-online-boot');
    if (!el) {
        return;
    }

    debugOn = el.dataset.debug === '1';

    const start = () => {
        joinPresence();
        if (!joined) {
            window.addEventListener('EchoLoaded', joinPresence, { once: true });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}

bootFromDom();
