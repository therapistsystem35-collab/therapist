/*
 * Site enhancement: the header (vanilla TypeScript, no React). A near-verbatim port of production's
 * public/js/filament/public/public-nav.js against the same data-* hooks and state classes.
 *
 * Production runs this script before window.TL_I18N exists, so the hamburger label is always its English fallback,
 * on Arabic pages too. That is reproduced on purpose: the strings below are the fallbacks, not translations.
 */
const OPEN_LABEL = 'Open navigation';
const CLOSE_LABEL = 'Close navigation';

export function initNav(): void {
  const nav = document.querySelector<HTMLElement>('[data-public-nav]');
  if (nav === null || nav.dataset.enhanced === 'true') {
    return;
  }

  nav.dataset.enhanced = 'true';
  document.documentElement.classList.add('tl-nav-enhanced');

  const desktopQuery = window.matchMedia('(min-width: 1081px)');

  // The locale links keep the section the reader is on (#plans, #faq).
  if (location.hash !== '') {
    nav.querySelectorAll<HTMLAnchorElement>('[data-locale-option]').forEach((link) => {
      link.href = link.href.split('#')[0] + location.hash;
    });
  }

  function setLocaleMenuOpen(switcher: Element, open: boolean): void {
    const trigger = switcher.querySelector<HTMLElement>('[data-locale-trigger]');
    const localeMenu = switcher.querySelector<HTMLElement>('[data-locale-menu]');

    if (trigger === null || localeMenu === null) {
      return;
    }

    switcher.classList.toggle('is-open', open);
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    localeMenu.hidden = !open;
  }

  function closeAllLocaleMenus(exceptSwitcher: Element | null): void {
    nav?.querySelectorAll('[data-locale-switcher]').forEach((switcher) => {
      if (switcher !== exceptSwitcher) {
        setLocaleMenuOpen(switcher, false);
      }
    });
  }

  nav.querySelectorAll('[data-locale-switcher]').forEach((switcher) => {
    const trigger = switcher.querySelector<HTMLElement>('[data-locale-trigger]');
    const localeMenu = switcher.querySelector<HTMLElement>('[data-locale-menu]');

    if (trigger === null || localeMenu === null) {
      return;
    }

    trigger.addEventListener('click', (event) => {
      event.stopPropagation();
      const willOpen = trigger.getAttribute('aria-expanded') !== 'true';
      closeAllLocaleMenus(switcher);
      setLocaleMenuOpen(switcher, willOpen);
    });

    localeMenu.querySelectorAll('[data-locale-option]').forEach((link) => {
      link.addEventListener('click', () => {
        setLocaleMenuOpen(switcher, false);
      });
    });
  });

  document.addEventListener('pointerdown', (event) => {
    if (event.target instanceof Element && event.target.closest('[data-locale-switcher]') !== null) {
      return;
    }

    closeAllLocaleMenus(null);
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeAllLocaleMenus(null);
    }
  });

  const toggle = nav.querySelector<HTMLElement>('[data-nav-toggle]');
  const menu = nav.querySelector<HTMLElement>('[data-nav-menu]');
  if (toggle === null || menu === null) {
    return;
  }

  function setOpen(open: boolean, restoreFocus: boolean): void {
    const nextOpen = open && !desktopQuery.matches;
    nav?.classList.toggle('is-menu-open', nextOpen);
    toggle?.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
    toggle?.setAttribute('aria-label', nextOpen ? CLOSE_LABEL : OPEN_LABEL);
    if (menu !== null) {
      menu.hidden = !nextOpen;
    }

    if (!nextOpen) {
      closeAllLocaleMenus(null);
    }

    if (!nextOpen && restoreFocus) {
      toggle?.focus();
    }
  }

  toggle.addEventListener('click', () => {
    setOpen(toggle.getAttribute('aria-expanded') !== 'true', false);
  });

  menu.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', () => {
      // Keep the drawer open while picking a language; navigation links still close it.
      if (link.hasAttribute('data-locale-option')) {
        return;
      }

      setOpen(false, false);
    });
  });

  document.addEventListener('pointerdown', (event) => {
    if (toggle.getAttribute('aria-expanded') === 'true' && !nav.contains(event.target as Node)) {
      setOpen(false, false);
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
      event.preventDefault();
      setOpen(false, true);
    }
  });

  desktopQuery.addEventListener('change', (event) => {
    if (event.matches) {
      setOpen(false, false);
    }
  });

  setOpen(false, false);
}

initNav();
