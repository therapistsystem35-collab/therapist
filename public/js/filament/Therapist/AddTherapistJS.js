/* Open / close */
function openAddTherapist() {
    const overlay = document.getElementById('at-overlay');
    if (!overlay) return;

    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';

    window.setTimeout(() => {
        const first = overlay.querySelector('input, select');
        if (first) first.focus();
    }, 60);
}

function closeAddTherapist() {
    const overlay = document.getElementById('at-overlay');
    if (!overlay) return;

    overlay.style.display = 'none';
    document.body.style.overflow = '';
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeAddTherapist();
});

/* Password show/hide */
function atTogglePw() {
    const inp = document.getElementById('at-password');
    const ico = document.getElementById('at-pw-icon');
    if (!inp || !ico) return;

    const hide = inp.type === 'password';
    inp.type = hide ? 'text' : 'password';
    ico.innerHTML = hide
        ? '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>'
        : '<path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/>';
}

/* Live price preview — amounts come from enum-backed server map (plan DB id → USD/mo) */
function atPlanPricesById() {
    return window.AT_PLAN_MONTHLY_PRICES_BY_ID && typeof window.AT_PLAN_MONTHLY_PRICES_BY_ID === 'object'
        ? window.AT_PLAN_MONTHLY_PRICES_BY_ID
        : {};
}

function atUpdatePrice() {
    const planEl = document.getElementById('at-plan');
    const durationEl = document.getElementById('at-duration');
    const preview = document.getElementById('at-price-preview');
    const total = document.getElementById('at-price-total');

    if (!planEl || !durationEl || !preview || !total) return;

    const planId = planEl.value;
    const duration = Number.parseInt(durationEl.value, 10);
    const pricePerMo = atPlanPricesById()[planId];

    if (planId && duration && typeof pricePerMo === 'number') {
        const amount = pricePerMo * duration;
        total.textContent = '$' + amount.toLocaleString() + ' total';
        preview.style.display = 'flex';
    } else {
        preview.style.display = 'none';
    }
}

function atBindTriggers() {
    document.querySelectorAll('[data-at-open]').forEach((el) => {
        if (el.dataset.atBound === '1') return;
        el.dataset.atBound = '1';
        el.addEventListener('click', openAddTherapist);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    atBindTriggers();

    const planEl = document.getElementById('at-plan');
    const durationEl = document.getElementById('at-duration');
    if (planEl && durationEl) {
        planEl.addEventListener('change', atUpdatePrice);
        durationEl.addEventListener('change', atUpdatePrice);
    }

    window.addEventListener('close-add-therapist', () => {
        closeAddTherapist();
    });
});

document.addEventListener('livewire:navigated', atBindTriggers);

/* Submit (frontend only - no DB) */
function submitAddTherapist(e) {
    e.preventDefault();

    const btn = document.getElementById('at-submit');
    if (!btn) return;

    btn.disabled = true;
    btn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="animation:atSpin 0.7s linear infinite"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Creating...';

    window.setTimeout(() => {
        closeAddTherapist();

        const form = document.getElementById('at-form');
        if (form) form.reset();

        const preview = document.getElementById('at-price-preview');
        if (preview) preview.style.display = 'none';

        atResetBtn(btn);
    }, 900);
}

function atResetBtn(btn) {
    btn.disabled = false;
    btn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg> Create therapist';
}

/* Field error helper (for when backend is wired later) */
function atShowErrors(errors) {
    document.querySelectorAll('.at-err').forEach(el => el.remove());
    Object.entries(errors).forEach(([field, messages]) => {
        const input = document.querySelector(`[name="${field}"]`);
        if (!input) return;
        input.style.borderColor = '#ef4444';
        const span = document.createElement('span');
        span.className = 'at-err';
        span.style.cssText = 'font-size:0.73rem;color:#ef4444;margin-top:2px;display:block;';
        span.textContent = Array.isArray(messages) ? messages[0] : messages;
        input.closest('div')?.appendChild(span);
    });
}