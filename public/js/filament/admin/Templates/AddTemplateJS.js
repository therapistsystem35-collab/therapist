/* Open / close Create Template modal (subscription-plan pattern) */
function openAddTemplate() {
    const overlay = document.getElementById('at-overlay');
    if (!overlay) {
        return;
    }

    if (overlay.classList.contains('plan-modal__overlay--busy')) {
        return;
    }

    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';

    const root = findTemplateLivewireRoot(overlay);
    if (root && window.Livewire) {
        const wireId = root.getAttribute('wire:id');
        const component = window.Livewire.find(wireId);
        if (component) {
            component.call('resetCreateForm');
        }
    }

    window.setTimeout(() => {
        const first = overlay.querySelector('input[type="radio"], input:not([disabled]), select, textarea');
        if (first) {
            first.focus();
        }
        if (typeof window.templateModalSyncOwnerUi === 'function') {
            window.templateModalSyncOwnerUi();
        }
    }, 60);
}

function closeAddTemplate() {
    const overlay = document.getElementById('at-overlay');
    if (!overlay) {
        return;
    }

    if (overlay.classList.contains('plan-modal__overlay--busy')) {
        return;
    }

    overlay.style.display = 'none';
    document.body.style.overflow = '';
}

function findTemplateLivewireRoot(fromEl) {
    let el = fromEl;
    while (el && el !== document.body) {
        if (el.hasAttribute && el.hasAttribute('wire:id')) {
            return el;
        }
        el = el.parentElement;
    }

    return null;
}

document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') {
        return;
    }
    closeAddTemplate();
});

function atBindTriggers() {
    document.querySelectorAll('[data-at-open]').forEach((el) => {
        if (el.dataset.atBound === '1') {
            return;
        }
        el.dataset.atBound = '1';
        el.addEventListener('click', openAddTemplate);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    atBindTriggers();

    window.addEventListener('close-create-template', () => {
        if (typeof window.setTemplateModalBusy === 'function') {
            window.setTemplateModalBusy(false);
        }
        closeAddTemplate();
    });
});

document.addEventListener('livewire:navigated', atBindTriggers);
