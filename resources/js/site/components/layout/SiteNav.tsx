import { useEffect, useRef, useState } from 'react';
import { Button, ButtonLink } from '@/components/common/Button';
import { Icon, MenuIcon, XIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import type { SiteChrome, SitePage } from '../types';
import { LocaleSwitcher } from './LocaleSwitcher';

const PAGES: SitePage[] = ['home', 'about', 'blog', 'policies', 'contact'];

function NavLinks({ links, current, onNavigate }: Pick<SiteChrome, 'links' | 'current'> & { onNavigate?: () => void }) {
  const { t } = useT();

  return (
    <>
      {PAGES.map((page) => {
        const href = links[page];
        if (href === undefined || href === null) {
          return null;
        }

        return (
          <a
            key={page}
            href={href}
            aria-current={current === page ? 'page' : undefined}
            onClick={onNavigate}
            className="rounded-md px-3 py-2 text-sm font-medium text-foreground hover:bg-accent aria-[current=page]:text-primary"
          >
            {t(`site.nav.${page}`)}
          </a>
        );
      })}
    </>
  );
}

/** Site header (partials/public-nav): skip link, logo, page links, language menu, sign in, mobile menu. */
export function SiteNav({ links, current }: Pick<SiteChrome, 'links' | 'current'>) {
  const { t } = useT();
  const [open, setOpen] = useState(false);
  const headerRef = useRef<HTMLElement>(null);

  // The mobile menu closes on Escape, a click outside the header, or growing to the desktop nav.
  useEffect(() => {
    if (!open) {
      return undefined;
    }
    const close = () => setOpen(false);
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        close();
      }
    };
    const onPointer = (event: PointerEvent) => {
      const target = event.target as Element;
      // The language menu is portaled out of the header.
      if (!headerRef.current?.contains(target) && target.closest?.('[role="menu"]') == null) {
        close();
      }
    };
    const desktop = window.matchMedia('(min-width: 64rem)');
    const onResize = () => {
      if (desktop.matches) {
        close();
      }
    };
    document.addEventListener('keydown', onKey);
    document.addEventListener('pointerdown', onPointer);
    desktop.addEventListener('change', onResize);

    return () => {
      document.removeEventListener('keydown', onKey);
      document.removeEventListener('pointerdown', onPointer);
      desktop.removeEventListener('change', onResize);
    };
  }, [open]);

  return (
    <>
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-background focus:px-4 focus:py-2 focus:shadow-overlay"
      >
        {t('site.nav.skip_to_content')}
      </a>

      <header ref={headerRef} className="fixed inset-x-0 top-3 z-40 mx-auto flex w-[min(100%_-_1.5rem,72rem)] items-center gap-3 rounded-xl border border-border bg-background/95 px-4 py-2 shadow-elevated-soft backdrop-blur lg:grid lg:grid-cols-[1fr_auto_1fr]" data-public-nav>
        <a href={links.home} className="flex h-9 w-36 items-center overflow-hidden">
          <img className="block h-8 w-auto max-w-none origin-left scale-[2.1] rtl:origin-right" src="/Images/Logo-dashboards.webp" alt={t('site.nav.logo_alt')} decoding="async" />
        </a>

        <nav className="hidden items-center justify-center gap-1 lg:flex" aria-label={t('site.nav.primary_aria_label')}>
          <NavLinks links={links} current={current} />
        </nav>

        <div className="hidden items-center justify-end gap-2 lg:flex">
          <LocaleSwitcher urls={links.locales} />
          <ButtonLink to={links.signIn} size="sm" aria-current={current === 'sign-in' ? 'page' : undefined}>
            {t('site.nav.sign_in')}
          </ButtonLink>
        </div>

        <div className="ms-auto lg:hidden">
          <Button
            variant="ghost"
            iconOnly
            aria-expanded={open}
            aria-controls="site-mobile-menu"
            icon={<Icon icon={open ? XIcon : MenuIcon} />}
            onClick={() => setOpen((value) => !value)}
          >
            {open ? t('site.nav.close_navigation') : t('site.nav.open_navigation')}
          </Button>
        </div>

        <nav
          id="site-mobile-menu"
          aria-label={t('site.nav.mobile_aria_label')}
          hidden={!open}
          className="absolute inset-x-0 top-full mt-2 grid gap-1 rounded-xl border border-border bg-background p-3 shadow-elevated-soft lg:hidden"
        >
          <NavLinks links={links} current={current} onNavigate={() => setOpen(false)} />
          <div className="flex items-center justify-between gap-2 border-t border-border pt-2">
            <LocaleSwitcher urls={links.locales} />
            <ButtonLink to={links.signIn} size="sm" aria-current={current === 'sign-in' ? 'page' : undefined}>
              {t('site.nav.sign_in')}
            </ButtonLink>
          </div>
        </nav>
      </header>
    </>
  );
}
