import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import {
  ArrowRightIcon,
  BellIcon,
  BellRingIcon,
  CalendarDaysIcon,
  CalendarIcon,
  ChartColumnIcon,
  ChartPieIcon,
  ClipboardListIcon,
  ClockIcon,
  FileTextIcon,
  FolderIcon,
  HeartIcon,
  Icon,
} from '@/components/common/icons';
import { api } from '@/lib/api/client';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import type { PhoneCountryOption } from '@/lib/phone';
import { JsonLd } from '@site/components/head/JsonLd';
import { PlanComparison, type PlanPreview } from '@site/components/PlanComparison';
import { WaitingListForm } from '@site/components/sections/WaitingListForm';
import { RichText } from '../RichText';
import type { HomePlan, HomeProps } from '../schema';
import { CtaLink, Faq, type FaqEntry } from '../ui';
import { useReveal } from '../useReveal';
import { HP_PAD } from './HomeHero';
import { RECORD_DRAWINGS } from './recordDrawings';

type IconComponent = Parameters<typeof Icon>[0]['icon'];

const SECTION = `py-14 max-[960px]:py-11 max-[600px]:py-9 ${HP_PAD}`;

/** `.tl-section__heading`: kicker over a blue h2, revealed on scroll. */
function SectionHeading({ id, kicker, heading }: { id?: string; kicker: ReactNode; heading: string }) {
  const [ref, reveal] = useReveal<HTMLDivElement>();

  return (
    <div ref={ref} className={`mx-auto mb-8 max-w-[42rem] text-center max-[960px]:mb-7 max-[600px]:mb-6 ${reveal}`}>
      <p className="m-0 mb-3 block text-[0.6875rem] font-bold uppercase tracking-[0.1em] text-primary">{kicker}</p>
      <h2 id={id} className="m-0 text-[clamp(1.625rem,3.5vw,2.25rem)] font-semibold leading-[1.2] tracking-[-0.025em] text-primary max-[600px]:text-[clamp(1.375rem,5.5vw,1.75rem)]">
        {heading}
      </h2>
    </div>
  );
}

function Reveal({ children, className = '' }: { children: ReactNode; className?: string }) {
  const [ref, reveal] = useReveal<HTMLDivElement>();

  return (
    <div ref={ref} className={`${className} ${reveal}`}>
      {children}
    </div>
  );
}

/**
 * The waiting-list band and its dialog. The country list for the phone field is fetched the
 * first time the dialog opens (busy on the trigger), so the page itself stays light.
 */
export function WaitingListSection({ waitingList }: Pick<HomeProps, 'waitingList'>) {
  const { t } = useT();
  const [open, setOpen] = useState(false);
  const [options, setOptions] = useState<PhoneCountryOption[] | null>(null);
  const [loading, setLoading] = useState(false);

  const openDialog = async () => {
    if (options === null) {
      setLoading(true);
      try {
        const { data } = await api.get<{ data: PhoneCountryOption[] }>(waitingList.phoneCountriesUrl, { baseURL: '' });
        setOptions(data.data);
      } catch {
        setOptions([]);
      } finally {
        setLoading(false);
      }
    }
    setOpen(true);
  };

  return (
    <section
      id="waiting-list"
      aria-labelledby="tl-waiting-list-heading"
      className="border-y border-foreground/5 bg-linear-to-b from-primary/5 via-background via-42% to-site-accent/5 py-[clamp(2.5rem,6vw,4rem)]"
    >
      <Reveal className="mx-auto max-w-[min(56rem,72rem)] px-[clamp(1.25rem,4vw,2rem)]">
        <article className="flex items-center justify-between gap-6 rounded-3xl border border-foreground/10 bg-background p-[clamp(1.3rem,3vw,2rem)] shadow-elevated-soft max-[960px]:items-stretch max-[600px]:flex-col max-[600px]:gap-4">
          <div className="max-w-[36rem]">
            <p className="m-0 inline-flex items-center gap-2 text-[0.6875rem] font-bold uppercase tracking-[0.1em] text-primary">
              <span aria-hidden="true" className="inline-flex size-6 items-center justify-center rounded-full bg-primary/12">
                <Icon icon={BellRingIcon} size="sm" />
              </span>
              <span>{t('marketing.waitlist.kicker')}</span>
            </p>
            <h2 id="tl-waiting-list-heading" className="mt-[0.35rem] mb-[0.65rem] text-[clamp(1.5rem,3.5vw,2rem)] font-bold tracking-[-0.03em] text-foreground">{t('marketing.waitlist.section_heading')}</h2>
            <p className="m-0 max-w-[36rem] text-base leading-[1.6] text-muted-foreground">{t('marketing.waitlist.launch_copy')}</p>
          </div>
          <div className="flex flex-none flex-col items-start gap-2 max-[600px]:items-stretch">
            <span className="inline-flex items-center gap-1.5 text-label font-semibold text-primary">
              <Icon icon={CalendarDaysIcon} size="sm" />
              {t('marketing.waitlist.launch_chip')}
            </span>
            <Button aria-expanded={open} aria-controls="waiting-list-dialog" busy={loading} busyLabel={t('marketing.waitlist.submitting')} onClick={() => void openDialog()}>
              {t('marketing.waitlist.join_cta')}
            </Button>
          </div>
        </article>
      </Reveal>

      <WaitingListForm open={open} onClose={() => setOpen(false)} action={waitingList.action} limits={waitingList.limits} phoneOptions={options ?? []} />
    </section>
  );
}

/** `#features`: the tinted band around the feature wheel. */
export function FeaturesSection({ children }: { children: ReactNode }) {
  const { t } = useT();

  return (
    <section id="features" aria-labelledby="tl-features-heading" className={`bg-primary/8 ${SECTION}`}>
      <SectionHeading id="tl-features-heading" kicker={t('marketing.features.kicker')} heading={t('marketing.features.heading')} />
      <Reveal>{children}</Reveal>
    </section>
  );
}

const SWAPS: { from: IconComponent; to: IconComponent; problem: string; solution: string }[] = [
  { from: FolderIcon, to: FolderIcon, problem: 'problem_patient_information', solution: 'solution_patient_records' },
  { from: CalendarDaysIcon, to: CalendarIcon, problem: 'problem_manual_appointments', solution: 'solution_clinical_file_appointments' },
  { from: ChartColumnIcon, to: ChartPieIcon, problem: 'problem_progress_tracking', solution: 'solution_progress_tracking' },
  { from: ClipboardListIcon, to: FileTextIcon, problem: 'problem_paperwork', solution: 'solution_notes_reports' },
  { from: BellRingIcon, to: BellIcon, problem: 'problem_followups', solution: 'solution_followups' },
  { from: ClockIcon, to: HeartIcon, problem: 'problem_admin_time', solution: 'solution_chair_side_time' },
];

const TAG = 'hidden w-fit flex-none items-center justify-center rounded-full px-[0.55rem] py-[0.24rem] text-[0.625rem] font-extrabold uppercase leading-none tracking-[0.11em] max-[960px]:inline-flex';

/** `.tl-swap`: six "before" problems paired with what TheraLink does instead. */
export function ProblemSolution() {
  const { t } = useT();
  const before = t('marketing.features.before_label');
  const after = t('marketing.features.with_theralink_label');

  return (
    <section id="problem-solution" aria-labelledby="tl-bridge-heading" className={`bg-background ${SECTION}`}>
      <SectionHeading id="tl-bridge-heading" kicker={<RichText text={t('marketing.features.problem_solution_kicker')} />} heading={t('marketing.features.problem_solution_heading')} />

      <Reveal className="mx-auto max-w-[min(58rem,72rem)]">
        <div aria-hidden="true" className="mb-3 grid grid-cols-[minmax(0,1fr)_2.5rem_minmax(0,1fr)] items-center gap-3 px-1 text-[0.6875rem] font-extrabold uppercase tracking-[0.14em] max-[960px]:hidden">
          <span className="text-destructive/80">{before}</span>
          <span />
          <span className="text-site-accent brightness-75">{after}</span>
        </div>

        <ul className="m-0 list-none border-t border-foreground/10 p-0">
          {SWAPS.map((swap) => (
            <li
              key={swap.problem}
              className="group grid grid-cols-[minmax(0,1fr)_2.5rem_minmax(0,1fr)] items-center gap-3 border-b border-foreground/10 px-1 py-[1.05rem] transition-colors duration-200 hover:bg-linear-to-r hover:from-destructive/3 hover:via-transparent hover:to-site-accent/6 motion-reduce:transition-none max-[960px]:grid-cols-1 max-[960px]:gap-[0.55rem] max-[960px]:py-[1.15rem]"
            >
              <div className="flex min-w-0 items-start gap-3 text-[0.9375rem] font-semibold leading-[1.45] text-foreground/80 max-[960px]:flex-wrap max-[960px]:items-center max-[960px]:gap-x-3 max-[960px]:gap-y-[0.45rem] max-[600px]:text-control">
                <span className={`${TAG} bg-destructive/8 text-destructive`}>{before}</span>
                <span aria-hidden="true" className="inline-flex size-8 flex-none items-center justify-center rounded-[0.625rem] bg-destructive/8 text-destructive">
                  <Icon icon={swap.from} size="sm" />
                </span>
                <span>{t(`marketing.features.${swap.problem}`)}</span>
              </div>
              <span aria-hidden="true" className="inline-flex items-center justify-center text-primary opacity-70 transition duration-200 group-hover:translate-x-0.5 group-hover:opacity-100 max-[960px]:hidden">
                <Icon icon={ArrowRightIcon} size="sm" />
              </span>
              <div className="flex min-w-0 items-start gap-3 text-[0.9375rem] font-semibold leading-[1.45] text-foreground max-[960px]:flex-wrap max-[960px]:items-center max-[960px]:gap-x-3 max-[960px]:gap-y-[0.45rem] max-[960px]:rounded-xl max-[960px]:border max-[960px]:border-site-accent/25 max-[960px]:bg-site-accent/10 max-[960px]:px-[0.8rem] max-[960px]:py-[0.7rem] max-[600px]:text-control">
                <span className={`${TAG} bg-site-accent/15 text-foreground`}>{after}</span>
                <span aria-hidden="true" className="inline-flex size-8 flex-none items-center justify-center rounded-[0.625rem] bg-site-accent/16 text-site-accent brightness-75">
                  <Icon icon={swap.to} size="sm" />
                </span>
                <span>{t(`marketing.features.${swap.solution}`)}</span>
              </div>
            </li>
          ))}
        </ul>
      </Reveal>
    </section>
  );
}

const TESTIMONIALS = [1, 2, 3, 4, 5, 6];

/**
 * `.tl-testimonials`: an endless marquee of the six quotes (rendered twice), at 42 px a second,
 * paused on hover, focus and while off screen. Reduced motion shows one wrapped set instead.
 */
export function Testimonials() {
  const { t } = useT();
  const { dir } = useLocale();
  const rootRef = useRef<HTMLDivElement>(null);
  const trackRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const root = rootRef.current;
    const track = trackRef.current;
    if (root === null || track === null || window.matchMedia('(prefers-reduced-motion: reduce)').matches || typeof track.animate !== 'function') {
      return;
    }

    let animation: Animation | null = null;
    let hovered = false;
    let offscreen = false;

    const sync = () => {
      const cards = Array.from(track.children) as HTMLElement[];
      const half = cards.length / 2;
      const loop = half >= 1 && cards[half] ? Math.abs(cards[half].offsetLeft - cards[0].offsetLeft) : 0;
      if (loop <= 0) {
        return;
      }

      const progress = animation?.currentTime ?? 0;
      animation?.cancel();
      const sign = dir === 'rtl' ? 1 : -1;
      animation = track.animate([{ transform: 'translate3d(0, 0, 0)' }, { transform: `translate3d(${sign * loop}px, 0, 0)` }], {
        duration: (loop / 42) * 1000,
        iterations: Number.POSITIVE_INFINITY,
        easing: 'linear',
      });
      animation.currentTime = progress;
      if (hovered || offscreen) {
        animation.pause();
      }
    };

    const update = () => {
      if (animation === null) {
        return;
      }
      if (hovered || offscreen) {
        animation.pause();
      } else {
        animation.play();
      }
    };

    const frame = window.requestAnimationFrame(sync);
    const resize = typeof ResizeObserver === 'function' ? new ResizeObserver(() => window.requestAnimationFrame(sync)) : null;
    resize?.observe(track);
    void document.fonts?.ready.then(sync, () => undefined);

    const visibility = typeof IntersectionObserver === 'function'
      ? new IntersectionObserver((entries) => {
          offscreen = !entries.some((entry) => entry.isIntersecting);
          update();
        }, { threshold: 0.05 })
      : null;
    visibility?.observe(root);

    const pause = () => {
      hovered = true;
      update();
    };
    const resume = () => {
      hovered = root.matches(':hover') || root.contains(document.activeElement);
      update();
    };
    root.addEventListener('pointerenter', pause);
    root.addEventListener('pointerleave', resume);
    root.addEventListener('focusin', pause);
    root.addEventListener('focusout', resume);

    return () => {
      window.cancelAnimationFrame(frame);
      resize?.disconnect();
      visibility?.disconnect();
      animation?.cancel();
      root.removeEventListener('pointerenter', pause);
      root.removeEventListener('pointerleave', resume);
      root.removeEventListener('focusin', pause);
      root.removeEventListener('focusout', resume);
    };
  }, [dir]);

  return (
    <section id="testimonials" aria-labelledby="tl-testimonials-heading" className={`bg-primary/8 ${SECTION}`}>
      <SectionHeading id="tl-testimonials-heading" kicker={t('marketing.features.testimonials_kicker')} heading={t('marketing.features.testimonials_heading')} />

      <div
        ref={rootRef}
        role="region"
        aria-roledescription="carousel"
        aria-label={t('marketing.features.testimonials_aria_label')}
        className="-mx-[clamp(1.25rem,5vw,4rem)] [--card-w:min(22rem,78vw)] [--gap:1.25rem] max-[600px]:-mx-5 max-[600px]:[--card-w:min(18.5rem,84vw)] max-[600px]:[--gap:1rem] max-[380px]:-mx-4"
      >
        <div className="overflow-hidden [mask-image:linear-gradient(to_right,transparent,var(--foreground)_4%,var(--foreground)_96%,transparent)] motion-reduce:overflow-visible motion-reduce:[mask-image:none] rtl:[mask-image:linear-gradient(to_left,transparent,var(--foreground)_4%,var(--foreground)_96%,transparent)]">
          <div
            ref={trackRef}
            className="flex w-max gap-(--gap) py-1 will-change-transform [direction:ltr] rtl:[direction:rtl] motion-reduce:mx-auto motion-reduce:w-[min(100%,72rem)] motion-reduce:flex-wrap motion-reduce:justify-center motion-reduce:px-[clamp(1.25rem,5vw,4rem)] motion-reduce:will-change-auto"
          >
            {[1, 2].flatMap((set) =>
              TESTIMONIALS.map((index) => (
                <blockquote
                  key={`${set}-${index}`}
                  aria-hidden={set === 2 ? true : undefined}
                  tabIndex={set === 2 ? -1 : undefined}
                  className={`m-0 flex-[0_0_var(--card-w)] rounded-3xl border border-foreground/10 bg-site-surface px-6 pt-6 pb-[1.375rem] text-start shadow-sm max-[600px]:rounded-2xl max-[600px]:px-[1.2rem] max-[600px]:pt-5 max-[600px]:pb-[1.15rem] ${set === 2 ? 'motion-reduce:hidden' : ''}`}
                >
                  <p className="m-0 text-[0.9375rem] leading-[1.7] text-muted-foreground">{t(`marketing.features.testimonial_${index}`)}</p>
                </blockquote>
              )),
            )}
          </div>
        </div>
      </div>
    </section>
  );
}

/** The plan cards for one plan: the same feature list per tier as partials/public-subscription-plans. */
function planPreview(plan: HomePlan, t: (key: string, replace?: Record<string, string | number>) => string): PlanPreview {
  const features: PlanPreview['features'] = [
    plan.contactOnly ? t('marketing.features.plan_capacity_tailored') : t('marketing.features.plan_limits', { patients: plan.maxPatients, count: plan.maxPatients, storage: plan.storage }),
    t('marketing.features.plan_feature_appointments_records'),
    t('marketing.features.plan_feature_cases_sessions'),
    t('marketing.features.plan_feature_progress_reports'),
  ];

  if (plan.tier === 'starter') {
    features.push(t('marketing.features.plan_feature_partial_analytics'), { label: t('marketing.features.plan_feature_whatsapp_reminders'), included: false });
  } else if (plan.tier === 'basic') {
    features.push(t('marketing.features.plan_feature_full_analytics'), t('marketing.features.plan_feature_whatsapp_reminders'));
  }

  return { id: plan.id, name: plan.name, recommended: plan.recommended, contactOnly: plan.contactOnly, periods: plan.periods, features };
}

/** `#plans`: the billing switch and plan cards (hidden when no plan is active). */
export function HomePlans({ plans, contactUrl }: Pick<HomeProps, 'plans'> & { contactUrl: string }) {
  const { t } = useT();

  if (plans.plans.length === 0) {
    return null;
  }

  return (
    <section id="plans" className={`bg-background ${SECTION}`}>
      <SectionHeading kicker={t('marketing.features.plans_kicker')} heading={t('marketing.features.plans_heading')} />
      <Reveal className="mx-auto max-w-[72rem]">
        <PlanComparison periods={plans.periods} plans={plans.plans.map((plan) => planPreview(plan, t))} contactUrl={contactUrl} />
      </Reveal>
    </section>
  );
}

/** `.tl-record`: three stages, each with its static drawing (scattered notes into one record). */
export function ClinicalRecord() {
  const { t } = useT();

  return (
    <section id="clinical-record" aria-labelledby="tl-record-heading" className={`border-b border-foreground/10 bg-background ${SECTION}`}>
      <div className="mx-auto flex w-full max-w-[72rem] flex-col gap-[clamp(2.5rem,5vw,3.5rem)]">
        <header className="mx-auto max-w-[40rem] text-center">
          <h2 id="tl-record-heading" className="m-0 text-balance text-[clamp(1.75rem,4vw,2.5rem)] font-semibold leading-[1.2] tracking-[-0.025em] text-primary">{t('marketing.features.record_heading')}</h2>
          <p className="mx-auto mt-4 mb-0 max-w-[36rem] text-[clamp(0.9375rem,1.4vw,1.0625rem)] leading-[1.7] text-muted-foreground">{t('marketing.features.record_lead')}</p>
        </header>

        <div className="grid grid-cols-1 md:grid-cols-3">
          {RECORD_DRAWINGS.map((drawing, index) => (
            <article
              key={index}
              className="flex min-w-0 flex-col border-t border-foreground/10 pt-10 not-first:mt-10 first:border-t-0 first:pt-0 md:mt-0 md:border-t-0 md:border-s md:px-8 md:pt-0 md:first:border-s-0 md:first:ps-0 md:last:pe-0"
            >
              <p className="m-0 text-xs font-semibold tracking-[0.08em] text-muted-foreground">{t(`marketing.features.record_step_${index + 1}_number`)}</p>
              <h3 className="mt-3 mb-0 text-[1.0625rem] font-semibold leading-[1.35] tracking-[-0.015em] text-foreground">{t(`marketing.features.record_step_${index + 1}_title`)}</h3>
              <p className="mt-2 mb-0 max-w-[20rem] text-[0.9375rem] leading-[1.65] text-muted-foreground">{t(`marketing.features.record_step_${index + 1}_copy`)}</p>
              <div aria-hidden="true" className="mt-8">
                <svg className="block h-40 w-full text-site-accent" viewBox="0 0 320 180" focusable="false">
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

/** The seven home questions, as disclosures and as FAQPage JSON-LD. */
export function HomeFaq() {
  const { t } = useT();
  const items: FaqEntry[] = [1, 2, 3, 4, 5, 6, 7].map((index) => ({
    question: t(`marketing.home.faq_${index}_question`),
    answer: t(`marketing.home.faq_${index}_answer`),
  }));

  return (
    <>
      <section id="faq" aria-labelledby="tl-faq-heading" className={SECTION}>
        <SectionHeading id="tl-faq-heading" kicker={t('marketing.home.faq_kicker')} heading={t('marketing.home.faq_heading')} />
        <Reveal>
          <Faq items={items} />
        </Reveal>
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

/** SoftwareApplication and WebSite blocks (TheraLink is software, not a healthcare provider). */
export function HomeStructuredData({ canonical, siteUrl }: { canonical: string; siteUrl: string }) {
  const { t } = useT();
  const { locale } = useLocale();
  const other = locale === 'ar' ? 'en' : 'ar';

  return (
    <>
      <JsonLd
        node={{
          '@type': 'SoftwareApplication',
          name: t('site.seo.schema_name'),
          url: canonical,
          description: t('site.entity.one_line'),
          applicationCategory: t('site.seo.schema_application_category'),
          operatingSystem: t('site.seo.schema_operating_system'),
          inLanguage: locale,
        }}
      />
      <JsonLd
        node={{
          '@type': 'WebSite',
          name: t('site.entity.name'),
          url: siteUrl,
          inLanguage: [locale, other],
          description: t('site.entity.one_line'),
          publisher: { '@type': 'Organization', name: t('site.seo.organization_name'), url: siteUrl },
        }}
      />
    </>
  );
}

/** `#get-started`: the closing call to action. */
export function HomeClose({ homeUrl, contactUrl }: { homeUrl: string; contactUrl: string }) {
  const { t } = useT();

  return (
    <section id="get-started" aria-labelledby="tl-close-heading" className={`bg-background ${SECTION}`}>
      <div className="mx-auto max-w-[36rem] text-center">
        <h2 id="tl-close-heading" className="m-0 text-balance text-[clamp(1.75rem,4vw,2.35rem)] font-semibold leading-[1.2] tracking-[-0.025em] text-primary">{t('marketing.features.close_heading')}</h2>
        <p className="mx-auto mt-3.5 mb-0 max-w-[32rem] text-[1.025rem] leading-[1.7] text-muted-foreground">{t('marketing.features.close_lead')}</p>
        <div className="mt-6 flex flex-wrap items-center justify-center gap-3 max-[640px]:mx-auto max-[640px]:w-[min(100%,20rem)] max-[640px]:flex-col max-[640px]:items-stretch">
          <CtaLink href={`${homeUrl}#waiting-list`}>{t('marketing.waitlist.join_cta')}</CtaLink>
          <CtaLink href={contactUrl} variant="outline">{t('marketing.features.contact_us')}</CtaLink>
        </div>
      </div>
    </section>
  );
}
