(function () {
    'use strict';

    const nav = document.querySelector('[data-public-nav]');
    if (!nav || nav.dataset.enhanced === 'true') return;

    const toggle = nav.querySelector('[data-nav-toggle]');
    const menu = nav.querySelector('[data-nav-menu]');
    if (!toggle || !menu) return;

    nav.dataset.enhanced = 'true';
    document.documentElement.classList.add('tl-nav-enhanced');

    var i18n = window.TL_I18N || {};
    var desktopQuery = window.matchMedia('(min-width: 1081px)');

    document.querySelectorAll('[data-locale-toggle]').forEach(function (link) {
        if (location.hash) {
            link.href = link.href.split('#')[0] + location.hash;
        }
    });

    function setOpen(open, restoreFocus) {
        var nextOpen = !!open && !desktopQuery.matches;
        nav.classList.toggle('is-menu-open', nextOpen);
        toggle.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
        toggle.setAttribute('aria-label', nextOpen
            ? (i18n.closeNavigation || 'Close navigation')
            : (i18n.openNavigation || 'Open navigation'));
        menu.hidden = !nextOpen;

        if (!nextOpen && restoreFocus) {
            toggle.focus();
        }
    }

    function onToggle() {
        setOpen(toggle.getAttribute('aria-expanded') !== 'true', false);
    }

    function onDocumentPointerDown(event) {
        if (toggle.getAttribute('aria-expanded') === 'true' && !nav.contains(event.target)) {
            setOpen(false, false);
        }
    }

    function onDocumentKeyDown(event) {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            event.preventDefault();
            setOpen(false, true);
        }
    }

    function onDesktopChange(event) {
        if (event.matches) setOpen(false, false);
    }

    toggle.addEventListener('click', onToggle);
    menu.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            setOpen(false, false);
        });
    });
    document.addEventListener('pointerdown', onDocumentPointerDown);
    document.addEventListener('keydown', onDocumentKeyDown);

    if (typeof desktopQuery.addEventListener === 'function') {
        desktopQuery.addEventListener('change', onDesktopChange);
    } else {
        desktopQuery.addListener(onDesktopChange);
    }

    setOpen(false, false);
})();
