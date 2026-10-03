window.tlRunWire = window.tlRunWire || function tlRunWire(ctx, flag, callback) {
    if (! ctx || ctx[flag]) {
        return undefined;
    }

    ctx[flag] = true;

    return Promise.resolve(callback()).finally(() => {
        ctx[flag] = false;
    });
};

window.tlRunFilterApply = window.tlRunFilterApply || function tlRunFilterApply(ctx, callback) {
    return window.tlRunWire(ctx, 'filterApplySubmitting', callback);
};

window.tlRunFilterClear = window.tlRunFilterClear || function tlRunFilterClear(ctx, callback) {
    return window.tlRunWire(ctx, 'filterClearSubmitting', callback);
};

(function initTheraLinkPageLoader() {
    if (window.__tlPageLoaderInitialized) {
        return;
    }

    window.__tlPageLoaderInitialized = true;

    const PENDING_CLASS = 'tl-css-pending';
    const HARD_TIMEOUT_MS = 2500;
    const FADE_MS = 280;
    const MIN_VISIBLE_MS = 320;
    const NAV_SHOW_DELAY_MS = 140;
    const LOGIN_PENDING_KEY = 'tl-login-pending';

    let releaseTimer = null;
    let releaseGeneration = 0;
    let shownAt = 0;
    let hideTimer = null;
    let navShowTimer = null;
    let navSafetyTimer = null;

    const gate = () => document.getElementById('tl-css-gate');

    const reducedMotion = () => {
        try {
            return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        } catch (error) {
            return false;
        }
    };

    const fadeMs = () => (reducedMotion() ? 0 : FADE_MS);

    const storage = {
        get: (key) => {
            try {
                return sessionStorage.getItem(key) === '1';
            } catch (error) {
                return false;
            }
        },
        set: (key, on) => {
            try {
                if (on) {
                    sessionStorage.setItem(key, '1');
                } else {
                    sessionStorage.removeItem(key);
                }
            } catch (error) {
                // ignore
            }
        },
    };

    const markShown = () => {
        if (! shownAt) {
            shownAt = Date.now();
        }
    };

    const clearHideTimer = () => {
        clearTimeout(hideTimer);
        hideTimer = null;
    };

    const clearNavTimers = () => {
        clearTimeout(navShowTimer);
        clearTimeout(navSafetyTimer);
        navShowTimer = null;
        navSafetyTimer = null;
    };

    const hideNow = () => {
        clearHideTimer();
        shownAt = 0;
        document.documentElement.classList.remove(PENDING_CLASS);

        const el = gate();
        if (el) {
            el.classList.remove('is-active', 'is-leaving');
            el.setAttribute('aria-busy', 'false');
        }
    };

    const hide = ({ force = false } = {}) => {
        const el = gate();
        clearHideTimer();

        if (! el) {
            document.documentElement.classList.remove(PENDING_CLASS);
            return;
        }

        const finish = () => {
            const duration = fadeMs();
            el.classList.add('is-active');
            document.documentElement.classList.remove(PENDING_CLASS);

            const startFade = () => {
                el.classList.add('is-leaving');
                el.setAttribute('aria-busy', 'false');
                hideTimer = setTimeout(() => {
                    el.classList.remove('is-active', 'is-leaving');
                    shownAt = 0;
                    hideTimer = null;
                }, duration);
            };

            if (duration === 0) {
                startFade();
                return;
            }

            requestAnimationFrame(() => requestAnimationFrame(startFade));
        };

        if (force || ! shownAt) {
            finish();
            return;
        }

        const wait = Math.max(0, MIN_VISIBLE_MS - (Date.now() - shownAt));
        if (wait === 0) {
            finish();
            return;
        }

        hideTimer = setTimeout(finish, wait);
    };

    const show = ({ immediate = false } = {}) => {
        const el = gate();
        if (! el) {
            return;
        }

        clearHideTimer();
        el.classList.remove('is-leaving');
        el.classList.add('is-active');
        el.setAttribute('aria-busy', 'true');
        markShown();

        if (immediate) {
            document.documentElement.classList.add(PENDING_CLASS);
        }
    };

    const waitForStylesheet = (link) => {
        try {
            if (! link || link.sheet) {
                return Promise.resolve();
            }
        } catch (error) {
            return Promise.resolve();
        }

        return new Promise((resolve) => {
            const done = () => {
                link.removeEventListener('load', done);
                link.removeEventListener('error', done);
                resolve();
            };
            link.addEventListener('load', done);
            link.addEventListener('error', done);
        });
    };

    const hasPendingStylesheets = () => {
        for (const link of document.querySelectorAll('link[rel="stylesheet"]')) {
            try {
                if (! link.sheet) {
                    return true;
                }
            } catch (error) {
                // ignore
            }
        }

        return false;
    };

    const armCssGate = ({ forcePending = false } = {}) => {
        const generation = ++releaseGeneration;
        clearTimeout(releaseTimer);
        releaseTimer = null;

        const shouldHold = forcePending
            || hasPendingStylesheets()
            || storage.get(LOGIN_PENDING_KEY)
            || document.documentElement.classList.contains(PENDING_CLASS);

        if (! shouldHold) {
            storage.set(LOGIN_PENDING_KEY, false);
            return;
        }

        document.documentElement.classList.add(PENDING_CLASS);
        markShown();

        const el = gate();
        if (el) {
            el.classList.remove('is-leaving');
            el.setAttribute('aria-busy', 'true');
        }

        const release = () => {
            if (generation !== releaseGeneration) {
                return;
            }

            clearTimeout(releaseTimer);
            releaseTimer = null;
            storage.set(LOGIN_PENDING_KEY, false);
            hide();
        };

        releaseTimer = setTimeout(release, HARD_TIMEOUT_MS);
        Promise.all([...document.querySelectorAll('link[rel="stylesheet"]')].map(waitForStylesheet))
            .finally(release);
    };

    const stopNav = () => {
        clearNavTimers();

        if (document.documentElement.classList.contains(PENDING_CLASS)) {
            return;
        }

        const el = gate();
        if (el && (el.classList.contains('is-active') || shownAt)) {
            hide();
        }
    };

    const startNav = () => {
        clearNavTimers();
        navShowTimer = setTimeout(() => show(), NAV_SHOW_DELAY_MS);
        navSafetyTimer = setTimeout(stopNav, 12000);
    };

    window.tlPageLoader = { show, hide, hideNow };

    const isPanelShell = () => document.querySelector('.fi-body') !== null;

    if (document.documentElement.classList.contains(PENDING_CLASS) || storage.get(LOGIN_PENDING_KEY)) {
        markShown();
    }

    const bootCssGate = () => {
        if (! isPanelShell() && ! storage.get(LOGIN_PENDING_KEY) && ! document.documentElement.classList.contains(PENDING_CLASS)) {
            return;
        }

        armCssGate();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootCssGate);
    } else {
        bootCssGate();
    }

    document.addEventListener('livewire:navigated', () => {
        stopNav();
        armCssGate({ forcePending: hasPendingStylesheets() });
    });
    document.addEventListener('livewire:navigate', startNav);
    document.addEventListener('livewire:navigate-error', stopNav);
    window.addEventListener('popstate', stopNav);

    const shouldTrackNavigation = (anchor) => {
        if (! anchor || anchor.hasAttribute('download')) {
            return false;
        }

        const target = anchor.getAttribute('target');
        if (target && target !== '_self') {
            return false;
        }

        const href = anchor.getAttribute('href');
        if (
            ! href
            || href.startsWith('#')
            || href.startsWith('mailto:')
            || href.startsWith('tel:')
            || href.startsWith('javascript:')
        ) {
            return false;
        }

        let url;
        try {
            url = new URL(href, window.location.href);
        } catch (error) {
            return false;
        }

        if (url.origin !== window.location.origin) {
            return false;
        }

        if (
            url.pathname === window.location.pathname
            && url.search === window.location.search
            && ! url.hash
        ) {
            return false;
        }

        return (
            anchor.closest('.fi-body') !== null
            || anchor.hasAttribute('wire:navigate')
            || anchor.hasAttribute('wire:navigate.hover')
        );
    };

    document.addEventListener(
        'click',
        (event) => {
            if (event.defaultPrevented || event.button !== 0) {
                return;
            }

            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            const anchor = event.target.closest('a[href]');
            if (shouldTrackNavigation(anchor)) {
                startNav();
            }
        },
        true,
    );
})();
