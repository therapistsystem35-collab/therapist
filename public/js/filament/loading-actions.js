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
    const FADE_MS = 180;
    /** Below this, hide instantly (cached / already-ready CSS — no floor, no fade). */
    const FAST_RESOLVE_MS = 160;
    const NAV_SHOW_DELAY_MS = 140;
    const LOGIN_PENDING_KEY = 'tl-login-pending';
    const DEFER_ATTR = 'data-tl-css-defer';

    let releaseTimer = null;
    let releaseGeneration = 0;
    let shownAt = 0;
    let hideTimer = null;
    let navShowTimer = null;
    let navSafetyTimer = null;
    const knownSheetHrefs = new Set();
    const CONTENT_HOST_SELECTORS = [
        '.physio-laralcn-shell__body',
        '.admin-laralcn-shell__body',
        '.patient-laralcn-shell__body',
    ];

    let contentHost = null;
    let contentHostObserver = null;

    const gate = () => document.getElementById('tl-css-gate');

    const findContentHost = () => {
        for (const selector of CONTENT_HOST_SELECTORS) {
            const node = document.querySelector(selector);
            if (node instanceof HTMLElement) {
                return node;
            }
        }

        return null;
    };

    const clearContentGateGeometry = (el) => {
        el.classList.remove('tl-page-loader--content');
        el.style.removeProperty('--tl-page-loader-top');
        el.style.removeProperty('--tl-page-loader-left');
        el.style.removeProperty('--tl-page-loader-width');
        el.style.removeProperty('--tl-page-loader-height');
    };

    /**
     * Keep the gate node outside Livewire morph; pin it to the shell body box
     * so SPA nav covers content only (sidebar + header stay visible).
     */
    const syncGateToContent = () => {
        const el = gate();
        if (! el) {
            return;
        }

        const host = findContentHost();
        if (! host) {
            contentHost = null;
            if (contentHostObserver) {
                contentHostObserver.disconnect();
                contentHostObserver = null;
            }
            clearContentGateGeometry(el);
            return;
        }

        if (contentHost !== host) {
            contentHost = host;
            if (contentHostObserver) {
                contentHostObserver.disconnect();
            }
            if (typeof ResizeObserver !== 'undefined') {
                contentHostObserver = new ResizeObserver(() => syncGateToContent());
                contentHostObserver.observe(host);
            }
        }

        const rect = host.getBoundingClientRect();
        el.classList.add('tl-page-loader--content');
        el.style.setProperty('--tl-page-loader-top', `${Math.max(0, rect.top)}px`);
        el.style.setProperty('--tl-page-loader-left', `${Math.max(0, rect.left)}px`);
        el.style.setProperty('--tl-page-loader-width', `${Math.max(0, rect.width)}px`);
        el.style.setProperty('--tl-page-loader-height', `${Math.max(0, rect.height)}px`);
    };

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

        const visibleFor = shownAt ? Date.now() - shownAt : 0;

        // Cached / already-ready: clear immediately — no min floor, no fade.
        if (force || ! shownAt || visibleFor < FAST_RESOLVE_MS || reducedMotion()) {
            hideNow();
            return;
        }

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

    const show = ({ immediate = false } = {}) => {
        const el = gate();
        if (! el) {
            return;
        }

        clearHideTimer();
        syncGateToContent();
        el.classList.remove('is-leaving');
        el.classList.add('is-active');
        el.setAttribute('aria-busy', 'true');
        markShown();

        if (immediate) {
            document.documentElement.classList.add(PENDING_CLASS);
        }
    };

    const sheetHref = (link) => {
        try {
            return link.href || link.getAttribute('href') || '';
        } catch (error) {
            return link.getAttribute('href') || '';
        }
    };

    const rememberSheets = () => {
        for (const link of document.querySelectorAll('link[rel="stylesheet"]')) {
            const href = sheetHref(link);
            if (href) {
                knownSheetHrefs.add(href);
            }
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

    /**
     * Gate sheets: shell/critical CSS only.
     * Skip data-tl-css-defer (page/Survey/optional).
     * When onlyNew, skip hrefs already seen (SPA re-entry must not re-block).
     */
    const collectGateStylesheets = ({ onlyNew = false } = {}) => {
        const links = [];

        for (const link of document.querySelectorAll('link[rel="stylesheet"]')) {
            if (link.hasAttribute(DEFER_ATTR)) {
                continue;
            }

            const href = sheetHref(link);
            if (onlyNew && href && knownSheetHrefs.has(href)) {
                continue;
            }

            links.push(link);
        }

        return links;
    };

    const collectPendingGateStylesheets = ({ onlyNew = false } = {}) => {
        const pending = [];

        for (const link of collectGateStylesheets({ onlyNew })) {
            try {
                if (! link.sheet) {
                    pending.push(link);
                }
            } catch (error) {
                // ignore cross-origin / inaccessible sheets
            }
        }

        return pending;
    };

    const hasPendingGateStylesheets = ({ onlyNew = false } = {}) =>
        collectPendingGateStylesheets({ onlyNew }).length > 0;

    const armCssGate = ({ forcePending = false, onlyNew = false } = {}) => {
        const generation = ++releaseGeneration;
        clearTimeout(releaseTimer);
        releaseTimer = null;
        // Cancel an in-flight fade so a re-arm cannot race hideTimer stripping classes
        // while PENDING is put back on (that left the white curtain up for Playwright).
        clearHideTimer();

        const pending = collectPendingGateStylesheets({ onlyNew });
        const shouldHold = forcePending
            || pending.length > 0
            || storage.get(LOGIN_PENDING_KEY)
            || document.documentElement.classList.contains(PENDING_CLASS);

        if (! shouldHold) {
            storage.set(LOGIN_PENDING_KEY, false);
            rememberSheets();
            hideNow();
            return;
        }

        document.documentElement.classList.add(PENDING_CLASS);
        markShown();
        syncGateToContent();

        const el = gate();
        if (el) {
            el.classList.remove('is-leaving');
            el.setAttribute('aria-busy', 'true');
        }

        const release = ({ force = false } = {}) => {
            if (generation !== releaseGeneration) {
                return;
            }

            clearTimeout(releaseTimer);
            releaseTimer = null;
            storage.set(LOGIN_PENDING_KEY, false);
            rememberSheets();

            if (force) {
                hideNow();
                return;
            }

            hide();
        };

        releaseTimer = setTimeout(() => release({ force: true }), HARD_TIMEOUT_MS);
        Promise.all(pending.map(waitForStylesheet)).finally(() => release());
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
        navSafetyTimer = setTimeout(() => {
            stopNav();
            // Last resort: never leave the nav curtain covering assertSee targets.
            const el = gate();
            if (document.documentElement.classList.contains(PENDING_CLASS)
                || (el && el.classList.contains('is-active'))) {
                hideNow();
            }
        }, 12000);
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

        syncGateToContent();
        armCssGate({ onlyNew: false });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootCssGate);
    } else {
        bootCssGate();
    }

    document.addEventListener('livewire:navigated', () => {
        stopNav();
        syncGateToContent();
        armCssGate({
            forcePending: hasPendingGateStylesheets({ onlyNew: true }),
            onlyNew: true,
        });
    });
    document.addEventListener('livewire:navigate', startNav);
    document.addEventListener('livewire:navigate-error', stopNav);
    window.addEventListener('popstate', stopNav);
    window.addEventListener('resize', syncGateToContent);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            hideNow();
        }
    });

    const shouldTrackNavigation = (anchor) => {
        if (! anchor || anchor.hasAttribute('download')) {
            return false;
        }

        // Plan-locked nav items (sidebar + mobile More) open the upsell dialog instead of
        // navigating. This capture listener runs before the dialog's window click handler
        // calls preventDefault, so without this skip the page loader covered the content
        // until the 12s safety timer. See filament.physio.laralcn.plan-lock-dialog.
        if (anchor.hasAttribute('data-plan-lock-dialog')) {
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
