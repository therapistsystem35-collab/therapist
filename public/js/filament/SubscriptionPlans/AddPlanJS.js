/* Open / close Add Plan modal */
function openAddPlan() {
    const overlay = document.getElementById('ap-overlay');
    if (!overlay) return;

    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';

    window.setTimeout(() => {
        const first = overlay.querySelector('input, select, textarea');
        if (first) first.focus();
    }, 60);
}

function closeAddPlan() {
    const overlay = document.getElementById('ap-overlay');
    if (!overlay) return;

    overlay.style.display = 'none';
    document.body.style.overflow = '';
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeAddPlan();
});

function apBindTriggers() {
    document.querySelectorAll('[data-ap-open]').forEach((el) => {
        if (el.dataset.apBound === '1') return;
        el.dataset.apBound = '1';
        el.addEventListener('click', openAddPlan);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    apBindTriggers();

    window.addEventListener('close-add-plan', () => {
        closeAddPlan();
    });
});

document.addEventListener('livewire:navigated', apBindTriggers);
