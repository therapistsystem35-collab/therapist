/**
 * TheraLink — Public Homepage v2
 * public/js/public-home.js
 *
 * Covers:
 *   1. Hero staggered reveal — adds .hero-ready to .tl-ph-hero via double-rAF
 *   2. Scroll-reveal via IntersectionObserver (.tl-reveal → .tl-reveal--in)
 *   3. Billing-period toggle on plan cards (re-implements home-plans.js logic)
 *   4. Testimonials marquee — enable animation + pause when off-screen
 *
 * Mobile nav toggle is handled by public-nav.js (loaded by the nav partial).
 * Animated mesh + orb drift is pure CSS (@keyframes in public-home.css).
 * No dependencies — vanilla JS only.
 */

(function () {
    'use strict';

    /* ==========================================================
       1. HERO STAGGERED REVEAL
       Adds .hero-ready to .tl-ph-hero via double requestAnimationFrame
       so the browser commits the initial opacity:0 / translateY state
       before flipping to the revealed state, ensuring a clean transition.
       CSS (.js-ready + .hero-ready selectors in public-home.css) handles
       all the visual work; this function only sets the trigger class.
       The inline <script> in <head> already added .js-ready and set a
       2 s timeout fallback — this function just fires the animation sooner.
       ========================================================== */
    function initHeroReveal() {
        var hero = document.querySelector('.tl-ph-hero');

        if (!hero) {
            return;
        }

        // Under reduce: add .hero-ready immediately (no transition delay).
        // CSS in @media(no-preference) wraps the hidden state, so elements
        // are already visible — this is just clean-up for the fallback timeout.
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            hero.classList.add('hero-ready');
            return;
        }

        // Double-rAF: first frame lets the browser paint the hidden initial
        // state, second frame flips the trigger for the CSS transition.
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                hero.classList.add('hero-ready');
            });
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

        /* ---- helpers ---- */

        function periodLabel(months) {
            return months === 1 ? '1 month' : months + ' months';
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
                return '<p class="tl-public-plans__contact-price"><strong>Contact us</strong></p>';
            }

            if (!period || !period.available) {
                return (
                    '<div class="tl-public-plans__pricing-unavailable">' +
                    '<p class="tl-public-plans__pricing-unavailable-title">Not offered</p>' +
                    '<p class="tl-public-plans__pricing-unavailable-copy">This plan is not available for ' +
                    escapeHtml(periodLabel(selectedMonths)) + '.</p>' +
                    '</div>'
                );
            }

            var qualifier = selectedMonths === 1 ? '/ month' : 'for ' + periodLabel(selectedMonths);
            var html = '<p class="tl-public-plans__price">';

            if (period.has_discount) {
                html +=
                    '<span class="tl-public-plans__price-original">' +
                    escapeHtml(period.base_total_label) +
                    '</span>' +
                    '<span class="tl-public-plans__price-amount">' +
                    escapeHtml(period.discounted_total_label) +
                    '</span>';
            } else {
                html +=
                    '<span class="tl-public-plans__price-amount">' +
                    escapeHtml(period.base_total_label) +
                    '</span>';
            }

            html +=
                '<span class="tl-public-plans__price-qualifier">' +
                escapeHtml(qualifier) +
                '</span></p>';

            return html;
        }

        function renderDiscount(plan, period) {
            if (!period || !period.available || !period.has_discount || !period.discount) {
                return '';
            }

            return (
                '<div class="tl-public-plans__discount-badge" aria-label="Active discount">' +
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

        root.classList.add('is-animated');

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
       INIT on DOMContentLoaded
       ========================================================== */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initHeroReveal();
            initReveal();
            initBillingToggle();
            initTestimonialsCarousel();
        });
    } else {
        initHeroReveal();
        initReveal();
        initBillingToggle();
        initTestimonialsCarousel();
    }
})();
