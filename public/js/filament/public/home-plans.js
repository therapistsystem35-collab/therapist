(function () {
    'use strict';

    var root = document.getElementById('tl-public-plans');

    if (!root) {
        return;
    }

    var payloadEl = document.getElementById('tl-plans-payload');

    if (!payloadEl) {
        return;
    }

    var payload = JSON.parse(payloadEl.textContent || '{}');
    var periods = payload.periods || [1, 3, 6, 12];
    var plans = payload.plans || [];
    var selectedMonths = 1;

    function periodLabel(months) {
        return months === 1 ? '1 month' : months + ' months';
    }

    function formatPeriodTab(months) {
        return months === 1 ? '1 mo' : months + ' mo';
    }

    function planById(id) {
        for (var i = 0; i < plans.length; i += 1) {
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

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderPricing(plan, period) {
        if ((plan.monthly_price || 0) <= 0) {
            return '<p class="tl-public-plans__contact-price"><strong>Contact us</strong></p>';
        }

        if (!period || !period.available) {
            return (
                '<div class="tl-public-plans__pricing-unavailable">' +
                '<p class="tl-public-plans__pricing-unavailable-title">Not offered</p>' +
                '<p class="tl-public-plans__pricing-unavailable-copy">This plan is not available for ' +
                escapeHtml(periodLabel(selectedMonths)) +
                '.</p></div>'
            );
        }

        var html = '<div class="tl-public-plans__pricing-inner">';

        if (period.has_discount) {
            html += '<div class="tl-public-plans__price-stack">' +
                '<span class="tl-public-plans__price-original">' + escapeHtml(period.base_total_label) + '</span>' +
                '<span class="tl-public-plans__price-amount">' + escapeHtml(period.discounted_total_label) + '</span>' +
                '</div>';
        } else {
            html += '<span class="tl-public-plans__price-amount">' + escapeHtml(period.base_total_label) + '</span>';
        }

        html += '<p class="tl-public-plans__price-period">for ' + escapeHtml(periodLabel(selectedMonths)) + '</p>';

        if (plan.monthly_price_label) {
            html += '<p class="tl-public-plans__price-monthly">' + escapeHtml(plan.monthly_price_label) + ' / month</p>';
        }

        html += '</div>';

        return html;
    }

    function renderDiscount(plan, period) {
        if (!period || !period.available || !period.has_discount || !period.discount) {
            return '';
        }

        return (
            '<div class="tl-public-plans__discount-badge" aria-label="Active discount">' +
            '<svg class="tl-public-plans__discount-icon tl-icon" aria-hidden="true"><use href="#tl-icon-tag"></use></svg>' +
            '<div class="tl-public-plans__discount-copy">' +
            '<span class="tl-public-plans__discount-label">' + escapeHtml(period.discount.label) + '</span>' +
            '<span class="tl-public-plans__discount-expiry">' + escapeHtml(period.discount.expiry_label) + '</span>' +
            '</div></div>'
        );
    }

    function renderCards() {
        var cards = root.querySelectorAll('[data-plan-id]');

        cards.forEach(function (card) {
            var id = parseInt(card.getAttribute('data-plan-id'), 10);
            var plan = planById(id);
            var period = planPeriod(plan, selectedMonths);
            var pricingRoot = card.querySelector('[data-pricing-root]');
            var discountRoot = card.querySelector('[data-discount-root]');

            if (pricingRoot) {
                pricingRoot.innerHTML = renderPricing(plan, period);
            }

            if (discountRoot) {
                discountRoot.innerHTML = renderDiscount(plan, period);
            }

            card.classList.toggle(
                'tl-public-plans__card--unavailable',
                !!(period && !period.available && (plan.monthly_price || 0) > 0),
            );
        });
    }

    function renderToggle() {
        var toggle = root.querySelector('[data-billing-toggle]');

        if (!toggle) {
            return;
        }

        toggle.innerHTML = '';

        periods.forEach(function (months) {
            var button = document.createElement('button');

            button.type = 'button';
            button.className = 'tl-public-plans__billing-toggle-btn' +
                (selectedMonths === months ? ' tl-public-plans__billing-toggle-btn--active' : '');
            button.setAttribute('role', 'tab');
            button.setAttribute('aria-selected', selectedMonths === months ? 'true' : 'false');
            button.setAttribute('data-billing-months', String(months));
            button.textContent = formatPeriodTab(months);
            button.addEventListener('click', function () {
                selectedMonths = months;
                renderToggle();
                renderCards();
            });
            toggle.appendChild(button);
        });
    }

    renderToggle();
    renderCards();
})();
