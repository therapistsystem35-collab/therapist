/**
 * First-party Web Vitals RUM for the React portals (P9-01), loaded by resources/js/spa/lib/rum.ts.
 * Collects LCP / CLS / INP / TTFB via PerformanceObserver and POSTs to /rum/web-vitals.
 * Re-arms after each client-side route change (theralink:navigated, dispatched by lib/rum.ts).
 */
(function () {
    'use strict';

    if (window.__theralinkRumBooted) {
        return;
    }
    window.__theralinkRumBooted = true;

    const cfg = () => window.__theralinkRum || null;

    const ratingFor = (name, value) => {
        const v = Number(value);
        if (! Number.isFinite(v)) {
            return 'unknown';
        }

        // Thresholds align with web.dev Core Web Vitals (good / needs-improvement / poor).
        if (name === 'LCP') {
            return v <= 2500 ? 'good' : (v <= 4000 ? 'needs-improvement' : 'poor');
        }
        if (name === 'INP') {
            return v <= 200 ? 'good' : (v <= 500 ? 'needs-improvement' : 'poor');
        }
        if (name === 'CLS') {
            return v <= 0.1 ? 'good' : (v <= 0.25 ? 'needs-improvement' : 'poor');
        }
        if (name === 'TTFB') {
            return v <= 800 ? 'good' : (v <= 1800 ? 'needs-improvement' : 'poor');
        }

        return 'unknown';
    };

    const shouldSample = () => {
        const rate = Number(cfg()?.sampleRate ?? 1);
        if (! Number.isFinite(rate) || rate >= 1) {
            return true;
        }
        if (rate <= 0) {
            return false;
        }

        return Math.random() < rate;
    };

    const connectionType = () => {
        const c = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        return c && typeof c.effectiveType === 'string' ? c.effectiveType : null;
    };

    const send = (metric) => {
        const boot = cfg();
        if (! boot || ! boot.enabled || ! boot.endpoint) {
            return;
        }

        const body = JSON.stringify({
            panel: boot.panel || null,
            route: boot.route || null,
            path: boot.path || (typeof location !== 'undefined' ? location.pathname : null),
            name: metric.name,
            value: metric.value,
            rating: ratingFor(metric.name, metric.value),
            navType: metric.navType || 'navigate',
            connection: connectionType(),
            id: metric.id || null,
        });

        try {
            if (navigator.sendBeacon) {
                const blob = new Blob([body], { type: 'application/json' });
                if (navigator.sendBeacon(boot.endpoint, blob)) {
                    return;
                }
            }
        } catch (_) {
            // Fall through to fetch.
        }

        try {
            fetch(boot.endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body,
                keepalive: true,
                credentials: 'same-origin',
            }).catch(() => {});
        } catch (_) {
            // Never break the panel for RUM.
        }
    };

    const observers = [];
    let sessionId = 0;

    const stopObservers = () => {
        while (observers.length) {
            try {
                observers.pop().disconnect();
            } catch (_) {}
        }
    };

    const observe = (type, callback, buffered) => {
        try {
            const po = new PerformanceObserver((list) => callback(list.getEntries()));
            po.observe({ type, buffered: buffered !== false });
            observers.push(po);
        } catch (_) {
            // Unsupported entry type in this browser.
        }
    };

    const startCollection = (navType) => {
        const boot = cfg();
        if (! boot || ! boot.enabled || ! shouldSample()) {
            return;
        }

        stopObservers();
        sessionId += 1;
        const id = sessionId;

        // Refresh path/route after SPA navigations.
        boot.path = typeof location !== 'undefined' ? location.pathname : boot.path;

        let clsValue = 0;
        let inpValue = 0;
        let lcpValue = 0;

        observe('largest-contentful-paint', (entries) => {
            if (id !== sessionId || ! entries.length) {
                return;
            }
            const last = entries[entries.length - 1];
            lcpValue = last.startTime || 0;
        });

        observe('layout-shift', (entries) => {
            if (id !== sessionId) {
                return;
            }
            for (const entry of entries) {
                if (! entry.hadRecentInput) {
                    clsValue += entry.value || 0;
                }
            }
        });

        observe('event', (entries) => {
            if (id !== sessionId) {
                return;
            }
            for (const entry of entries) {
                if (entry.interactionId) {
                    const duration = entry.duration || 0;
                    if (duration > inpValue) {
                        inpValue = duration;
                    }
                }
            }
        }, false);

        // TTFB only meaningful on full document navigations.
        if (navType === 'navigate') {
            try {
                const nav = performance.getEntriesByType('navigation')[0];
                if (nav && typeof nav.responseStart === 'number') {
                    send({
                        name: 'TTFB',
                        value: Math.round(nav.responseStart),
                        navType,
                        id: 'ttfb-' + id,
                    });
                }
            } catch (_) {}
        }

        const flush = () => {
            if (id !== sessionId) {
                return;
            }
            if (lcpValue > 0) {
                send({ name: 'LCP', value: Math.round(lcpValue), navType, id: 'lcp-' + id });
            }
            send({ name: 'CLS', value: Math.round(clsValue * 1000) / 1000, navType, id: 'cls-' + id });
            if (inpValue > 0) {
                send({ name: 'INP', value: Math.round(inpValue), navType, id: 'inp-' + id });
            }
            stopObservers();
        };

        document.addEventListener('visibilitychange', function onHide() {
            if (document.visibilityState === 'hidden') {
                document.removeEventListener('visibilitychange', onHide);
                flush();
            }
        });

        // Safety flush if the tab stays open (SPA pages).
        window.setTimeout(flush, 15000);
    };

    const bootWhenReady = () => {
        if (! cfg()?.enabled) {
            return;
        }
        startCollection('navigate');
    };

    if (document.readyState === 'complete') {
        bootWhenReady();
    } else {
        window.addEventListener('load', bootWhenReady, { once: true });
    }

    document.addEventListener('theralink:navigated', () => {
        startCollection('spa');
    });
})();
