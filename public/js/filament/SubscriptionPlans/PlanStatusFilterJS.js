/**
 * Client-side only: filters plan cards and comparison columns by is_active.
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

function subscriptionPlansRowMatchesFilters(statusFilter, activeAttr) {
    return subscriptionPlansStatusFilterMatches(statusFilter, activeAttr);
}

function getSubscriptionPlanStatusFilter() {
    const sel = document.getElementById('plan-status-filter');

    return sel ? sel.value : 'all';
}

function applySubscriptionPlanFilters() {
    const statusFilter = getSubscriptionPlanStatusFilter();

    document.querySelectorAll('[data-subscription-plan-active]').forEach((el) => {
        const active = el.getAttribute('data-subscription-plan-active') ?? '';
        const show = subscriptionPlansRowMatchesFilters(statusFilter, active);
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
        if (subscriptionPlansRowMatchesFilters(statusFilter, active)) {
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
            if (subscriptionPlansRowMatchesFilters(statusFilter, active)) {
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

document.addEventListener('DOMContentLoaded', () => {
    bindSubscriptionPlanStatusFilter();
    applySubscriptionPlanFilters();
});

document.addEventListener('livewire:navigated', () => {
    bindSubscriptionPlanStatusFilter();
    applySubscriptionPlanFilters();
});

document.addEventListener('livewire:updated', () => {
    applySubscriptionPlanFilters();
});
