/** Public navigation and language menus, enhanced after the header is rendered. */
export function initNav(): void {
  const nav = document.querySelector<HTMLElement>('[data-public-nav]');
  if (nav === null || nav.dataset.enhanced === 'true') {
    return;
  }

  nav.dataset.enhanced = 'true';
  document.documentElement.classList.add('tl-nav-enhanced');

  const compactQuery = window.matchMedia('(max-width: 72rem)');
  const syncHeight = () => nav.classList.toggle('is-scrolled', window.scrollY > 32);
  syncHeight();
  window.addEventListener('scroll', syncHeight, { passive: true });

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

  const toggle = nav.querySelector<HTMLElement>('[data-nav-toggle]');
  const menu = nav.querySelector<HTMLElement>('[data-nav-menu]');
  if (toggle === null || menu === null) {
    return;
  }

  const openLabel = toggle.getAttribute('aria-label') ?? '';
  const closeLabel = toggle.dataset.closeLabel ?? openLabel;

  function setOpen(open: boolean, restoreFocus: boolean): void {
    const nextOpen = open && compactQuery.matches;
    nav?.classList.toggle('is-menu-open', nextOpen);
    toggle?.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
    toggle?.setAttribute('aria-label', nextOpen ? closeLabel : openLabel);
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
    if (event.key !== 'Escape') {
      return;
    }

    const trigger = nav.querySelector<HTMLElement>('[data-locale-trigger][aria-expanded="true"]');
    if (trigger) {
      closeAllLocaleMenus(null);
      trigger.focus();
    } else if (!menu.hidden) {
      event.preventDefault();
      setOpen(false, true);
    }
  });

  nav.addEventListener('focusout', (event) => {
    if (event.relatedTarget instanceof Node && !nav.contains(event.relatedTarget)) {
      setOpen(false, false);
    }
  });

  compactQuery.addEventListener('change', () => setOpen(false, false));

  setOpen(false, false);
}

initNav();
