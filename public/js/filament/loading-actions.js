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
    const NAV_PENDING_KEY = 'tl-nav-pending';
    const LOGIN_PENDING_KEY = 'tl-login-pending';

    let releaseTimer = null;
    let releaseGeneration = 0;
    let gateShownAt = 0;
    let gateHideTimer = null;
    let navShowTimer = null;
    let navSafetyTimer = null;
    let navBarHideTimer = null;

    const getGate = () => document.getElementById('tl-css-gate');
    const getNavBar = () => document.getElementById('tl-nav-progress');

    const prefersReducedMotion = () => {
        try {
            return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        } catch (error) {
            return false;
        }
    };

    const fadeDuration = () => (prefersReducedMotion() ? 0 : FADE_MS);

    const markGateShown = () => {
        if (! gateShownAt) {
            gateShownAt = Date.now();
        }
    };

    const clearReleaseTimer = () => {
        if (releaseTimer !== null) {
            clearTimeout(releaseTimer);
            releaseTimer = null;
        }
    };

    const clearGateHideTimer = () => {
        if (gateHideTimer !== null) {
            clearTimeout(gateHideTimer);
            gateHideTimer = null;
        }
    };

    const clearNavTimers = () => {
        clearTimeout(navShowTimer);
        clearTimeout(navSafetyTimer);
        clearTimeout(navBarHideTimer);
        navShowTimer = null;
        navSafetyTimer = null;
        navBarHideTimer = null;
    };

    const setStorageFlag = (key, value) => {
        try {
            if (value === null) {
                sessionStorage.removeItem(key);
            } else {
                sessionStorage.setItem(key, value);
            }
        } catch (error) {
            // ignore storage failures
        }
    };

    const hasStorageFlag = (key) => {
        try {
            return sessionStorage.getItem(key) === '1';
        } catch (error) {
            return false;
        }
    };

    const hideNavBar = () => {
        const bar = getNavBar();
        if (bar) {
            bar.classList.remove('is-active');
        }
    };

    const showNavBar = () => {
        const bar = getNavBar();
        if (bar) {
            bar.classList.add('is-active');
        }
    };

    const hideGateNow = () => {
        const gate = getGate();
        clearGateHideTimer();
        gateShownAt = 0;

        if (! gate) {
            document.documentElement.classList.remove(PENDING_CLASS);
            return;
        }

        gate.classList.remove('is-active', 'is-leaving');
        gate.setAttribute('aria-busy', 'false');
        document.documentElement.classList.remove(PENDING_CLASS);
    };

    const hideGate = ({ force = false } = {}) => {
        const gate = getGate();
        clearGateHideTimer();

        if (! gate) {
            document.documentElement.classList.remove(PENDING_CLASS);
            return;
        }

        const finish = () => {
            const duration = fadeDuration();

            // Keep overlay painted while content is revealed, then fade out.
            gate.classList.add('is-active');
            document.documentElement.classList.remove(PENDING_CLASS);

            const startFade = () => {
                gate.classList.add('is-leaving');
                gate.setAttribute('aria-busy', 'false');

                gateHideTimer = setTimeout(() => {
                    gate.classList.remove('is-active', 'is-leaving');
                    gateShownAt = 0;
                    gateHideTimer = null;
                }, duration);
            };

            if (duration === 0) {
                startFade();
                return;
            }

            requestAnimationFrame(() => requestAnimationFrame(startFade));
        };

        if (force || ! gateShownAt) {
            finish();
            return;
        }

        const elapsed = Date.now() - gateShownAt;
        const wait = Math.max(0, MIN_VISIBLE_MS - elapsed);

        if (wait === 0) {
            finish();
            return;
        }

        gateHideTimer = setTimeout(finish, wait);
    };

    const showGate = ({ immediate = false } = {}) => {
        const gate = getGate();
        if (! gate) {
            return;
        }

        clearGateHideTimer();
        gate.classList.remove('is-leaving');
        gate.classList.add('is-active');
        gate.setAttribute('aria-busy', 'true');
        markGateShown();

        if (immediate) {
            document.documentElement.classList.add(PENDING_CLASS);
        }
    };

    const waitForStylesheet = (link) => {
        if (! link) {
            return Promise.resolve();
        }

        try {
            if (link.sheet) {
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
        const links = document.querySelectorAll('link[rel="stylesheet"]');

        for (const link of links) {
            try {
                if (! link.sheet) {
                    return true;
                }
            } catch (error) {
                // Ignore cross-origin access errors.
            }
        }

        return false;
    };

    const armCssGate = ({ forcePending = false } = {}) => {
        const generation = ++releaseGeneration;
        clearReleaseTimer();

        const shouldHold = forcePending
            || hasPendingStylesheets()
            || hasStorageFlag(LOGIN_PENDING_KEY)
            || document.documentElement.classList.contains(PENDING_CLASS);

        if (! shouldHold) {
            setStorageFlag(LOGIN_PENDING_KEY, null);
            return;
        }

        document.documentElement.classList.add(PENDING_CLASS);
        markGateShown();

        const gate = getGate();
        if (gate) {
            gate.classList.remove('is-leaving');
            gate.setAttribute('aria-busy', 'true');
        }

        const links = [...document.querySelectorAll('link[rel="stylesheet"]')];
        const waitAll = Promise.all(links.map(waitForStylesheet));

        const release = () => {
            if (generation !== releaseGeneration) {
                return;
            }

            clearReleaseTimer();
            setStorageFlag(LOGIN_PENDING_KEY, null);
            hideGate();
        };

        releaseTimer = setTimeout(release, HARD_TIMEOUT_MS);
        waitAll.finally(release);
    };

    const stopNavigationLoader = () => {
        clearNavTimers();
        hideNavBar();
        setStorageFlag(NAV_PENDING_KEY, null);

        const gate = getGate();
        const pendingCss = document.documentElement.classList.contains(PENDING_CLASS);

        // If the css gate is still holding the overlay, let armCssGate finish it.
        if (pendingCss) {
            return;
        }

        if (gate && (gate.classList.contains('is-active') || gateShownAt)) {
            hideGate();
        }
    };

    const startNavigationLoader = () => {
        clearNavTimers();
        setStorageFlag(NAV_PENDING_KEY, '1');
        showNavBar();

        navShowTimer = setTimeout(() => {
            showGate();
        }, NAV_SHOW_DELAY_MS);

        navSafetyTimer = setTimeout(() => {
            stopNavigationLoader();
        }, 12000);
    };

    window.tlPageLoader = {
        show: showGate,
        hide: hideGate,
        hideNow: hideGateNow,
    };

    if (document.documentElement.classList.contains(PENDING_CLASS) || hasStorageFlag(LOGIN_PENDING_KEY)) {
        markGateShown();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => armCssGate());
    } else {
        armCssGate();
    }

    document.addEventListener('livewire:navigated', () => {
        stopNavigationLoader();
        armCssGate({ forcePending: hasPendingStylesheets() });
    });

    document.addEventListener('livewire:navigate', startNavigationLoader);
    document.addEventListener('livewire:navigate-error', stopNavigationLoader);

    window.addEventListener('popstate', () => {
        stopNavigationLoader();
        navBarHideTimer = setTimeout(hideNavBar, 400);
    });

    window.addEventListener('pageshow', () => {
        setStorageFlag(NAV_PENDING_KEY, null);
        hideNavBar();
    });

    const isSameOriginNavigation = (anchor) => {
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

        return true;
    };

    const shouldTrackNavigation = (anchor) => {
        if (! isSameOriginNavigation(anchor)) {
            return false;
        }

        return (
            anchor.closest('.fi-body') !== null
            || anchor.hasAttribute('wire:navigate')
            || anchor.hasAttribute('wire:navigate.hover')
        );
    };

    // Fallback for full-page (non-SPA) panel links and older Livewire builds.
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
            if (! shouldTrackNavigation(anchor)) {
                return;
            }

            startNavigationLoader();
        },
        true,
    );
})();
