window.tlRunWire = function tlRunWire(ctx, flag, callback) {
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

(function initTheraLinkLoading() {
    const NAV_PENDING_KEY = 'tl-nav-pending';

    const initNavProgress = () => {
        const bar = document.getElementById('tl-nav-progress');
        if (! bar || bar.dataset.tlNavBound === '1') {
            return;
        }

        bar.dataset.tlNavBound = '1';

        const show = () => bar.classList.add('is-active');
        const hide = () => {
            bar.classList.remove('is-active');

            try {
                sessionStorage.removeItem(NAV_PENDING_KEY);
            } catch (error) {
                // ignore storage failures
            }
        };

        try {
            if (sessionStorage.getItem(NAV_PENDING_KEY) === '1') {
                show();
            }
        } catch (error) {
            // ignore storage failures
        }

        document.addEventListener('livewire:navigate', show);
        document.addEventListener('livewire:navigated', hide);
        document.addEventListener('livewire:navigate-error', hide);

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

        window.addEventListener('pageshow', hide);
        window.addEventListener('load', hide);
    };

    const bootstrap = () => {
        initNavProgress();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootstrap);
    } else {
        bootstrap();
    }
})();
