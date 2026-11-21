import type { ComponentType, ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { JsonLd } from '@site/components/head/JsonLd';
import { RichText } from '../RichText';
import { ArrowRightMiniIcon, BellAlertIcon, BellIcon, CalendarDaysIcon, CalendarIcon, ChartBarIcon, ClipboardDocumentListIcon, ClockIcon, DocumentCheckIcon, FolderIcon, FolderOpenIcon, HeartIcon, PresentationChartLineIcon } from './icons';
// Temporarily hidden — keep ClinicScene.tsx and enhance/clinic/* until we re-enable.
// import { ClinicScene } from './ClinicScene';
import { RECORD_DRAWINGS } from './recordDrawings';

type IconComponent = ComponentType<{ size: number }>;

const SWAPS: { from: IconComponent; to: IconComponent; problem: string; solution: string }[] = [
  { from: FolderOpenIcon, to: FolderIcon, problem: 'problem_patient_information', solution: 'solution_patient_records' },
  { from: CalendarDaysIcon, to: CalendarIcon, problem: 'problem_manual_appointments', solution: 'solution_clinical_file_appointments' },
  { from: ChartBarIcon, to: PresentationChartLineIcon, problem: 'problem_progress_tracking', solution: 'solution_progress_tracking' },
  { from: ClipboardDocumentListIcon, to: DocumentCheckIcon, problem: 'problem_paperwork', solution: 'solution_notes_reports' },
  { from: BellAlertIcon, to: BellIcon, problem: 'problem_followups', solution: 'solution_followups' },
  { from: ClockIcon, to: HeartIcon, problem: 'problem_admin_time', solution: 'solution_chair_side_time' },
];

/** `.tl-swap` (P:home.blade.php:460-590): six "before" problems paired with what TheraLink does instead. */
export function ProblemSolution() {
  const { t } = useT();
  const before = t('marketing.features.before_label');
  const after = t('marketing.features.with_theralink_label');

  return (
    <section className="tl-section tl-section--bridge" id="problem-solution" aria-labelledby="tl-bridge-heading">
      <div className="tl-section__heading tl-reveal">
        <p className="tl-kicker"><RichText text={t('marketing.features.problem_solution_kicker')} /></p>
        <h2 id="tl-bridge-heading">{t('marketing.features.problem_solution_heading')}</h2>
      </div>

      <div className="tl-swap" data-reveal>
        <div className="tl-swap__legend" aria-hidden="true">
          <span className="tl-swap__legend-from">{before}</span>
          <span className="tl-swap__legend-gap" />
          <span className="tl-swap__legend-to">{after}</span>
        </div>

        <ul className="tl-swap__list">
          {SWAPS.map(({ from: From, to: To, problem, solution }) => (
            <li key={problem} className="tl-swap__row">
              <div className="tl-swap__from">
                <span className="tl-swap__tag tl-swap__tag--from">{before}</span>
                <span className="tl-swap__icon tl-swap__icon--from" aria-hidden="true"><From size={18} /></span>
                <span>{t(`marketing.features.${problem}`)}</span>
              </div>
              <span className="tl-swap__arrow" aria-hidden="true"><ArrowRightMiniIcon size={16} /></span>
              <div className="tl-swap__to">
                <span className="tl-swap__tag tl-swap__tag--to">{after}</span>
                <span className="tl-swap__icon tl-swap__icon--to" aria-hidden="true"><To size={18} /></span>
                <span>{t(`marketing.features.${solution}`)}</span>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}

const TESTIMONIALS = [1, 2, 3, 4, 5, 6];

/**
 * `.tl-testimonials` (P:home.blade.php:606-634): the six quotes, rendered twice so the marquee can loop.
 * enhance/home.ts starts the animation (`is-animated`) and pauses it off screen.
 */
export function Testimonials() {
  const { t } = useT();

  return (
    <section className="tl-section tl-section--trust" id="testimonials" aria-labelledby="tl-testimonials-heading">
      <div className="tl-section__heading tl-reveal">
        <p className="tl-kicker">{t('marketing.features.testimonials_kicker')}</p>
        <h2 id="tl-testimonials-heading">{t('marketing.features.testimonials_heading')}</h2>
      </div>

      <div className="tl-testimonials" data-testimonials-carousel role="region" aria-roledescription="carousel" aria-label={t('marketing.features.testimonials_aria_label')}>
        <div className="tl-testimonials__viewport">
          <div className="tl-testimonials__track">
            {[1, 2].flatMap((set) =>
              TESTIMONIALS.map((index) => (
                <blockquote key={`${set}-${index}`} className="tl-testimonial-card" aria-hidden={set === 2 ? true : undefined} tabIndex={set === 2 ? -1 : undefined}>
                  <p className="tl-testimonial-card__quote">{t(`marketing.features.testimonial_${index}`)}</p>
                </blockquote>
              )),
            )}
          </div>
        </div>
      </div>
    </section>
  );
}

/** `.tl-record` (P:public/partials/clinical-record.blade.php): three stages, each with its static drawing. */
export function ClinicalRecord() {
  const { t } = useT();

  return (
    <section className="tl-section tl-section--record" id="clinical-record" aria-labelledby="tl-record-heading">
      <div className="tl-record">
        <header className="tl-record__heading">
          <h2 id="tl-record-heading">{t('marketing.features.record_heading')}</h2>
          <p>{t('marketing.features.record_lead')}</p>
        </header>

        <div className="tl-record__stages">
          {RECORD_DRAWINGS.map((drawing, index) => (
            <article key={index} className="tl-record__stage">
              <p className="tl-record__num">{t(`marketing.features.record_step_${index + 1}_number`)}</p>
              <h3>{t(`marketing.features.record_step_${index + 1}_title`)}</h3>
              <p>{t(`marketing.features.record_step_${index + 1}_copy`)}</p>
              <div className="tl-record__art" aria-hidden="true">
                <svg className="tl-record__drawing" viewBox="0 0 320 180" focusable="false">
                  {drawing.lines.map(([x1, y1, x2, y2, opacity], line) => (
                    <line key={`l${line}`} x1={x1} y1={y1} x2={x2} y2={y2} stroke="currentColor" strokeWidth={0.6} opacity={opacity} />
                  ))}
                  {drawing.circles.map(([cx, cy, r, opacity], circle) => (
                    <circle key={`c${circle}`} cx={cx} cy={cy} r={r} fill="currentColor" opacity={opacity} />
                  ))}
                </svg>
              </div>
            </article>
          ))}
        </div>
      </div>
    </section>
  );
}

/** The seven home questions, as disclosures and as FAQPage JSON-LD: the schema reads the same strings as the visible text. */
export function HomeFaq() {
  const { t } = useT();
  const items = [1, 2, 3, 4, 5, 6, 7].map((index) => ({
    question: t(`marketing.home.faq_${index}_question`),
    answer: t(`marketing.home.faq_${index}_answer`),
  }));

  return (
    <>
      <section className="tl-section tl-section--faq" id="faq" aria-labelledby="tl-faq-heading">
        <div className="tl-section__heading tl-reveal">
          <p className="tl-kicker">{t('marketing.home.faq_kicker')}</p>
          <h2 id="tl-faq-heading">{t('marketing.home.faq_heading')}</h2>
        </div>

        <div className="tl-faq tl-reveal">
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

/** `#get-started` (P:public/partials/closing-cta.blade.php): the closing call to action. */
export function HomeClose({ homeUrl, contactUrl }: { homeUrl: string; contactUrl: string }) {
  const { t } = useT();

  return (
    <section className="tl-section tl-section--close" id="get-started" aria-labelledby="tl-close-heading">
      {/* <ClinicScene /> */}
      <div className="tl-close">
        <h2 id="tl-close-heading">{t('marketing.features.close_heading')}</h2>
        <p>{t('marketing.features.close_lead')}</p>
        <div className="tl-close__actions">
          <a href={`${homeUrl}#waiting-list`} className="tl-btn tl-btn--primary">
            {t('marketing.waitlist.join_cta')}
          </a>{' '}
          <a href={contactUrl} className="tl-btn tl-close__secondary">
            {t('marketing.features.contact_us')}
          </a>
        </div>
      </div>
    </section>
  );
}

/** Production's `.tl-ph-main` column: everything on Home after the hero and the waiting list. */
export function HomeMain({ children }: { children: ReactNode }) {
  return <div className="tl-ph-main">{children}</div>;
}
