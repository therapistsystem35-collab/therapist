/**
 * Client-side only: filters plan cards and comparison columns.
 * Does not trigger Livewire / server requests.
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

function subscriptionPlansBillingFilterMatches(filter, periodsAttr) {
    if (filter === 'all') {
        return true;
    }

    const periods = (periodsAttr ?? '').split(',').filter(Boolean);

    return periods.includes(filter);
}

function subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, activeAttr, periodsAttr) {
    return subscriptionPlansStatusFilterMatches(statusFilter, activeAttr)
        && subscriptionPlansBillingFilterMatches(billingFilter, periodsAttr);
}

function getSubscriptionPlanStatusFilter() {
    const sel = document.getElementById('plan-status-filter');

    return sel ? sel.value : 'all';
}

function getSubscriptionPlanBillingFilter() {
    const sel = document.getElementById('plan-billing-filter');

    return sel ? sel.value : 'all';
}

function applySubscriptionPlanFilters() {
    const statusFilter = getSubscriptionPlanStatusFilter();
    const billingFilter = getSubscriptionPlanBillingFilter();

    document.querySelectorAll('[data-subscription-plan-active]').forEach((el) => {
        const active = el.getAttribute('data-subscription-plan-active') ?? '';
        const periods = el.getAttribute('data-subscription-plan-periods') ?? '';
        const show = subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, active, periods);
        el.style.display = show ? '' : 'none';
    });

    const grid = document.getElementById('subscription-plans-cards-grid');
    const emptyFilter = document.getElementById('subscription-plans-filter-empty');
    const cards = grid
        ? grid.querySelectorAll('.subscription-plans-page__plan[data-subscription-plan-active]')
        : [];

    let anyVisibleCard = false;
    cards.forEach((card) => {
        const active = card.getAttribute('data-subscription-plan-active') ?? '';
        const periods = card.getAttribute('data-subscription-plan-periods') ?? '';
        if (subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, active, periods)) {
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
            'thead tr th[data-subscription-plan-active]',
        );
        let anyVisibleCol = false;
        headerCells.forEach((th) => {
            const active = th.getAttribute('data-subscription-plan-active') ?? '';
            const periods = th.getAttribute('data-subscription-plan-periods') ?? '';
            if (subscriptionPlansRowMatchesFilters(statusFilter, billingFilter, active, periods)) {
                anyVisibleCol = true;
            }
        });
        comp.style.display = anyVisibleCol ? '' : 'none';
    }
}

function bindSubscriptionPlanFilterSelect(id) {
    const sel = document.getElementById(id);
    if (!sel || sel.dataset.spFilterBound === '1') {
        return;
    }
    sel.dataset.spFilterBound = '1';
    sel.addEventListener('change', applySubscriptionPlanFilters);
}

function bindSubscriptionPlanFilters() {
    bindSubscriptionPlanFilterSelect('plan-status-filter');
    bindSubscriptionPlanFilterSelect('plan-billing-filter');
}

document.addEventListener('DOMContentLoaded', () => {
    bindSubscriptionPlanFilters();
    applySubscriptionPlanFilters();
});

document.addEventListener('livewire:navigated', () => {
    bindSubscriptionPlanFilters();
    applySubscriptionPlanFilters();
});

document.addEventListener('livewire:updated', () => {
    applySubscriptionPlanFilters();
});
