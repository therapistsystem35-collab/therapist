/* ── Edit Therapist Modal — EditTherapistJS.js ── */

const ET_OPEN_CLASS = 'is-open';

function etOverlay() {
    return document.getElementById('et-overlay');
}

function openEditTherapist() {
    const overlay = etOverlay();
    if (!overlay) return;

    overlay.classList.add(ET_OPEN_CLASS);
    document.body.style.overflow = 'hidden';

    setTimeout(() => {
        const first = overlay.querySelector('input, select');
        if (first) first.focus();
    }, 60);
}

function closeEditTherapist() {
    const overlay = etOverlay();
    if (!overlay) return;

    overlay.classList.remove(ET_OPEN_CLASS);
    document.body.style.overflow = '';
}

function etTogglePassword() {
    const input = document.getElementById('et-password');
    const icon = document.getElementById('et-pw-icon');
    if (!input || !icon) return;

    const wasHidden = input.type === 'password';
    input.type = wasHidden ? 'text' : 'password';
    icon.innerHTML = wasHidden
        ? '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>'
        : '<path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/>';
}

function etBindUi() {
    const overlay = etOverlay();
    if (!overlay || overlay.dataset.etBound === '1') return;
    overlay.dataset.etBound = '1';

    overlay.addEventListener('click', (e) => {
        if (e.target === overlay) closeEditTherapist();
    });

    const close = document.getElementById('et-close');
    if (close) close.addEventListener('click', closeEditTherapist);

    const cancel = document.getElementById('et-cancel');
    if (cancel) cancel.addEventListener('click', closeEditTherapist);

    const trigger = document.querySelector('[data-et-open]');
    if (trigger) trigger.addEventListener('click', openEditTherapist);

    const pwToggle = document.getElementById('et-pw-toggle');
    if (pwToggle) pwToggle.addEventListener('click', etTogglePassword);
}

document.addEventListener('DOMContentLoaded', () => {
    etBindUi();

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeEditTherapist();
    });

    window.addEventListener('open-edit-therapist', openEditTherapist);
    window.addEventListener('close-edit-therapist', closeEditTherapist);
});

document.addEventListener('livewire:navigated', etBindUi);
