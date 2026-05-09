/**
 * Client-side only: filters plan cards and comparison columns by is_active and billing_cycle.
 * Does not trigger Livewire / server requests. Both filters apply together (AND).
 */
function subscriptionPlansStatusFilterMatches(filter, activeAttr) {
    if (filter === 'all') {
        return true;
    }
    if (filter === 'active') {
        return activeAttr === '1';
    }
    if (filter === 'inactive') {
        return activeAttr === '0';
    }

    return true;
}

function subscriptionPlansBillingFilterMatches(filter, billingAttr) {
    if (filter === 'all') {
        return true;
    }

    const normalized = (billingAttr ?? '').toLowerCase();

    return normalized === filter;
}

function subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, activeAttr, billingAttr) {
    return (
        subscriptionPlansStatusFilterMatches(statusFilter, activeAttr) &&
        subscriptionPlansBillingFilterMatches(billingFilter, billingAttr)
    );
}

function getSubscriptionPlanStatusFilter() {
    const sel = document.getElementById('plan-status-filter');

    return sel ? sel.value : 'all';
}

function getSubscriptionPlanBillingFilter() {
    const activeBtn = document.querySelector(
        '.subscription-plans-page__billing-toggle-btn.subscription-plans-page__billing-toggle-btn--active[data-plan-billing-filter]',
    );

    return activeBtn?.dataset?.planBillingFilter ?? 'all';
}

function applySubscriptionPlanFilters() {
    const statusFilter = getSubscriptionPlanStatusFilter();
    const billingFilter = getSubscriptionPlanBillingFilter();

    document.querySelectorAll('[data-subscription-plan-active][data-subscription-plan-billing-cycle]').forEach((el) => {
        const active = el.getAttribute('data-subscription-plan-active') ?? '';
        const billing = el.getAttribute('data-subscription-plan-billing-cycle') ?? '';
        const show = subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, active, billing);
        el.style.display = show ? '' : 'none';
    });

    const grid = document.getElementById('subscription-plans-cards-grid');
    const emptyFilter = document.getElementById('subscription-plans-filter-empty');
    const cards = grid
        ? grid.querySelectorAll('.subscription-plans-page__plan[data-subscription-plan-active][data-subscription-plan-billing-cycle]')
        : [];

    let anyVisibleCard = false;
    cards.forEach((card) => {
        const active = card.getAttribute('data-subscription-plan-active') ?? '';
        const billing = card.getAttribute('data-subscription-plan-billing-cycle') ?? '';
        if (subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, active, billing)) {
            anyVisibleCard = true;
        }
    });

    if (emptyFilter && grid) {
        const hasCards = cards.length > 0;
        const showEmptyMsg = hasCards && !anyVisibleCard;
        emptyFilter.style.display = showEmptyMsg ? 'block' : 'none';
        grid.style.display = showEmptyMsg ? 'none' : '';
    }

    const comp = document.getElementById('subscription-plans-comparison-section');
    if (comp) {
        const headerCells = comp.querySelectorAll(
            'thead tr th[data-subscription-plan-active][data-subscription-plan-billing-cycle]',
        );
        let anyVisibleCol = false;
        headerCells.forEach((th) => {
            const active = th.getAttribute('data-subscription-plan-active') ?? '';
            const billing = th.getAttribute('data-subscription-plan-billing-cycle') ?? '';
            if (subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, active, billing)) {
                anyVisibleCol = true;
            }
        });
        comp.style.display = anyVisibleCol ? '' : 'none';
    }
}

function bindSubscriptionPlanStatusFilter() {
    const sel = document.getElementById('plan-status-filter');
    if (!sel || sel.dataset.spFilterBound === '1') {
        return;
    }
    sel.dataset.spFilterBound = '1';
    sel.addEventListener('change', applySubscriptionPlanFilters);
}

function bindSubscriptionPlanBillingFilter() {
    const group = document.querySelector('.subscription-plans-page__billing-toggle');
    if (!group || group.dataset.spBillingFilterBound === '1') {
        return;
    }
    group.dataset.spBillingFilterBound = '1';

    group.querySelectorAll('[data-plan-billing-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            group.querySelectorAll('[data-plan-billing-filter]').forEach((b) => {
                b.classList.remove('subscription-plans-page__billing-toggle-btn--active');
                b.setAttribute('aria-pressed', 'false');
            });
            btn.classList.add('subscription-plans-page__billing-toggle-btn--active');
            btn.setAttribute('aria-pressed', 'true');
            applySubscriptionPlanFilters();
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    bindSubscriptionPlanStatusFilter();
    bindSubscriptionPlanBillingFilter();
    applySubscriptionPlanFilters();
});

document.addEventListener('livewire:navigated', () => {
    bindSubscriptionPlanStatusFilter();
    bindSubscriptionPlanBillingFilter();
    applySubscriptionPlanFilters();
});

document.addEventListener('livewire:updated', () => {
    applySubscriptionPlanFilters();
});
