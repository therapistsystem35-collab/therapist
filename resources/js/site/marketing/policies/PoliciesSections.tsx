import { Fragment, type ComponentType, type ReactNode, type SVGProps } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { JsonLd } from '@site/components/head/JsonLd';
import { BUTTON } from '@site/ui/buttons';
import { RichText } from '../RichText';
import { ArrowDownTrayIcon, BuildingOffice2Icon, ClipboardDocumentCheckIcon, CircleStackIcon, EnvelopeIcon, FolderIcon, LockClosedIcon, Squares2x2Icon, UserCircleIcon } from './icons';

type IconComponent = ComponentType<SVGProps<SVGSVGElement>>;
type Tone = 'blue' | 'green';

/**
 * The page frame of production's <main class="tl-main tl-policies-main"> plus the body element class="tl-policies-page">: the site layout owns
 * both elements, so this wrapper carries their classes (policies.css scopes everything to them).
 */
export function PoliciesMain({ children }: { children: ReactNode }) {
  return <div className="tl-main tl-policies-main tl-policies-page tl-support-background">{children}</div>;
}

/** Splits a line on `:name` placeholders and puts an element in each one. */
function withPlaceholders(line: string, nodes: Record<string, ReactNode>): ReactNode {
  return line.split(/:([a-z_]+)/).map((part, index) => <Fragment key={index}>{index % 2 === 1 ? (nodes[part] ?? `:${part}`) : <RichText text={part} />}</Fragment>);
}

function GlanceCard({ icon: Icon, tone, title, children }: { icon: IconComponent; tone: Tone; title: string; children: ReactNode }) {
  return (
    <article className="tl-policy-glance-card">
      <div className={`tl-policy-icon-badge${tone === 'green' ? ' tl-policy-icon-badge--green' : ''}`} aria-hidden="true">
        <Icon className="tl-policies-icon" width={20} height={20} />
      </div>
      <h3>{title}</h3>
      <p>{children}</p>
    </article>
  );
}

/** Overview, links to the detailed sections and four summary cards. */
export function PoliciesGlance({ contactUrl, email }: { contactUrl: string; email: string }) {
  const { t } = useT();
  const updated = t('marketing.policies.last_updated_date');
  const accessCopy = withPlaceholders(t('marketing.policies.glance_4_copy'), {
    email: <a href={`mailto:${email}`}><span dir="ltr">{email}</span></a>,
    link: <a href={contactUrl}>{t('marketing.policies.glance_4_contact_form_link')}</a>,
  });

  return (
    <div className="tl-policies-band--glance">
      <div className="tl-policies-container">
        <header className="tl-policies-intro">
          <div>
            <h1 id="policies-title">{t('marketing.policies.page_title')}</h1>
            <p className="tl-policy-glance__lead"><RichText text={t('marketing.policies.glance_lead')} /></p>
            <p className="tl-policies-updated">
              {t('marketing.policies.last_updated_label')} <time dateTime={updated} dir="ltr">{updated}</time>
            </p>
            <nav className="tl-policies-links" aria-labelledby="policies-title">
              <a href="#security-and-privacy">{t('marketing.policies.protection_link')}</a>
              <a href="#common-questions">{t('marketing.policies.questions_link')}</a>
              <a href="#commitments">{t('marketing.policies.wont_do_heading')}</a>
            </nav>
          </div>
          <img src="/Images/policies-records.webp" width={912} height={456} alt="" decoding="async" />
        </header>
        <section aria-labelledby="policy-glance-title">
          <h2 id="policy-glance-title">{t('marketing.policies.glance_heading')}</h2>
          <div className="tl-policy-glance__grid">
            <GlanceCard icon={CircleStackIcon} tone="blue" title={t('marketing.policies.glance_1_title')}>{t('marketing.policies.glance_1_copy')}</GlanceCard>
            <GlanceCard icon={LockClosedIcon} tone="green" title={t('marketing.policies.glance_2_title')}>{t('marketing.policies.glance_2_copy')}</GlanceCard>
            <GlanceCard icon={BuildingOffice2Icon} tone="blue" title={t('marketing.policies.glance_3_title')}><RichText text={t('marketing.policies.glance_3_copy')} /></GlanceCard>
            <GlanceCard icon={EnvelopeIcon} tone="green" title={t('marketing.policies.glance_4_title')}>{accessCopy}</GlanceCard>
          </div>
        </section>
      </div>
    </div>
  );
}

function SubHeading({ id, children }: { id: string; children: ReactNode }) {
  return (
    <div id={id} className="tl-policy-section-heading">
      <h3>{children}</h3>
    </div>
  );
}

const PROTECTIONS: [IconComponent, Tone][] = [
  [Squares2x2Icon, 'blue'],
  [LockClosedIcon, 'green'],
  [ClipboardDocumentCheckIcon, 'blue'],
  [FolderIcon, 'green'],
  [UserCircleIcon, 'blue'],
  [ArrowDownTrayIcon, 'green'],
];

/** P:policies.blade.php:106-250, security and privacy: what protects the data, common scenarios (FAQPage), what TheraLink won't do. */
export function PoliciesLegal() {
  const { t } = useT();
  const scenarios = [1, 2, 3, 4].map((index) => ({
    question: t(`marketing.policies.faq_${index}_question`),
    answer: t(`marketing.policies.faq_${index}_answer`),
  }));

  return (
    <section id="privacy" className="tl-policies-band tl-policies-band--legal" aria-labelledby="security-privacy-title">
      <div className="tl-policies-container">
        <div className="tl-policy-glance__heading">
          <h2 id="security-privacy-title">{t('marketing.policies.security_heading')}</h2>
          <p className="tl-policy-glance__lead">{t('marketing.policies.security_lead')}</p>
        </div>

        <div className="tl-legal-section">
          <SubHeading id="security-and-privacy">{t('marketing.policies.protection_heading')}</SubHeading>
          <div className="tl-protection-list" aria-label={t('marketing.policies.protection_list_aria_label')}>
            {PROTECTIONS.map(([Icon, tone], index) => (
              <article key={index} className="tl-protection-item">
                <div className={`tl-protection-item__icon${tone === 'green' ? ' tl-protection-item__icon--green' : ''}`} aria-hidden="true">
                  <Icon className="tl-policies-icon" width={20} height={20} />
                </div>
                <div className="tl-protection-item__copy">
                  <h4>{t(`marketing.policies.protection_${index + 1}_title`)}</h4>
                  <p>{t(`marketing.policies.protection_${index + 1}_copy`)}</p>
                </div>
              </article>
            ))}
          </div>

          <SubHeading id="common-questions">{t('marketing.policies.scenarios_heading')}</SubHeading>
          <JsonLd
            node={{
              '@type': 'FAQPage',
              mainEntity: scenarios.map((item) => ({ '@type': 'Question', name: item.question, acceptedAnswer: { '@type': 'Answer', text: item.answer.replace(/<[^>]+>/g, '') } })),
            }}
          />
          <div className="tl-scenario-accordion" aria-label={t('marketing.policies.scenarios_aria_label')}>
            {scenarios.map((item) => (
              <details key={item.question} className="tl-scenario-disclosure">
                <summary>{item.question}</summary>
                <p><RichText text={item.answer} /></p>
              </details>
            ))}
          </div>

          <SubHeading id="commitments">{t('marketing.policies.wont_do_heading')}</SubHeading>
          <ul className="tl-policy-checklist">
            {[1, 2, 3, 4].map((index) => (
              <li key={index}>{t(`marketing.policies.wont_do_${index}`)}</li>
            ))}
          </ul>
        </div>
      </div>
    </section>
  );
}

/** P:policies.blade.php:252-266, the closing contact card. */
export function PoliciesContact({ contactUrl, homeUrl }: { contactUrl: string; homeUrl: string }) {
  const { t } = useT();

  return (
    <section className="tl-policies-band tl-policies-band--contact" aria-labelledby="policies-contact-title">
      <div className="tl-policies-container">
        <div className="tl-policies-contact">
          <div>
            <p className="tl-policies-eyebrow">{t('marketing.policies.contact_eyebrow')}</p>
            <h2 id="policies-contact-title">{t('marketing.policies.contact_heading')}</h2>
            <p><RichText text={t('marketing.policies.contact_copy')} /></p>
          </div>
          <div className="tl-policies-contact__actions">
            <a href={contactUrl} className={BUTTON.primary}>{t('site.nav.contact')}</a>
            <a href={homeUrl} className={BUTTON.secondary}>{t('site.nav.back_to_home')}</a>
          </div>
        </div>
      </div>
    </section>
  );
}
