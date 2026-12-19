import { useT } from '@/lib/i18n/I18nProvider';
import { ArrowUpIcon, EnvelopeIcon, InstagramIcon, PhoneIcon } from '@site/ui/icons';
import type { SiteChrome, SitePage } from '../types';

const PAGES: SitePage[] = ['home', 'about', 'blog', 'policies', 'contact'];

/** Shared footer for the public site and blog. */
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
            <div className="tl-footer__links">
              {PAGES.map((page) => {
                const href = links[page];

                return href ? (
                  <a key={page} href={href} aria-current={current === page ? 'page' : undefined}>
                    {t(`site.footer.${page}`)}
                  </a>
                ) : null;
              })}
              <a href={links.signIn} aria-current={current === 'sign-in' ? 'page' : undefined}>{t('site.footer.sign_in')}</a>
            </div>
          </nav>

          <div className="tl-footer__reach">
            <p className="tl-footer__label">{t('site.footer.reach_label')}</p>
            <ul className="tl-footer__contact">
              <li>
                <a href={`tel:${contact.phoneE164}`}>
                  <PhoneIcon />
                  <span dir="ltr">{contact.phoneDisplay}</span>
                </a>
              </li>
              <li>
                <a href={`mailto:${contact.email}`}>
                  <EnvelopeIcon />
                  <span dir="ltr">{contact.email}</span>
                </a>
              </li>
              <li>
                <a href={contact.instagramUrl} target="_blank" rel="noopener noreferrer">
                  <InstagramIcon />
                  {t('site.footer.instagram')}
                </a>
              </li>
            </ul>
          </div>
        </div>

        <div className="tl-footer__bottom">
          <p className="tl-footer__copy">{t('site.footer.copyright', { year: new Date().getFullYear() })}</p>
          <a className="tl-footer__back" href="#site-top">
            {t('site.footer.back_to_top')}
            <ArrowUpIcon />
          </a>
        </div>
      </div>
    </footer>
  );
}
