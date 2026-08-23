/**
 * TheraLink — Public Homepage v2
 * public/js/public-home.js
 *
 * Covers:
 *   1. Hero staggered reveal — adds .hero-ready to .tl-ph-hero via double-rAF
 *   2. Scroll-reveal via IntersectionObserver (.tl-reveal → .tl-reveal--in)
 *   3. Billing-period toggle on plan cards (re-implements home-plans.js logic)
 *   4. Testimonials marquee — enable animation + pause when off-screen
 *   5. Feature wheel spinner — JS-positioned spokes + preview stage
 *
 * Mobile nav toggle is handled by public-nav.js (loaded by the nav partial).
 * Animated mesh + orb drift is pure CSS (@keyframes in public-home.css).
 * No dependencies — vanilla JS only.
 */

(function () {
    'use strict';

    var EASTERN_ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩';

    function tlConvertDigits(value) {
        if (document.documentElement.dir !== 'rtl') {
            return String(value);
        }

        return String(value).replace(/[0-9]/g, function (digit) {
            return EASTERN_ARABIC_DIGITS[digit.charCodeAt(0) - 48];
        });
    }

    /* ==========================================================
       1. HERO STAGGERED REVEAL
       Adds .hero-ready after hero assets load (2 s fallback), then
       builds ONE SVG path through live card positions and traces it.
       ========================================================== */
    var HERO_ASSET_FALLBACK_MS = 2000;

    function whenHeroImageReady(img) {
        return new Promise(function (resolve) {
            if (!img) {
                resolve();
                return;
            }

            function finish() {
                if (typeof img.decode === 'function') {
                    img.decode().then(resolve).catch(resolve);
                    return;
                }

                resolve();
            }

            if (img.complete && img.naturalWidth > 0) {
                finish();
                return;
            }

            img.addEventListener('load', finish, { once: true });
            img.addEventListener('error', finish, { once: true });
        });
    }

    function collectHeroAssetImages(hero) {
        var images = [];
        var bg = hero.querySelector('.tl-ph-hero__bg');

        if (bg) {
            images.push(bg);
        }

        hero.querySelectorAll('.tl-ph-hero__brand-icon').forEach(function (img) {
            images.push(img);
        });

        return images;
    }

    function waitForHeroAssets(hero) {
        var images = collectHeroAssetImages(hero);

        if (!images.length) {
            return Promise.resolve();
        }

        return Promise.all(images.map(whenHeroImageReady));
    }

    function roundCoord(value) {
        return Math.round(value * 10) / 10;
    }

    function smoothPathThrough(points) {
        if (!points.length) {
            return '';
        }

        if (points.length === 1) {
            return 'M ' + roundCoord(points[0].x) + ' ' + roundCoord(points[0].y);
        }

        var d = 'M ' + roundCoord(points[0].x) + ' ' + roundCoord(points[0].y);

        for (var i = 0; i < points.length - 1; i += 1) {
            var p0 = points[i === 0 ? 0 : i - 1];
            var p1 = points[i];
            var p2 = points[i + 1];
            var p3 = points[i + 2] || p2;
            var cp1x = p1.x + (p2.x - p0.x) / 6;
            var cp1y = p1.y + (p2.y - p0.y) / 6;
            var cp2x = p2.x - (p3.x - p1.x) / 6;
            var cp2y = p2.y - (p3.y - p1.y) / 6;

            d += ' C '
                + roundCoord(cp1x) + ' ' + roundCoord(cp1y) + ', '
                + roundCoord(cp2x) + ' ' + roundCoord(cp2y) + ', '
                + roundCoord(p2.x) + ' ' + roundCoord(p2.y);
        }

        return d;
    }

    function collectHeroThreadPoints(visual, cards) {
        var isDesktop = window.matchMedia('(min-width: 961px)').matches;
        var points = [];

        for (var i = 0; i < cards.length; i += 1) {
            var card = cards[i];
            // offset* ignores CSS translate/scale used by the entrance animation.
            var y = card.offsetTop + card.offsetHeight / 2;
            var x = isDesktop
                ? card.offsetLeft
                : card.offsetLeft + card.offsetWidth;

            points.push({ x: x, y: y });
        }

        if (!points.length) {
            return points;
        }

        // Lead-in from above the first card so the stroke starts at the top.
        points.unshift({
            x: points[0].x,
            y: Math.max(4, points[0].y - Math.min(36, points[0].y * 0.45)),
        });

        return points;
    }

    function layoutHeroThread(hero) {
        var visual = hero.querySelector('.tl-ph-hero__visual');
        var svg = hero.querySelector('.tl-ph-hero__thread');
        var path = hero.querySelector('.tl-ph-hero__thread-path');
        var cards = hero.querySelectorAll('.tl-ph-hero__fcard');

        if (!visual || !svg || !path || !cards.length) {
            return null;
        }

        var width = Math.max(1, visual.clientWidth);
        var height = Math.max(1, visual.clientHeight);

        svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
        svg.setAttribute('width', String(width));
        svg.setAttribute('height', String(height));

        var points = collectHeroThreadPoints(visual, cards);
        var d = smoothPathThrough(points);

        if (!d) {
            return null;
        }

        path.setAttribute('d', d);
        return path;
    }

    function showHeroThread(path) {
        if (!path) {
            return;
        }

        path.style.transition = 'none';
        path.style.strokeDasharray = 'none';
        path.style.strokeDashoffset = '0';
    }

    function drawHeroThread(path, durationMs) {
        if (!path || typeof path.getTotalLength !== 'function') {
            return;
        }

        var length = 0;

        try {
            length = path.getTotalLength();
        } catch (error) {
            showHeroThread(path);
            return;
        }

        if (!(length > 0)) {
            showHeroThread(path);
            return;
        }

        path.style.transition = 'none';
        path.style.strokeDasharray = String(length);
        path.style.strokeDashoffset = String(length);
        // Force paint of the hidden stroke before animating.
        path.getBoundingClientRect();

        requestAnimationFrame(function () {
            path.style.transition = 'stroke-dashoffset ' + (durationMs / 1000) + 's linear';
            path.style.strokeDashoffset = '0';
        });
    }

    function startHeroThread(hero) {
        var chainStartMs = 900;
        var walkDurMs = 2800;

        window.setTimeout(function () {
            var path = layoutHeroThread(hero);
            hero.classList.add('hero-chain-walking');

            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                showHeroThread(path);
                return;
            }

            drawHeroThread(path, walkDurMs);
        }, chainStartMs);
    }

    function markHeroReady(hero) {
        if (hero.classList.contains('hero-ready')) {
            return;
        }

        hero.classList.remove('hero-loading');

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            hero.classList.add('hero-ready');
            hero.classList.add('hero-chain-walking');
            showHeroThread(layoutHeroThread(hero));
            return;
        }

        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                hero.classList.add('hero-ready');
                startHeroThread(hero);
            });
        });
    }

    function initHeroReveal() {
        var hero = document.querySelector('.tl-ph-hero');

        if (!hero) {
            return;
        }

        hero.classList.add('hero-loading');

        var fallbackTimer = window.setTimeout(function () {
            markHeroReady(hero);
        }, HERO_ASSET_FALLBACK_MS);

        waitForHeroAssets(hero).then(function () {
            window.clearTimeout(fallbackTimer);
            markHeroReady(hero);
        });

        var resizeTimer = null;
        window.addEventListener('resize', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () {
                if (!hero.classList.contains('hero-chain-walking')) {
                    return;
                }

                showHeroThread(layoutHeroThread(hero));
            }, 160);
        });
    }

    /* ==========================================================
       2. SCROLL REVEAL
       Handles two reveal patterns in a single shared observer:
         • .tl-reveal  → adds .tl-reveal--in  (original pattern, section headings)
         • [data-reveal] → adds .is-revealed   (staggered cards, gated on .js-ready)
       Unobserves each element after first reveal — no re-trigger on scroll-back.
       ========================================================== */
    function initReveal() {
        // .js-reveal gates the hidden state for .tl-reveal elements.
        // [data-reveal] elements are gated on .js-ready (set by the inline <script>).
        document.documentElement.classList.add('js-reveal');

        var prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var revealEls      = document.querySelectorAll('.tl-reveal');
        var dataRevealEls  = document.querySelectorAll('[data-reveal]');

        // Reduced-motion or no IntersectionObserver: reveal all immediately.
        if (prefersReduced || !('IntersectionObserver' in window)) {
            revealEls.forEach(function (el) { el.classList.add('tl-reveal--in'); });
            dataRevealEls.forEach(function (el) { el.classList.add('is-revealed'); });
            return;
        }

        // Single shared observer — threshold slightly higher than the hero (0.15)
        // so cards reveal before they're fully visible, rootMargin trims the bottom
        // trigger-zone so deeply-scrolled content doesn't fire prematurely.
        var observer = new IntersectionObserver(
            function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) { return; }

                    if (entry.target.hasAttribute('data-reveal')) {
                        entry.target.classList.add('is-revealed');
                    } else {
                        entry.target.classList.add('tl-reveal--in');
                    }
                    observer.unobserve(entry.target);
                });
            },
            {
                threshold: 0.15,
                rootMargin: '0px 0px -40px 0px',
            }
        );

        revealEls.forEach(function (el) { observer.observe(el); });
        dataRevealEls.forEach(function (el) { observer.observe(el); });
    }

    /* ==========================================================
       3. BILLING PERIOD TOGGLE
       Reads JSON payload from #tl-plans-payload and updates
       plan card pricing/discount when a period button is clicked.
       ========================================================== */
    function initBillingToggle() {
        var root = document.getElementById('tl-public-plans');

        if (!root) {
            return; // Plans section not rendered (no active plans)
        }

        var payloadEl = document.getElementById('tl-plans-payload');

        if (!payloadEl) {
            return;
        }

        var payload;

        try {
            payload = JSON.parse(payloadEl.textContent || '{}');
        } catch (e) {
            return;
        }

        var plans = payload.plans || [];
        var selectedMonths = 1;
        var i18n = window.TL_I18N || {};

        /* ---- helpers ---- */

        function periodLabel(months) {
            if (months === 1) {
                return i18n.billingOneMonth || '1 month';
            }

            var monthsTemplate = i18n.billingMonths || 'months';

            if (monthsTemplate.indexOf(':n') !== -1) {
                return monthsTemplate.replace(':n', tlConvertDigits(String(months)));
            }

            return tlConvertDigits(String(months)) + ' ' + monthsTemplate;
        }

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function planById(id) {
            for (var i = 0; i < plans.length; i++) {
                if (plans[i].id === id) {
                    return plans[i];
                }
            }
            return null;
        }

        function planPeriod(plan, months) {
            if (!plan || !plan.periods) {
                return null;
            }
            return plan.periods[String(months)] || null;
        }

        /* ---- render helpers ---- */

        function renderPricing(plan, period) {
            if ((plan.monthly_price || 0) <= 0) {
                return '<p class="tl-public-plans__contact-price"><strong>' +
                    escapeHtml(i18n.contactUs || 'Contact us') +
                    '</strong></p>';
            }

            if (!period || !period.available) {
                var unavailableCopy = (i18n.planNotAvailable || 'This plan is not available for :period.')
                    .replace(':period', periodLabel(selectedMonths));
                return (
                    '<div class="tl-public-plans__pricing-unavailable">' +
                    '<p class="tl-public-plans__pricing-unavailable-title">' +
                    escapeHtml(i18n.notOffered || 'Not offered') +
                    '</p>' +
                    '<p class="tl-public-plans__pricing-unavailable-copy">' +
                    escapeHtml(unavailableCopy) +
                    '</p>' +
                    '</div>'
                );
            }

            var html = '<p class="tl-public-plans__price">';

            if (period.has_discount) {
                html +=
                    '<span class="tl-public-plans__price-original">' +
                    escapeHtml(period.base_display_label) +
                    '</span>' +
                    '<span class="tl-public-plans__price-amount">' +
                    escapeHtml(period.discounted_display_label) +
                    '</span>';
            } else {
                html +=
                    '<span class="tl-public-plans__price-amount">' +
                    escapeHtml(period.base_display_label) +
                    '</span>';
            }

            html +=
                '<span class="tl-public-plans__price-qualifier">' +
                escapeHtml(i18n.pricePerMonth || '/ month') +
                '</span>';

            if (period.supporting_price_label) {
                html += '<span class="tl-public-plans__price-supporting">' +
                    escapeHtml(period.supporting_price_label) +
                    '</span>';
            }

            html += '</p>';

            return html;
        }

        function renderDiscount(plan, period) {
            if (!period || !period.available || !period.has_discount || !period.discount) {
                return '';
            }

            return (
                '<div class="tl-public-plans__discount-badge" aria-label="' +
                escapeHtml(i18n.activeDiscount || 'Active discount') +
                '">' +
                '<svg class="tl-public-plans__discount-icon tl-icon" aria-hidden="true">' +
                '<use href="#tl-icon-tag"></use></svg>' +
                '<div class="tl-public-plans__discount-copy">' +
                '<span class="tl-public-plans__discount-label">' +
                escapeHtml(period.discount.label) +
                '</span>' +
                '<span class="tl-public-plans__discount-expiry">' +
                escapeHtml(period.discount.expiry_label) +
                '</span>' +
                '</div></div>'
            );
        }

        /* ---- DOM update ---- */

        var prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // Fade root's innerHTML out, swap the content, then fade back in.
        // One rAF ensures the browser renders the opacity:0 state before the swap,
        // giving a clean fade-in on the incoming text without any layout delay.
        // Under reduce: content is replaced synchronously with no visual transition.
        function fadeUpdate(el, newHtml) {
            if (!el) { return; }

            if (prefersReducedMotion) {
                el.innerHTML = newHtml;
                return;
            }

            el.classList.add('is-fading');

            requestAnimationFrame(function () {
                el.innerHTML = newHtml;
                // Force reflow so the browser acknowledges opacity:0 before removing the class
                void el.offsetWidth;
                el.classList.remove('is-fading');
            });
        }

        function updateCards() {
            var cards = root.querySelectorAll('[data-plan-id]');

            cards.forEach(function (card) {
                var id = parseInt(card.getAttribute('data-plan-id'), 10);
                var plan = planById(id);
                var period = planPeriod(plan, selectedMonths);

                fadeUpdate(card.querySelector('[data-pricing-root]'),  renderPricing(plan, period));
                fadeUpdate(card.querySelector('[data-discount-root]'), renderDiscount(plan, period));

                card.classList.toggle(
                    'tl-public-plans__card--unavailable',
                    !!(period && !period.available && (plan.monthly_price || 0) > 0)
                );
            });
        }

        function updateToggleButtons() {
            var buttons = root.querySelectorAll('[data-billing-months]');

            buttons.forEach(function (btn) {
                var months = parseInt(btn.getAttribute('data-billing-months'), 10);
                var isActive = months === selectedMonths;

                btn.classList.toggle('tl-public-plans__billing-toggle-btn--active', isActive);
                btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });
        }

        /* ---- event binding ---- */

        root.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-billing-months]');

            if (!btn) {
                return;
            }

            var months = parseInt(btn.getAttribute('data-billing-months'), 10);

            if (months === selectedMonths) {
                return; // already active
            }

            selectedMonths = months;
            updateToggleButtons();
            updateCards();
        });

        // Sync initial state (server renders month=1 as active; just confirm JS agrees)
        updateToggleButtons();
    }

    /* ==========================================================
       4. TESTIMONIALS MARQUEE
       Adds .is-animated when motion is allowed. Pauses with
       .is-paused while the carousel is off-screen (saves work;
       hover/focus pause is CSS-only).
       ========================================================== */
    function initTestimonialsCarousel() {
        var root = document.querySelector('[data-testimonials-carousel]');

        if (!root) {
            return;
        }

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        var track = root.querySelector('.tl-testimonials__track');

        if (!track) {
            return;
        }

        function cards() {
            return Array.prototype.slice.call(track.querySelectorAll('.tl-testimonial-card'));
        }

        function syncLoop() {
            var list = cards();
            var half = list.length / 2;

            if (half < 1 || !list[0] || !list[half]) {
                return;
            }

            var loop = Math.abs(list[half].offsetLeft - list[0].offsetLeft);

            if (loop <= 0) {
                return;
            }

            root.style.setProperty('--tl-testimonials-loop', loop + 'px');
            root.style.setProperty('--tl-testimonials-duration', (loop / 42) + 's');
            root.classList.add('is-animated');
        }

        function scheduleSync() {
            window.requestAnimationFrame(function () {
                syncLoop();
            });
        }

        scheduleSync();

        if (typeof ResizeObserver !== 'undefined') {
            var resizeObserver = new ResizeObserver(scheduleSync);
            resizeObserver.observe(track);
        } else {
            window.addEventListener('resize', scheduleSync);
        }

        if (document.fonts && typeof document.fonts.ready === 'object' && document.fonts.ready.then) {
            document.fonts.ready.then(scheduleSync).catch(function () {});
        }

        if (!('IntersectionObserver' in window)) {
            return;
        }

        var observer = new IntersectionObserver(
            function (entries) {
                entries.forEach(function (entry) {
                    root.classList.toggle('is-paused', !entry.isIntersecting);
                });
            },
            { threshold: 0.05 }
        );

        observer.observe(root);
    }

    /* ==========================================================
       5a. FEATURE PREVIEW IMAGES — skeleton until fully loaded
       ========================================================== */
    function initFeatureImageSkeletons() {
        var medias = document.querySelectorAll('[data-feature-media]');

        if (!medias.length) {
            return;
        }

        function markReady(media) {
            media.classList.remove('is-loading');
            media.classList.add('is-ready');
        }

        medias.forEach(function (media) {
            var img = media.querySelector('[data-feature-image]');

            if (!img) {
                markReady(media);
                return;
            }

            function finish() {
                if (typeof img.decode === 'function') {
                    img.decode().then(function () {
                        markReady(media);
                    }).catch(function () {
                        markReady(media);
                    });
                    return;
                }

                markReady(media);
            }

            if (img.complete && img.naturalWidth > 0) {
                finish();
                return;
            }

            img.addEventListener('load', finish, { once: true });
            img.addEventListener('error', function () {
                markReady(media);
            }, { once: true });
        });
    }

    /* ==========================================================
       5. FEATURE WHEEL SPINNER
       Decorative disc + spokes positioned in JS (siblings of the
       disc). Click / drag / Spin updates rotation + right preview.
       ========================================================== */
    function initFeatureShowcase() {
        initFeatureImageSkeletons();
        var root = document.querySelector('[data-feature-showcase]');

        if (!root) {
            return;
        }

        var wheel = root.querySelector('.tl-wheel');
        var viewport = root.querySelector('[data-wheel-viewport]');
        var disc = root.querySelector('[data-wheel-disc]');
        var hubTitle = root.querySelector('[data-wheel-hub-title]');
        var spinBtn = root.querySelector('[data-wheel-spin]');
        var mobileTitle = root.querySelector('[data-feature-mobile-title]');
        var mobileCopy = root.querySelector('[data-feature-mobile-copy]');
        var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-feature-tab]'));
        var panels = Array.prototype.slice.call(root.querySelectorAll('[data-feature-panel]'));

        if (!wheel || !viewport || !disc || !tabs.length || tabs.length !== panels.length) {
            return;
        }

        var count = tabs.length;
        var step = 360 / count;
        var activeIndex = 0;
        var rotation = 0;
        var radiusPx = 0;
        var prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var dragging = false;
        var dragMoved = false;
        var lastAngle = 0;
        var lastTime = 0;
        var velocity = 0;
        var inertiaRaf = null;
        var animTimer = null;

        function normalize(deg) {
            var value = deg % 360;
            return value < 0 ? value + 360 : value;
        }

        function shortestDelta(from, to) {
            var delta = normalize(to - from);
            if (delta > 180) {
                delta -= 360;
            }
            return delta;
        }

        function rotationForIndex(index) {
            return -index * step;
        }

        function nearestIndex(rot) {
            var raw = Math.round((-rot) / step);
            return ((raw % count) + count) % count;
        }

        function measureRadius() {
            radiusPx = Math.max(96, viewport.clientWidth * 0.335);
        }

        function paint(rot) {
            rotation = rot;
            disc.style.transform = 'rotate(' + rotation + 'deg)';

            tabs.forEach(function (tab, i) {
                var angle = i * step + rotation;
                tab.style.transform =
                    'translate(-50%, -50%) rotate(' + angle + 'deg) translateX(' + radiusPx + 'px) rotate(' + (-angle) + 'deg)';
            });
        }

        function setAnimating(on) {
            wheel.classList.toggle('is-animating', !!on && !prefersReduced);
            if (animTimer) {
                window.clearTimeout(animTimer);
                animTimer = null;
            }
            if (on && !prefersReduced) {
                animTimer = window.setTimeout(function () {
                    wheel.classList.remove('is-animating');
                    animTimer = null;
                }, 750);
            }
        }

        function setActive(index, options) {
            options = options || {};
            var next = ((index % count) + count) % count;
            activeIndex = next;

            var target = rotationForIndex(activeIndex);
            if (options.spins) {
                target = rotation + shortestDelta(rotation, target) + (options.spins * 360 * (options.spinsDir || 1));
            } else if (options.animate !== false) {
                target = rotation + shortestDelta(rotation, target);
            }

            setAnimating(options.animate !== false && !prefersReduced);
            paint(target);

            tabs.forEach(function (tab, i) {
                var selected = i === activeIndex;
                tab.classList.toggle('is-active', selected);
                tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            });

            panels.forEach(function (panel, i) {
                var selected = i === activeIndex;
                panel.classList.toggle('is-active', selected);
                if (selected) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });

            if (hubTitle) {
                hubTitle.textContent = panels[activeIndex].getAttribute('data-feature-title') || '';
            }

            if (mobileTitle) {
                mobileTitle.textContent = panels[activeIndex].getAttribute('data-feature-title') || '';
            }

            if (mobileCopy) {
                mobileCopy.textContent = panels[activeIndex].getAttribute('data-feature-copy') || '';
            }
        }

        function pointerAngle(event) {
            var rect = viewport.getBoundingClientRect();
            var cx = rect.left + rect.width / 2;
            var cy = rect.top + rect.height / 2;
            var clientX = event.clientX;
            var clientY = event.clientY;

            if (event.touches && event.touches[0]) {
                clientX = event.touches[0].clientX;
                clientY = event.touches[0].clientY;
            }

            return Math.atan2(clientY - cy, clientX - cx) * (180 / Math.PI);
        }

        function stopInertia() {
            if (inertiaRaf) {
                window.cancelAnimationFrame(inertiaRaf);
                inertiaRaf = null;
            }
        }

        function settleToNearest() {
            setActive(nearestIndex(rotation), { animate: true });
        }

        function runInertia() {
            stopInertia();

            if (prefersReduced || Math.abs(velocity) < 0.08) {
                settleToNearest();
                return;
            }

            var frame = function () {
                velocity *= 0.95;
                setAnimating(false);
                paint(rotation + velocity);

                if (Math.abs(velocity) < 0.08) {
                    settleToNearest();
                    return;
                }

                inertiaRaf = window.requestAnimationFrame(frame);
            };

            inertiaRaf = window.requestAnimationFrame(frame);
        }

        function onPointerDown(event) {
            if (event.button != null && event.button !== 0) {
                return;
            }

            var tab = event.target.closest ? event.target.closest('[data-feature-tab]') : null;
            if (tab && viewport.contains(tab)) {
                var index = parseInt(tab.getAttribute('data-feature-index'), 10);
                if (!isNaN(index)) {
                    stopInertia();
                    setActive(index, { animate: true });
                }
                event.preventDefault();
                return;
            }

            if (event.target.closest && event.target.closest('[data-wheel-spin]')) {
                return;
            }

            stopInertia();
            dragging = true;
            dragMoved = false;
            velocity = 0;
            lastAngle = pointerAngle(event);
            lastTime = performance.now();
            setAnimating(false);

            if (event.pointerId != null && viewport.setPointerCapture) {
                try { viewport.setPointerCapture(event.pointerId); } catch (err) { /* ignore */ }
            }

            event.preventDefault();
        }

        function onPointerMove(event) {
            if (!dragging) {
                return;
            }

            var angle = pointerAngle(event);
            var delta = shortestDelta(lastAngle, angle);
            var now = performance.now();
            var dt = Math.max(16, now - lastTime);

            if (Math.abs(delta) > 0.35) {
                dragMoved = true;
            }

            paint(rotation + delta);
            velocity = delta / (dt / 16);
            lastAngle = angle;
            lastTime = now;
        }

        function onPointerUp() {
            if (!dragging) {
                return;
            }

            dragging = false;

            if (dragMoved) {
                runInertia();
            } else {
                settleToNearest();
            }
        }

        if (spinBtn) {
            spinBtn.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                stopInertia();
                var hops = 2 + Math.floor(Math.random() * (count - 1));
                setActive(activeIndex + hops, { animate: true, spins: 2, spinsDir: 1 });
            });
        }

        viewport.addEventListener('pointerdown', onPointerDown);
        window.addEventListener('pointermove', onPointerMove);
        window.addEventListener('pointerup', onPointerUp);
        window.addEventListener('pointercancel', onPointerUp);

        root.addEventListener('keydown', function (event) {
            if (!root.contains(document.activeElement)) {
                return;
            }

            var handled = true;

            if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
                stopInertia();
                setActive(activeIndex + 1);
            } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
                stopInertia();
                setActive(activeIndex - 1);
            } else if (event.key === 'Home') {
                stopInertia();
                setActive(0);
            } else if (event.key === 'End') {
                stopInertia();
                setActive(count - 1);
            } else {
                handled = false;
            }

            if (handled) {
                event.preventDefault();
            }
        });

        measureRadius();
        paint(0);
        setActive(0, { animate: false });
        root.setAttribute('data-wheel-ready', '1');

        window.addEventListener('resize', function () {
            measureRadius();
            paint(rotation);
        });
    }

    /* ==========================================================
       6. WAITING LIST MODAL
       Plain JS modal controller for the public home page. We do not rely
       on Alpine here because the public Vite app bundle is currently empty.
       ========================================================== */
    function initWaitingListModal() {
        var section = document.querySelector('[data-waiting-list-modal]');
        if (!section) {
            return;
        }

        var trigger = section.querySelector('[data-waiting-list-open]');
        var shell = section.querySelector('[data-waiting-list-modal-shell]');
        var dialog = section.querySelector('[data-waiting-list-dialog]');
        var closeButtons = Array.prototype.slice.call(section.querySelectorAll('[data-waiting-list-close]'));
        var isOpen = section.getAttribute('data-waiting-list-modal-open') === 'true';
        var lastFocused = null;

        if (!trigger || !shell || !dialog) {
            return;
        }

        function focusable() {
            return Array.prototype.slice.call(
                dialog.querySelectorAll(
                    'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
                )
            ).filter(function (node) {
                return !node.hidden && node.offsetParent !== null;
            });
        }

        function toggleBodyLock(locked) {
            document.documentElement.classList.toggle('tl-modal-open', locked);
            document.body.classList.toggle('tl-modal-open', locked);
        }

        function sync(open) {
            isOpen = open;
            section.setAttribute('data-waiting-list-modal-open', open ? 'true' : 'false');
            shell.hidden = !open;
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggleBodyLock(open);
        }

        function focusFirst() {
            var nodes = focusable();

            if (nodes.length) {
                nodes[0].focus({ preventScroll: true });
                return;
            }

            dialog.focus({ preventScroll: true });
        }

        function openModal() {
            lastFocused = document.activeElement;
            sync(true);
            window.requestAnimationFrame(function () {
                focusFirst();
            });
        }

        function closeModal() {
            var focusTarget = trigger || lastFocused;

            sync(false);

            if (focusTarget && typeof focusTarget.focus === 'function') {
                window.requestAnimationFrame(function () {
                    focusTarget.focus({ preventScroll: true });
                });
            }
        }

        document.addEventListener('theralink:waiting-list-close', closeModal);

        trigger.addEventListener('click', openModal);

        closeButtons.forEach(function (button) {
            button.addEventListener('click', closeModal);
        });

        document.addEventListener('keydown', function (event) {
            if (!isOpen) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                closeModal();
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            var nodes = focusable();

            if (!nodes.length) {
                event.preventDefault();
                dialog.focus({ preventScroll: true });
                return;
            }

            var first = nodes[0];
            var last = nodes[nodes.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus({ preventScroll: true });
                return;
            }

            if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus({ preventScroll: true });
            }
        });

        sync(isOpen);

        if (isOpen) {
            window.requestAnimationFrame(function () {
                focusFirst();
            });
        }
    }

    /* ==========================================================
       7. WAITING LIST — in-place AJAX submit (no full-page reload)
       ========================================================== */
    function initWaitingListForm() {
        var section = document.querySelector('[data-waiting-list-section]');
        var form = document.querySelector('[data-waiting-list-form]');
        if (!form || !section) {
            return;
        }

        var phonePattern = /^[0-9+().\-\s]{3,30}$/;
        var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        var submitBtn = form.querySelector('[data-waiting-list-submit]');
        var feedback = section.querySelector('[data-waiting-list-feedback]');
        var nameMax = parseInt(form.getAttribute('data-full-name-max') || '120', 10);
        var phoneMax = parseInt(form.getAttribute('data-phone-max') || '30', 10);
        var emailMax = parseInt(form.getAttribute('data-email-max') || '254', 10);
        var csrfTokenUrl = form.getAttribute('data-csrf-token-url') || '/csrf-token';
        var submitLabel = submitBtn ? submitBtn.textContent : (window.TL_I18N && window.TL_I18N.joinWaitingList) || 'Join waiting list';
        var submitting = false;
        var i18n = window.TL_I18N || {};

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function field(name) {
            if (name === 'phone') {
                return form.querySelector('[data-waiting-list-field="phone"]')
                    || form.querySelector('input[name="phone"]');
            }

            return form.querySelector('[data-waiting-list-field="' + name + '"]');
        }

        function phoneUi() {
            var root = form.querySelector('.phone-country-input');

            return {
                root: root,
                local: root ? root.querySelector('[data-static-local]') : null,
                trigger: root ? root.querySelector('[data-static-flag-trigger]') : null,
            };
        }

        function errorEl(name) {
            return form.querySelector('[data-waiting-list-error="' + name + '"]');
        }

        function setError(name, message) {
            var input = field(name);
            var err = errorEl(name);
            var phoneControls = name === 'phone' ? phoneUi() : null;
            var targetInput = phoneControls && phoneControls.local ? phoneControls.local : input;
            if (!input || !err) {
                return;
            }
            if (message) {
                err.textContent = message;
                err.hidden = false;
                targetInput.setAttribute('aria-invalid', 'true');
                if (phoneControls && phoneControls.trigger) {
                    phoneControls.trigger.setAttribute('aria-invalid', 'true');
                }
            } else {
                err.textContent = '';
                err.hidden = true;
                targetInput.removeAttribute('aria-invalid');
                if (phoneControls && phoneControls.trigger) {
                    phoneControls.trigger.removeAttribute('aria-invalid');
                }
            }
        }

        function clearFieldErrors() {
            ['full_name', 'phone', 'email'].forEach(function (name) {
                setError(name, '');
            });
            form.querySelectorAll('[data-waiting-list-server-error]').forEach(function (el) {
                el.remove();
            });
        }

        function setFeedback(message, type) {
            if (!feedback) {
                return;
            }

            feedback.innerHTML = '';
            if (!message) {
                return;
            }

            var p = document.createElement('p');
            p.className = 'tl-waiting-list__alert tl-waiting-list__alert--' + type;
            p.setAttribute('role', type === 'success' ? 'status' : 'alert');
            p.textContent = message;
            feedback.appendChild(p);
        }

        function firstNameFromFullName(fullName) {
            var trimmed = (fullName || '').trim();
            if (!trimmed) {
                return '';
            }

            return trimmed.split(/\s+/)[0] || '';
        }

        function showSuccessDialog(firstName) {
            var shell = document.querySelector('[data-waiting-list-success-dialog]');
            var closeButton = null;
            var okButton = null;

            if (!shell) {
                shell = document.createElement('div');
                shell.className = 'tl-waiting-list-success';
                shell.setAttribute('data-waiting-list-success-dialog', '');
                shell.setAttribute('role', 'dialog');
                shell.setAttribute('aria-modal', 'true');
                shell.setAttribute('aria-labelledby', 'tl-waiting-list-success-title');
                shell.setAttribute('aria-describedby', 'tl-waiting-list-success-message');
                shell.hidden = true;
                shell.innerHTML = [
                    '<button type="button" class="tl-waiting-list-success__backdrop" data-waiting-list-success-close tabindex="-1" aria-label="' +
                        escapeHtml(i18n.closeConfirmation || 'Close confirmation') +
                    '"></button>',
                    '<div class="tl-waiting-list-success__panel" tabindex="-1">',
                    '<button type="button" class="tl-waiting-list-success__close" data-waiting-list-success-close aria-label="' +
                        escapeHtml(i18n.closeConfirmation || 'Close confirmation') +
                    '"><span aria-hidden="true">&times;</span></button>',
                    '<div class="tl-waiting-list-success__icon" aria-hidden="true">',
                    '<svg class="tl-waiting-list-success__pulse tl-waiting-list-success__pulse--animate" viewBox="0 0 48 48" focusable="false" aria-hidden="true">',
                    '<path d="M6 25h8l4-10 7 20 5-14 4 4h8" />',
                    '</svg>',
                    '</div>',
                    '<p class="tl-waiting-list-success__eyebrow">' + escapeHtml(i18n.waitlistConfirmed || 'Waitlist confirmed') + '</p>',
                    '<h2 id="tl-waiting-list-success-title"></h2>',
                    '<p id="tl-waiting-list-success-message">' + escapeHtml(i18n.waitlistConfirmedCopy || "We'll message you soon so you're ready to start using TheraLink from September 1, 2026.") + '</p>',
                    '<button type="button" class="tl-btn tl-btn--primary tl-waiting-list-success__ok" data-waiting-list-success-close>' +
                        escapeHtml(i18n.gotIt || 'Got it') +
                    '</button>',
                    '</div>',
                ].join('');
                document.body.appendChild(shell);
            }

            var panel = shell.querySelector('.tl-waiting-list-success__panel');
            var titleEl = shell.querySelector('#tl-waiting-list-success-title');
            var messageEl = shell.querySelector('#tl-waiting-list-success-message');
            closeButton = shell.querySelector('.tl-waiting-list-success__close');
            okButton = shell.querySelector('.tl-waiting-list-success__ok');

            function closeSuccessDialog() {
                shell.classList.remove('is-visible');
                document.documentElement.classList.remove('tl-success-modal-open');
                document.body.classList.remove('tl-success-modal-open');
                window.setTimeout(function () {
                    shell.hidden = true;
                }, 180);
            }

            shell.querySelectorAll('[data-waiting-list-success-close]').forEach(function (button) {
                button.onclick = closeSuccessDialog;
            });

            shell.onkeydown = function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeSuccessDialog();
                }
            };

            if (titleEl) {
                titleEl.textContent = firstName
                    ? (i18n.successHeadlineNamed || "You're on the list, :name.").replace(':name', firstName)
                    : (i18n.successHeadline || "You're on the list.");
            }

            if (messageEl) {
                messageEl.textContent = i18n.waitlistConfirmedCopy ||
                    "We'll message you soon so you're ready to start using TheraLink from September 1, 2026.";
            }

            shell.hidden = false;
            document.documentElement.classList.add('tl-success-modal-open');
            document.body.classList.add('tl-success-modal-open');

            window.requestAnimationFrame(function () {
                shell.classList.add('is-visible');
                (okButton || closeButton || panel).focus({ preventScroll: true });
            });
        }

        function setSubmitting(isSubmitting) {
            submitting = isSubmitting;
            if (!submitBtn) {
                return;
            }
            submitBtn.disabled = isSubmitting;
            submitBtn.textContent = isSubmitting ? (i18n.submitting || 'Submitting…') : submitLabel;
        }

        function csrfInput() {
            return form.querySelector('input[name="_token"]');
        }

        function currentCsrfToken() {
            var tokenInput = csrfInput();
            return tokenInput && tokenInput.value ? tokenInput.value : '';
        }

        function syncCsrfToken(token) {
            var tokenInput = csrfInput();
            if (tokenInput && token) {
                tokenInput.value = token;
            }
            return token || currentCsrfToken();
        }

        function refreshCsrfToken() {
            return fetch(csrfTokenUrl, {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                cache: 'no-store',
            })
                .then(function (response) {
                    if (!response.ok) {
                        return currentCsrfToken();
                    }

                    return response.json().then(function (data) {
                        return syncCsrfToken(data && data.token ? data.token : '');
                    });
                })
                .catch(function () {
                    return currentCsrfToken();
                });
        }

        function submitWaitingList(token) {
            var formData = new FormData(form);
            if (token) {
                formData.set('_token', token);
            }

            var headers = {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
            if (token) {
                headers['X-CSRF-TOKEN'] = token;
            }

            return fetch(form.action, {
                method: 'POST',
                headers: headers,
                body: formData,
                credentials: 'same-origin',
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, status: response.status, data: data };
                    }).catch(function () {
                        return { ok: false, status: response.status, data: null };
                    });
                });
        }

        function validate() {
            var fullName = (field('full_name').value || '').trim();
            var phoneInput = field('phone');
            var phone = (phoneInput && window.theralinkReadPhoneE164
                ? window.theralinkReadPhoneE164(phoneInput)
                : phoneInput && phoneInput.value
                    ? phoneInput.value
                    : '').trim();
            var email = (field('email').value || '').trim();
            var ok = true;

            if (fullName.length < 2) {
                setError('full_name', i18n.validationFullNameRequired || 'Enter your full name.');
                ok = false;
            } else if (fullName.length > nameMax) {
                setError('full_name', (i18n.validationFullNameMax || 'Full name must be at most :max characters.').replace(':max', tlConvertDigits(String(nameMax))));
                ok = false;
            } else {
                setError('full_name', '');
            }

            if (phone.length === 0) {
                setError('phone', i18n.validationPhoneRequired || 'Enter your phone number.');
                ok = false;
            } else if (phone.length > phoneMax || !phonePattern.test(phone)) {
                setError('phone', i18n.validationPhoneFormat || 'Enter a phone number using normal international phone formatting.');
                ok = false;
            } else {
                setError('phone', '');
            }

            if (email !== '' && (email.length > emailMax || !emailPattern.test(email))) {
                setError('email', i18n.validationEmailFormat || 'Enter a valid email address, or leave it blank.');
                ok = false;
            } else {
                setError('email', '');
            }

            return ok;
        }

        function applyServerErrors(errors) {
            var firstInvalid = null;
            ['full_name', 'phone', 'email'].forEach(function (name) {
                if (errors && errors[name] && errors[name][0]) {
                    setError(name, errors[name][0]);
                    if (!firstInvalid) {
                        firstInvalid = field(name);
                    }
                }
            });
            if (firstInvalid) {
                firstInvalid.focus({ preventScroll: true });
            }
        }

            ['full_name', 'phone', 'email'].forEach(function (name) {
            var input = field(name);
            var phoneControls = name === 'phone' ? phoneUi() : null;
            var blurTarget = phoneControls && phoneControls.local ? phoneControls.local : input;
            var inputTarget = phoneControls && phoneControls.local ? phoneControls.local : input;

            if (!input || !blurTarget || !inputTarget) {
                return;
            }
            blurTarget.addEventListener('blur', function () {
                validate();
            });
            inputTarget.addEventListener('input', function () {
                setError(name, '');
            });
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (submitting) {
                return;
            }

            clearFieldErrors();
            setFeedback('', 'error');

            if (!validate()) {
                var firstInvalid = form.querySelector('[aria-invalid="true"]');
                if (firstInvalid) {
                    firstInvalid.focus({ preventScroll: true });
                }
                return;
            }

            setSubmitting(true);

            refreshCsrfToken()
                .then(function (token) {
                    return submitWaitingList(token);
                })
                .then(function (result) {
                    if (result.ok && result.data && result.data.ok) {
                        var firstName = firstNameFromFullName(field('full_name').value || '');
                        setFeedback('', 'success');
                        form.reset();
                        document.dispatchEvent(new CustomEvent('theralink:waiting-list-close'));
                        showSuccessDialog(firstName);
                        return;
                    }

                    if (result.status === 422 && result.data && result.data.errors) {
                        applyServerErrors(result.data.errors);
                        return;
                    }

                    if (result.status === 419) {
                        setFeedback(i18n.sessionExpired || 'Your form session expired. Please try again.', 'error');
                        return;
                    }

                    setFeedback(
                        (result.data && result.data.message) ||
                            (i18n.failureMessage || 'We could not save your details right now. Please try again in a moment.'),
                        'error'
                    );
                })
                .catch(function () {
                    setFeedback(
                        i18n.failureMessage || 'We could not save your details right now. Please try again in a moment.',
                        'error'
                    );
                })
                .finally(function () {
                    setSubmitting(false);
                });
        });
    }

    /* ==========================================================
       INIT on DOMContentLoaded
       ========================================================== */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initHeroReveal();
            initReveal();
            initBillingToggle();
            initTestimonialsCarousel();
            initFeatureShowcase();
            initWaitingListModal();
            initWaitingListForm();
        });
    } else {
        initHeroReveal();
        initReveal();
        initBillingToggle();
        initTestimonialsCarousel();
        initFeatureShowcase();
        initWaitingListModal();
        initWaitingListForm();
    }
})();
