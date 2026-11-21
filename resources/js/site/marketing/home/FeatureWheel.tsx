import type { ComponentType } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { SiteButton } from '@site/ui/controls';
import { BanknotesIcon, BellAlertIcon, CalendarDaysIcon, ChartBarIcon, ClipboardDocumentListIcon, DocumentTextIcon, HeartIcon, UserGroupIcon } from './icons';

interface Feature {
  slug: string;
  /** The key of the feature copy: marketing.features.<key>_title and _copy. */
  key: string;
  icon: ComponentType<{ size: number }>;
  image: string;
}

/** P:resources/views/public/home.blade.php:290-348 */
const FEATURES: Feature[] = [
  { slug: 'patients', key: 'patient_records', icon: UserGroupIcon, image: 'patient records.webp' },
  { slug: 'appointments', key: 'appointment_calendar', icon: CalendarDaysIcon, image: 'appointment.webp' },
  { slug: 'cases-sessions', key: 'cases_sessions', icon: ClipboardDocumentListIcon, image: 'cases and sessions.webp' },
  { slug: 'exercises', key: 'exercise_library', icon: HeartIcon, image: 'exercises.webp' },
  { slug: 'templates', key: 'clinical_templates', icon: DocumentTextIcon, image: 'patient-file.webp' },
  { slug: 'reminders', key: 'whatsapp_reminders', icon: BellAlertIcon, image: 'whatsapp.webp' },
  { slug: 'analytics', key: 'practice_analytics', icon: ChartBarIcon, image: 'analysis.webp' },
  { slug: 'income', key: 'income_tracking', icon: BanknotesIcon, image: 'income.webp' },
];

/**
 * `.tl-feature-showcase` (P:home.blade.php:350-454): the eight-spoke wheel and its preview panels. The first panel is the
 * one shown; enhance/home.ts positions the spokes, spins the disc and swaps the panel (click, drag, Spin, arrow keys).
 */
export function FeatureWheel() {
  const { t } = useT();
  const title = (feature: Feature): string => t(`marketing.features.${feature.key}_title`);
  const copy = (feature: Feature): string => t(`marketing.features.${feature.key}_copy`);

  return (
    <section className="tl-section tl-section--features" id="features" aria-labelledby="tl-features-heading">
      <div className="tl-section__heading tl-reveal">
        <p className="tl-kicker">{t('marketing.features.kicker')}</p>
        <h2 id="tl-features-heading">{t('marketing.features.heading')}</h2>
      </div>

      <div className="tl-feature-showcase" data-feature-showcase data-feature-count={FEATURES.length} data-reveal>
        <div className="tl-wheel" aria-label={t('marketing.features.spinner_aria_label')}>
          <span className="tl-wheel__pointer" aria-hidden="true" />

          <div className="tl-wheel__viewport" data-wheel-viewport>
            <div className="tl-wheel__disc" data-wheel-disc aria-hidden="true">
              <span className="tl-wheel__ring" />
              <span className="tl-wheel__ring tl-wheel__ring--inner" />
            </div>

            <div className="tl-wheel__hub">
              <SiteButton className="tl-wheel__spin" data-wheel-spin aria-label={t('marketing.features.spin_aria_label')}>
                <span className="tl-wheel__spin-kicker">{t('marketing.features.spin_label')}</span>
                <span className="tl-wheel__spin-title" data-wheel-hub-title>{title(FEATURES[0])}</span>
              </SiteButton>
            </div>

            {FEATURES.map((feature, index) => {
              const Icon = feature.icon;

              return (
                <SiteButton
                  key={feature.slug}
                  className={`tl-wheel__item${index === 0 ? ' is-active' : ''}`}
                  role="option"
                  id={`tl-feature-tab-${feature.slug}`}
                  aria-selected={index === 0}
                  aria-controls={`tl-feature-panel-${feature.slug}`}
                  data-feature-tab
                  data-feature-index={index}
                >
                  <span className="tl-wheel__item-icon" aria-hidden="true">
                    <Icon size={18} />
                  </span>
                  <span className="tl-wheel__item-label">{title(feature)}</span>
                </SiteButton>
              );
            })}
          </div>

          <div className="tl-wheel__mobile-caption" data-feature-mobile-caption>
            <p className="tl-wheel__mobile-caption-kicker">{t('marketing.features.selected_feature_kicker')}</p>
            <h3 className="tl-wheel__mobile-caption-title" data-feature-mobile-title>{title(FEATURES[0])}</h3>
            <p className="tl-wheel__mobile-caption-copy" data-feature-mobile-copy>{copy(FEATURES[0])}</p>
          </div>

          <p className="tl-wheel__hint">{t('marketing.features.wheel_hint')}</p>
        </div>

        <div className="tl-feature-showcase__stage" aria-live="polite">
          {FEATURES.map((feature, index) => (
            <div
              key={feature.slug}
              className={`tl-feature-showcase__panel${index === 0 ? ' is-active' : ''}`}
              id={`tl-feature-panel-${feature.slug}`}
              hidden={index !== 0}
              data-feature-panel
              data-feature-index={index}
              data-feature-slug={feature.slug}
              data-feature-title={title(feature)}
              data-feature-copy={copy(feature)}
            >
              <figure className="tl-feature-showcase__media is-loading" data-feature-media>
                <span className="tl-feature-showcase__skeleton" aria-hidden="true" />
                <img
                  className="tl-feature-showcase__img"
                  src={`/Images/spin-images/${feature.image}`}
                  alt={t('marketing.features.screenshot_alt', { title: title(feature) })}
                  width={895}
                  height={560}
                  loading={index === 0 ? 'eager' : 'lazy'}
                  decoding="async"
                  data-feature-image
                />
              </figure>
              <div className="tl-feature-showcase__caption">
                <h3 className="tl-feature-showcase__caption-title">{title(feature)}</h3>
                <p className="tl-feature-showcase__caption-copy">{copy(feature)}</p>
              </div>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}
