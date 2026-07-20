(function () {
    'use strict';

    const header = document.querySelector('[data-home-header]');
    const menuButton = document.querySelector('[data-menu-button]');
    const navigation = document.querySelector('[data-navigation]');

    if (!header || !menuButton || !navigation) {
        return;
    }

    const desktopQuery = window.matchMedia('(min-width: 901px)');

    function setMenu(open) {
        menuButton.setAttribute('aria-expanded', String(open));
        menuButton.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
        header.classList.toggle('is-menu-open', open);
        document.body.classList.toggle('cc-menu-lock', open && !desktopQuery.matches);
    }

    menuButton.addEventListener('click', function () {
        setMenu(menuButton.getAttribute('aria-expanded') !== 'true');
    });

    navigation.addEventListener('click', function (event) {
        if (event.target.closest('a')) {
            setMenu(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true') {
            setMenu(false);
            menuButton.focus();
        }
    });

    document.addEventListener('click', function (event) {
        if (
            menuButton.getAttribute('aria-expanded') === 'true' &&
            !header.contains(event.target)
        ) {
            setMenu(false);
        }
    });

    function handleViewportChange(event) {
        if (event.matches) {
            setMenu(false);
        }
    }

    if (typeof desktopQuery.addEventListener === 'function') {
        desktopQuery.addEventListener('change', handleViewportChange);
    } else {
        desktopQuery.addListener(handleViewportChange);
    }
})();
