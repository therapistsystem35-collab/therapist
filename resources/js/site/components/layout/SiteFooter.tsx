import { useT } from '@/lib/i18n/I18nProvider';
import type { SiteChrome, SitePage } from '../types';

const PAGES: SitePage[] = ['home', 'about', 'blog', 'policies', 'contact'];

/** Site footer (partials/public-footer): brand, explore links, reach us, copyright. Only the blog link carries aria-current, as in production. */
export function SiteFooter({ links, contact, current }: Pick<SiteChrome, 'links' | 'contact' | 'current'>) {
  const { t } = useT();

  return (
    <footer className="tl-footer" aria-label={t('site.footer.site_footer_aria_label')}>
      <div className="tl-footer__inner">
        <div className="tl-footer__top">
          <div className="tl-footer__brand">
            <a className="tl-footer__logo-link" href={links.home}>
              <img className="tl-footer__logo" src="/Images/Logo-dashboards.svg" alt={t('site.nav.logo_alt')} width={1400} height={371} decoding="async" />
            </a>
            <p className="tl-footer__tagline">{t('site.footer.tagline')}</p>
          </div>

          <nav className="tl-footer__nav" aria-label={t('site.footer.nav_aria_label')}>
            <p className="tl-footer__label">{t('site.footer.explore_label')}</p>
            {PAGES.map((page) => {
              const href = links[page];

              return href === undefined || href === null ? null : (
                <a key={page} href={href} aria-current={page === 'blog' && current === 'blog' ? 'page' : undefined}>
                  {t(`site.footer.${page}`)}
                </a>
              );
            })}
            <a href={links.signIn}>{t('site.footer.sign_in')}</a>
          </nav>

          <div className="tl-footer__reach">
            <p className="tl-footer__label">{t('site.footer.reach_label')}</p>
            <ul className="tl-footer__contact">
              <li>
                <a href={`tel:${contact.phoneE164}`}><span dir="ltr">{contact.phoneDisplay}</span></a>
              </li>
              <li>
                <a href={`mailto:${contact.email}`}><span dir="ltr">{contact.email}</span></a>
              </li>
              <li>
                <a href={contact.instagramUrl} target="_blank" rel="noopener noreferrer">{t('site.footer.instagram')}</a>
              </li>
            </ul>
          </div>
        </div>

        <div className="tl-footer__bottom">
          <p className="tl-footer__copy">{t('site.footer.copyright', { year: new Date().getFullYear() })}</p>
        </div>
      </div>
    </footer>
  );
}
