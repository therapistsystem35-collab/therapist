/* Open / close Edit Plan modal */
function openEditPlan() {
    const overlay = document.getElementById('ep-overlay');
    if (!overlay) return;

    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';

    window.setTimeout(() => {
        const first = overlay.querySelector('input, select, textarea');
        if (first) first.focus();
    }, 60);
}

function closeEditPlan() {
    const overlay = document.getElementById('ep-overlay');
    if (!overlay) return;

    overlay.style.display = 'none';
    document.body.style.overflow = '';
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeEditPlan();
});

document.addEventListener('DOMContentLoaded', () => {
    window.addEventListener('open-edit-plan', () => {
        openEditPlan();
    });

    window.addEventListener('close-edit-plan', () => {
        closeEditPlan();
    });
});
