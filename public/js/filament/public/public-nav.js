(function () {
    'use strict';

    const nav = document.querySelector('[data-public-nav]');
    if (!nav || nav.dataset.enhanced === 'true') return;

    nav.dataset.enhanced = 'true';
    document.documentElement.classList.add('tl-nav-enhanced');

    var i18n = window.TL_I18N || {};
    var desktopQuery = window.matchMedia('(min-width: 1081px)');

    function appendHashToLocaleLinks() {
        if (!location.hash) {
            return;
        }

        nav.querySelectorAll('[data-locale-option]').forEach(function (link) {
            link.href = link.href.split('#')[0] + location.hash;
        });
    }

    appendHashToLocaleLinks();

    function setLocaleMenuOpen(switcher, open) {
        var trigger = switcher.querySelector('[data-locale-trigger]');
        var localeMenu = switcher.querySelector('[data-locale-menu]');

        if (!trigger || !localeMenu) {
            return;
        }

        var nextOpen = !!open;
        switcher.classList.toggle('is-open', nextOpen);
        trigger.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
        localeMenu.hidden = !nextOpen;
    }

    function closeAllLocaleMenus(exceptSwitcher) {
        nav.querySelectorAll('[data-locale-switcher]').forEach(function (switcher) {
            if (switcher !== exceptSwitcher) {
                setLocaleMenuOpen(switcher, false);
            }
        });
    }

    nav.querySelectorAll('[data-locale-switcher]').forEach(function (switcher) {
        var trigger = switcher.querySelector('[data-locale-trigger]');
        var localeMenu = switcher.querySelector('[data-locale-menu]');

        if (!trigger || !localeMenu) {
            return;
        }

        trigger.addEventListener('click', function (event) {
            event.stopPropagation();
            var willOpen = trigger.getAttribute('aria-expanded') !== 'true';
            closeAllLocaleMenus(switcher);
            setLocaleMenuOpen(switcher, willOpen);
        });

        localeMenu.querySelectorAll('[data-locale-option]').forEach(function (link) {
            link.addEventListener('click', function () {
                setLocaleMenuOpen(switcher, false);
            });
        });
    });

    document.addEventListener('pointerdown', function (event) {
        if (event.target instanceof Element && event.target.closest('[data-locale-switcher]')) {
            return;
        }

        closeAllLocaleMenus(null);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeAllLocaleMenus(null);
        }
    });

    const toggle = nav.querySelector('[data-nav-toggle]');
    const menu = nav.querySelector('[data-nav-menu]');
    if (!toggle || !menu) {
        return;
    }

    function setOpen(open, restoreFocus) {
        var nextOpen = !!open && !desktopQuery.matches;
        nav.classList.toggle('is-menu-open', nextOpen);
        toggle.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
        toggle.setAttribute('aria-label', nextOpen
            ? (i18n.closeNavigation || 'Close navigation')
            : (i18n.openNavigation || 'Open navigation'));
        menu.hidden = !nextOpen;

        if (!nextOpen) {
            closeAllLocaleMenus(null);
        }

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
        if (event.matches) {
            setOpen(false, false);
        }
    }

    toggle.addEventListener('click', onToggle);
    menu.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            // Keep the drawer open while picking a language; navigation links still close it.
            if (link.hasAttribute('data-locale-option')) {
                return;
            }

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
