import type { ComponentType, ReactNode, SVGProps } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { JsonLd } from '@site/components/head/JsonLd';
import { BUTTON } from '@site/ui/buttons';
import { RichText } from '../RichText';
import { ConnectionMap } from './ConnectionMap';
import { BuildingOffice2Icon, DocumentCheckIcon, ListBulletIcon, ShieldCheckIcon, UserGroupIcon, UserIcon } from './icons';

type IconComponent = ComponentType<SVGProps<SVGSVGElement>>;
type Tone = 'blue' | 'green';

/**
 * The page frame of production's <main class="tl-main tl-about-main"> plus the body element class="tl-about-page">: the site layout owns
 * both elements, so this wrapper carries their classes (about.css scopes everything to them).
 */
export function AboutMain({ children }: { children: ReactNode }) {
  return <div className="tl-main tl-about-main tl-about-page">{children}</div>;
}

function Heading({ id, eyebrow, heading, lead }: { id: string; eyebrow: ReactNode; heading: ReactNode; lead?: ReactNode }) {
  return (
    <div className="tl-about-section-heading">
      <p className="tl-about-eyebrow">{eyebrow}</p>
      <h2 id={id}>{heading}</h2>
      {lead ? <p className="tl-about-section-heading__lead">{lead}</p> : null}
    </div>
  );
}

/** P:about.blade.php:52-121, the light green band with the copy and the connection map. */
export function AboutHero({ homeUrl, contactUrl }: { homeUrl: string; contactUrl: string }) {
  const { t } = useT();

  return (
    <section className="tl-about-hero" aria-labelledby="about-hero-heading">
      <div className="tl-about-container tl-about-hero__grid">
        <div className="tl-about-hero__copy">
          <p className="tl-about-eyebrow"><RichText text={t('marketing.about.eyebrow')} /></p>
          <h1 id="about-hero-heading">{t('marketing.about.hero_heading')}</h1>
          <p className="tl-about-hero__lead"><RichText text={t('marketing.about.hero_lead')} /></p>
          <p className="tl-about-availability">
            <span className="tl-about-availability__dot" aria-hidden="true" />
            {' '}
            {t('marketing.about.availability_copy')}
          </p>
          <div className="tl-about-actions">
            <a href={`${homeUrl}#problem-solution`} className={BUTTON.primary}>{t('marketing.about.cta_explore_platform')}</a>
            <a href={contactUrl} className={BUTTON.secondary}>{t('site.nav.contact')}</a>
          </div>
        </div>

        <ConnectionMap />
      </div>
    </section>
  );
}

/** P:about.blade.php:124-158, six taped sticky notes. */
export function AboutCapabilities() {
  const { t } = useT();

  return (
    <section id="capabilities" className="tl-about-section tl-about-capabilities" aria-labelledby="about-capabilities-heading">
      <div className="tl-about-container">
        <Heading id="about-capabilities-heading" eyebrow={<RichText text={t('marketing.about.capabilities_eyebrow')} />} heading={t('marketing.about.capabilities_heading')} />

        <div className="tl-about-sticky-grid">
          {[1, 2, 3, 4, 5, 6].map((index) => (
            <article key={index} className={`tl-about-sticky tl-about-sticky--${index}`}>
              <h3>{t(`marketing.about.capability_${index}_title`)}</h3>
              <p>{t(`marketing.about.capability_${index}_copy`)}</p>
            </article>
          ))}
        </div>
      </div>
    </section>
  );
}

function Card({ icon: Icon, tone, title, copy }: { icon: IconComponent; tone: Tone; title: string; copy: string }) {
  return (
    <article className="tl-about-card">
      <div className={`tl-about-icon-badge${tone === 'green' ? ' tl-about-icon-badge--green' : ''}`} aria-hidden="true">
        <Icon className="tl-about-icon" width={20} height={20} />
      </div>
      <h3>{title}</h3>
      <p>{copy}</p>
    </article>
  );
}

/** P:about.blade.php:161-195, the tinted band with three privacy cards. */
export function AboutTrust() {
  const { t } = useT();
  const cards: [IconComponent, Tone][] = [
    [ShieldCheckIcon, 'blue'],
    [ListBulletIcon, 'green'],
    [DocumentCheckIcon, 'blue'],
  ];

  return (
    <section className="tl-about-section tl-about-trust" aria-labelledby="about-trust-heading">
      <div className="tl-about-container">
        <Heading id="about-trust-heading" eyebrow={t('marketing.about.trust_eyebrow')} heading={t('marketing.about.trust_heading')} lead={<RichText text={t('marketing.about.trust_lead')} />} />
        <div className="tl-about-card-grid tl-about-card-grid--three tl-about-trust__cards">
          {cards.map(([icon, tone], index) => (
            <Card key={index} icon={icon} tone={tone} title={t(`marketing.about.trust_${index + 1}_title`)} copy={t(`marketing.about.trust_${index + 1}_copy`)} />
          ))}
        </div>
      </div>
    </section>
  );
}

/** P:about.blade.php:198-234, who it is for, plus the availability note. */
export function AboutAudience() {
  const { t } = useT();
  const cards: [IconComponent, Tone][] = [
    [UserIcon, 'blue'],
    [BuildingOffice2Icon, 'green'],
    [UserGroupIcon, 'blue'],
  ];

  return (
    <section className="tl-about-section tl-about-audience" aria-labelledby="about-audience-heading">
      <div className="tl-about-container">
        <Heading id="about-audience-heading" eyebrow={t('marketing.about.audience_eyebrow')} heading={t('marketing.about.audience_heading')} />
        <div className="tl-about-card-grid tl-about-card-grid--three tl-about-audience__cards">
          {cards.map(([icon, tone], index) => (
            <Card key={index} icon={icon} tone={tone} title={t(`marketing.about.audience_${index + 1}_title`)} copy={t(`marketing.about.audience_${index + 1}_copy`)} />
          ))}
        </div>
        <p className="tl-about-audience__note">
          <span>{t('marketing.about.availability_label')}</span>
          {' '}
          {t('marketing.about.availability_note')}
        </p>
      </div>
    </section>
  );
}

/** The four About questions (approved difference): disclosures in production's `.tl-faq` styles, and the same text as FAQPage JSON-LD. */
export function AboutFaq() {
  const { t } = useT();
  const items = [1, 2, 3, 4].map((index) => ({
    question: t(`marketing.about.faq_${index}_question`),
    answer: t(`marketing.about.faq_${index}_answer`),
  }));

  return (
    <>
      <section id="faq" className="tl-about-section tl-about-faq" aria-labelledby="about-faq-heading">
        <div className="tl-about-container">
          <Heading id="about-faq-heading" eyebrow={t('marketing.about.faq_kicker')} heading={t('marketing.about.faq_heading')} />
          <div className="tl-faq">
            {items.map((item) => (
              <details key={item.question} className="tl-faq__item">
                <summary className="tl-faq__question">
                  <span>{item.question}</span>
                  <span className="tl-faq__marker" aria-hidden="true" />
                </summary>
                <div className="tl-faq__answer">
                  <p>{item.answer}</p>
                </div>
              </details>
            ))}
          </div>
        </div>
      </section>
      <JsonLd
        node={{
          '@type': 'FAQPage',
          mainEntity: items.map((item) => ({ '@type': 'Question', name: item.question, acceptedAnswer: { '@type': 'Answer', text: item.answer } })),
        }}
      />
    </>
  );
}

/** P:about.blade.php:262-282, the closing panel with the two-dot connector. */
export function AboutFinal({ homeUrl, contactUrl }: { homeUrl: string; contactUrl: string }) {
  const { t } = useT();

  return (
    <section className="tl-about-section tl-about-final" aria-labelledby="about-final-heading">
      <div className="tl-about-container">
        <div className="tl-about-final__panel">
          <div className="tl-about-final__connector" aria-hidden="true">
            <span />
            <span />
          </div>
          <div className="tl-about-final__copy">
            <p className="tl-about-eyebrow">{t('marketing.about.final_eyebrow')}</p>
            <h2 id="about-final-heading"><RichText text={t('marketing.about.final_heading')} /></h2>
            <p><RichText text={t('marketing.about.final_copy')} /></p>
          </div>
          <div className="tl-about-actions tl-about-final__actions">
            <a href={contactUrl} className={BUTTON.primary}>{t('site.nav.contact')}</a>
            <a href={homeUrl} className={BUTTON.secondary}>{t('site.nav.back_to_home')}</a>
          </div>
        </div>
      </div>
    </section>
  );
}
