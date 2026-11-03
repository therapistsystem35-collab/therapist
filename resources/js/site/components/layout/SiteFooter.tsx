import { useT } from '@/lib/i18n/I18nProvider';
import type { SiteChrome, SitePage } from '../types';

const PAGES: SitePage[] = ['home', 'about', 'blog', 'policies', 'contact'];

const LINK = 'text-control text-site-on-solid/80 hover:text-site-on-solid aria-[current=page]:text-site-on-solid aria-[current=page]:underline';

/** Site footer (partials/public-footer): brand, explore links, reach us, copyright. */
export function SiteFooter({ links, contact, current }: Pick<SiteChrome, 'links' | 'contact' | 'current'>) {
  const { t } = useT();

  return (
    <footer className="mt-section bg-site-navy text-site-on-solid" aria-label={t('site.footer.site_footer_aria_label')}>
      <div className="mx-auto grid w-[min(100%_-_2.5rem,72rem)] gap-10 py-section-sm">
        <div className="grid gap-10 md:grid-cols-3">
          <div className="grid content-start gap-3">
            <a href={links.home} className="w-44">
              <img className="h-auto w-full" src="/Images/Logo-dashboards.svg" alt={t('site.nav.logo_alt')} width={1400} height={371} decoding="async" />
            </a>
            <p className="text-control text-site-on-solid/80">{t('site.footer.tagline')}</p>
          </div>

          <nav className="grid content-start gap-2" aria-label={t('site.footer.nav_aria_label')}>
            <p className="text-label font-semibold uppercase tracking-wide text-site-on-solid/70">{t('site.footer.explore_label')}</p>
            {PAGES.map((page) => {
              const href = links[page];

              return href === undefined || href === null ? null : (
                <a key={page} href={href} className={LINK} aria-current={current === page ? 'page' : undefined}>
                  {t(`site.footer.${page}`)}
                </a>
              );
            })}
            <a href={links.signIn} className={LINK}>{t('site.footer.sign_in')}</a>
          </nav>

          <div className="grid content-start gap-2">
            <p className="text-label font-semibold uppercase tracking-wide text-site-on-solid/70">{t('site.footer.reach_label')}</p>
            <ul className="grid gap-2">
              <li>
                <a href={`tel:${contact.phoneE164}`} className={LINK}><span dir="ltr">{contact.phoneDisplay}</span></a>
              </li>
              <li>
                <a href={`mailto:${contact.email}`} className={LINK}><span dir="ltr">{contact.email}</span></a>
              </li>
              <li>
                <a href={contact.instagramUrl} target="_blank" rel="noopener noreferrer" className={LINK}>{t('site.footer.instagram')}</a>
              </li>
            </ul>
          </div>
        </div>

        <div className="border-t border-site-on-solid/15 pt-6">
          <p className="text-label text-site-on-solid/70">{t('site.footer.copyright', { year: new Date().getFullYear() })}</p>
        </div>
      </div>
    </footer>
  );
}
