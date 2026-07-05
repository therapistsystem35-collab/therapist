window.tlRunWire = window.tlRunWire || function tlRunWire(ctx, flag, callback) {
    if (! ctx || ctx[flag]) {
        return undefined;
    }

    ctx[flag] = true;

    const invoke = () => Promise.resolve(callback());

    const wire = ctx.$wire;
    const pending = wire && typeof wire.$commit === 'function'
        ? wire.$commit().then(invoke)
        : invoke();

    return pending.finally(() => {
        ctx[flag] = false;
    });
};

(function initTheraLinkNavProgress() {
    if (window.__tlNavProgressInitialized) {
        return;
    }

    window.__tlNavProgressInitialized = true;

    const NAV_PENDING_KEY = 'tl-nav-pending';
    let hideFallbackTimer = null;
    let safetyTimer = null;

    const getBar = () => document.getElementById('tl-nav-progress');

    const clearTimers = () => {
        clearTimeout(hideFallbackTimer);
        clearTimeout(safetyTimer);
        hideFallbackTimer = null;
        safetyTimer = null;
    };

    const hide = () => {
        const bar = getBar();
        if (bar) {
            bar.classList.remove('is-active');
        }

        clearTimers();

        try {
            sessionStorage.removeItem(NAV_PENDING_KEY);
        } catch (error) {
            // ignore storage failures
        }
    };

    const show = () => {
        const bar = getBar();
        if (! bar) {
            return;
        }

        bar.classList.add('is-active');

        clearTimeout(safetyTimer);
        safetyTimer = setTimeout(hide, 12000);
    };

    const scheduleHideFallback = (delayMs = 400) => {
        clearTimeout(hideFallbackTimer);
        hideFallbackTimer = setTimeout(hide, delayMs);
    };

    try {
        sessionStorage.removeItem(NAV_PENDING_KEY);
    } catch (error) {
        // ignore storage failures
    }

    hide();

    document.addEventListener('livewire:navigated', hide);
    document.addEventListener('livewire:navigate-error', hide);

    window.addEventListener('popstate', () => {
        hide();
        scheduleHideFallback(400);
    });

    window.addEventListener('pageshow', hide);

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

            try {
                sessionStorage.setItem(NAV_PENDING_KEY, '1');
            } catch (error) {
                // ignore storage failures
            }

            show();
        },
        true,
    );
})();
