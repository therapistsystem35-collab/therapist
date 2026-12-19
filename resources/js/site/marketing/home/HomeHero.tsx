import type { ComponentType } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { RichText } from '../RichText';
import { CalendarDaysIcon, ChartBarIcon, ClipboardDocumentListIcon, UserGroupIcon } from './icons';

interface HeroCard {
  slug: string;
  /** The key of the hero copy: marketing.hero.card_<key>_title and _copy. */
  key: string;
  tone: 'blue' | 'green';
  icon?: ComponentType<{ size: number }>;
}

/** P:resources/views/public/home.blade.php:131-165 */
const CARDS: HeroCard[] = [
  { slug: 'appointments', key: 'appointments', tone: 'blue', icon: CalendarDaysIcon },
  { slug: 'whatsapp', key: 'whatsapp', tone: 'green' },
  { slug: 'session-notes', key: 'session_notes', tone: 'blue', icon: ClipboardDocumentListIcon },
  { slug: 'patient-records', key: 'patient_records', tone: 'green', icon: UserGroupIcon },
  { slug: 'progress', key: 'progress', tone: 'blue', icon: ChartBarIcon },
];

/** `x-logo-loader size="lg" overlay`: the logo wiping in, shown over the hero until it is ready. */
function LogoLoader() {
  const { t } = useT();

  return (
    <div className="tl-logo-loader tl-logo-loader--lg tl-logo-loader--overlay" role="status">
      <span className="tl-logo-loader__sr-only">{t('marketing.hero.loading')}</span>
      <div className="tl-logo-loader__frame" aria-hidden="true">
        {/* 264 px WebP (4 KB): 3x the loader's 5.5rem width. The 3509 px PNG (98 KB) competed with the hero photo. */}
        <img className="tl-logo-loader__img tl-logo-loader__img--base" src="/loadingspinner.webp" alt="" width={264} height={187} decoding="async" />
        <img className="tl-logo-loader__img tl-logo-loader__img--reveal" src="/loadingspinner.webp" alt="" width={264} height={187} decoding="async" />
      </div>
    </div>
  );
}

/**
 * `.tl-ph-hero` (P:home.blade.php:171-261): the lifestyle photo with the copy over its left side and five feature cards on a
 * thread. Its motion (the loader, the copy stagger, the media fade, the card entrance, the thread and the float) is CSS on the
 * `hero-*` state classes that enhance/home.ts sets.
 */
export function HomeHero({ contactUrl }: { contactUrl: string }) {
  const { t } = useT();

  return (
    <section className="tl-ph-hero" aria-labelledby="tl-ph-hero-heading">
      <div className="tl-ph-hero__loader" aria-hidden="true">
        <LogoLoader />
      </div>

      <div className="tl-ph-hero__media" aria-hidden="true">
        <img className="tl-ph-hero__bg" src="/Images/homepage.webp" alt="" width={1672} height={941} decoding="async" fetchPriority="high" />
      </div>

      <div className="tl-ph-hero__inner">
        <div className="tl-ph-hero__copy">
          <p className="tl-ph-hero__eyebrow" data-hero-animate>
            <span className="tl-ph-hero__eyebrow-line">{t('marketing.hero.eyebrow_line_1')}</span>{' '}
            <span className="tl-ph-hero__eyebrow-line tl-ph-hero__eyebrow-line--accent">{t('marketing.hero.eyebrow_line_2')}</span>
          </p>

          <h1 id="tl-ph-hero-heading" className="tl-ph-hero__heading" data-hero-animate>
            <span className="tl-ph-hero__heading-line">{t('marketing.hero.heading_line_1')}</span>{' '}
            <span className="tl-ph-hero__heading-line tl-ph-hero__heading-line--accent">{t('marketing.hero.heading_line_2')}</span>
          </h1>

          <p className="tl-ph-hero__support" data-hero-animate>
            <RichText text={t('marketing.hero.support')} />
          </p>

          <div className="tl-ph-hero__actions" data-hero-animate>
            <a href={contactUrl} className="tl-btn tl-ph-hero__cta tl-ph-hero__cta--primary">
              {t('marketing.hero.primary_cta')}
              {' '}
              <span className="tl-btn__arrow" aria-hidden="true">{'→'}</span>
            </a>{' '}
            <a href="#features" className="tl-btn tl-ph-hero__cta tl-ph-hero__cta--ghost">
              {t('marketing.hero.secondary_cta')}
            </a>
          </div>
        </div>

        <div className="tl-ph-hero__scene" aria-hidden="true">
          <div className="tl-ph-hero__visual">
            <div className="tl-ph-hero__mobile-photo">
              <img className="tl-ph-hero__mobile-photo-image" src="/Images/homepage.webp" alt="" width={1672} height={941} decoding="async" />
            </div>

            <svg className="tl-ph-hero__thread" focusable="false" aria-hidden="true">
              <path className="tl-ph-hero__thread-path" />
            </svg>

            {CARDS.map(({ slug, key, tone, icon: Icon }) => (
              <article key={slug} className={`tl-ph-hero__fcard tl-ph-hero__fcard--${slug} tl-ph-hero__fcard--${tone}`}>
                <span className="tl-ph-hero__fcard-icon" aria-hidden="true">
                  {Icon !== undefined ? <Icon size={15} /> : <img className="tl-home-icon tl-ph-hero__brand-icon" src="/Images/icons/whatsapp.svg" alt="" width={15} height={15} />}
                </span>
                <div className="tl-ph-hero__fcard-body">
                  <p className="tl-ph-hero__fcard-title">{t(`marketing.hero.card_${key}_title`)}</p>
                  <p className="tl-ph-hero__fcard-copy">{t(`marketing.hero.card_${key}_copy`)}</p>
                </div>
              </article>
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}
