import { useT } from '@/lib/i18n/I18nProvider';
import { BUTTON } from '@site/ui/buttons';
import { SiteButton } from '@site/ui/controls';
import type { SiteChrome, SitePage } from '../types';
import { LocaleSwitcher } from './LocaleSwitcher';

const PAGES: SitePage[] = ['home', 'about', 'blog', 'policies', 'contact'];

/**
 * Production's <noscript> style (partials/public-nav.blade.php:109-139): with JS off, the drawer shows below 72rem with its
 * language list open. Only var() here; the values are in spa/styles/site.css. The menu button hides too, because without JS
 * production never shows it (it waits for html.tl-nav-enhanced).
 */
// The drawer and the language list carry no hidden attribute here (the CSS hides them, enhance/nav.ts sets it): Tailwind's
// preflight makes [hidden] display:none !important, which this unlayered style could not override.
const NOSCRIPT_CSS = `@media (max-width: 72rem) {
    .tl-nav { position: relative; flex-wrap: wrap; border-radius: 1.25rem; }
    .tl-nav .tl-nav__links--desktop, .tl-nav .tl-nav__actions, .tl-nav .tl-nav__menu-button { display: none; }
    .tl-nav .tl-nav__mobile-menu { position: relative; inset: auto; display: grid; flex: 0 0 100%; max-height: none; }
    .tl-nav__mobile-menu .tl-nav__locale-menu { position: static; display: grid; margin-top: 0.35rem; box-shadow: none; border: 1px solid color-mix(in srgb, var(--tl-blue) 18%, transparent); }
}`;

function NavLinks({ links, current }: Pick<SiteChrome, 'links' | 'current'>) {
  const { t } = useT();

  return (
    <>
      {PAGES.map((page) => {
        const href = links[page];

        return href === undefined || href === null ? null : (
          <a key={page} href={href} aria-current={current === page ? 'page' : undefined}>
            {t(`site.nav.${page}`)}
          </a>
        );
      })}
    </>
  );
}

/** Site header (partials/public-nav): skip link, logo, page links, language list, Sign in, hamburger and drawer. enhance/nav.ts opens and closes them. */
export function SiteNav({ links, current }: Pick<SiteChrome, 'links' | 'current'>) {
  const { t } = useT();
  const signInCurrent = current === 'sign-in' ? 'page' : undefined;

  return (
    <>
      <a className="tl-skip-link" href="#main-content">
        {t('site.nav.skip_to_content')}
      </a>

      <header className="tl-nav" data-public-nav>
        <a className="tl-nav__logo" href={links.home}>
          <span className="tl-nav__logo-crop">
            <img className="tl-nav__logo-img" src="/Images/Logo-dashboards.webp" alt={t('site.nav.logo_alt')} decoding="async" />
          </span>
        </a>

        <nav className="tl-nav__links tl-nav__links--desktop" aria-label={t('site.nav.primary_aria_label')}>
          <NavLinks links={links} current={current} />
        </nav>

        <div className="tl-nav__actions">
          <LocaleSwitcher urls={links.locales} menuId="tl-nav-locale-menu-desktop" variant="bar" />
          <a href={links.signIn} className={`${BUTTON.nav} tl-nav__signin`} aria-current={signInCurrent}>
            {t('site.nav.sign_in')}
          </a>
        </div>

        <SiteButton
          className="tl-nav__menu-button"
          aria-label={t('site.nav.open_navigation')}
          aria-expanded="false"
          aria-controls="tl-public-mobile-menu"
          data-close-label={t('site.nav.close_navigation')}
          data-nav-toggle
        >
          <span className="tl-nav__menu-icon" aria-hidden="true">
            <span />
            <span />
            <span />
          </span>
        </SiteButton>

        <nav id="tl-public-mobile-menu" className="tl-nav__mobile-menu" aria-label={t('site.nav.mobile_aria_label')} data-nav-menu>
          <NavLinks links={links} current={current} />

          <div className="tl-nav__mobile-locale">
            <LocaleSwitcher urls={links.locales} menuId="tl-nav-locale-menu-mobile" variant="drawer" />
          </div>

          <a href={links.signIn} className={BUTTON.nav} aria-current={signInCurrent}>
            {t('site.nav.sign_in')}
          </a>
        </nav>
      </header>

      <noscript>
        <style dangerouslySetInnerHTML={{ __html: NOSCRIPT_CSS }} />
      </noscript>
    </>
  );
}
