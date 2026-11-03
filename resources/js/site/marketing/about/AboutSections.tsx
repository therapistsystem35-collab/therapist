import type { ReactNode } from 'react';
import { Building2Icon, CircleCheckIcon, CircleUserIcon, Icon, ListIcon, ShieldCheckIcon, UsersIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { JsonLd } from '@site/components/head/JsonLd';
import { RichText } from '../RichText';
import { CtaLink, CtaRow, Eyebrow, Faq, SectionHeading, type FaqEntry } from '../ui';
import { ConnectionMap } from './ConnectionMap';

type IconComponent = Parameters<typeof Icon>[0]['icon'];

const SECTION = 'px-[clamp(20px,5vw,72px)] py-[clamp(2.5rem,5vw,3.5rem)] max-[768px]:px-5';
const CONTAINER = 'mx-auto w-[min(100%,1220px)]';
const H3 = 'm-0 text-[clamp(1.0625rem,1.8vw,1.25rem)] font-semibold leading-[1.25] tracking-[-0.01em] text-foreground';

/** `.tl-about-hero`: the light green band with the copy and the connection map. */
export function AboutHero({ homeUrl, contactUrl }: { homeUrl: string; contactUrl: string }) {
  const { t } = useT();

  return (
    <section aria-labelledby="about-hero-heading" className="overflow-hidden bg-linear-135 from-site-accent/10 to-site-accent/20 px-[clamp(20px,5vw,72px)] pt-8 pb-8 max-[768px]:px-5 max-[480px]:pt-5 max-[480px]:pb-5">
      <div className={`${CONTAINER} grid grid-cols-[minmax(0,1.08fr)_minmax(440px,0.92fr)] items-center gap-[clamp(44px,7vw,96px)] max-[1080px]:grid-cols-1 max-[1080px]:gap-11`}>
        <div className="relative z-[1] min-w-0 max-[1080px]:max-w-[760px]">
          <Eyebrow tone="ink"><RichText text={t('marketing.about.eyebrow')} /></Eyebrow>
          <h1 id="about-hero-heading" className="m-0 max-w-[18ch] text-balance text-[clamp(2rem,4.2vw,3.25rem)] font-semibold leading-[1.12] tracking-[-0.02em] text-foreground max-[480px]:max-w-none max-[480px]:text-[clamp(1.85rem,7vw,2.35rem)]">
            {t('marketing.about.hero_heading')}
          </h1>
          <p className="mt-6 mb-0 max-w-[52ch] text-pretty text-[clamp(0.9375rem,1.6vw,1.0625rem)] leading-[1.82] text-foreground/80">
            <RichText text={t('marketing.about.hero_lead')} />
          </p>
          <p className="mt-[22px] mb-0 flex max-w-[690px] items-start gap-3 text-base font-[650] leading-[1.6] text-foreground/85">
            <span aria-hidden="true" className="mt-[0.48em] size-2.5 flex-none rounded-full border-2 border-site-navy/35 bg-site-accent-bright ring-3 ring-site-accent-bright/30" />
            {t('marketing.about.availability_copy')}
          </p>
          <CtaRow>
            <CtaLink href={`${homeUrl}#problem-solution`} variant="hero-primary">{t('marketing.about.cta_explore_platform')}</CtaLink>
            <CtaLink href={contactUrl} variant="hero-outline">{t('site.nav.contact')}</CtaLink>
          </CtaRow>
        </div>

        <ConnectionMap />
      </div>
    </section>
  );
}

const STICKY_NOTES = [
  'bg-primary/15 -rotate-[2.2deg]',
  'bg-site-accent/16 rotate-[1.8deg]',
  'bg-primary/10 rotate-[2.4deg]',
  'bg-site-accent/12 -rotate-[1.6deg]',
  'bg-primary/12 rotate-[1.2deg]',
  'bg-site-accent/14 -rotate-2',
];

/** `.tl-about-capabilities`: six taped sticky notes. */
export function AboutCapabilities() {
  const { t } = useT();

  return (
    <section id="capabilities" aria-labelledby="about-capabilities-heading" className={`${SECTION} bg-background`}>
      <div className={CONTAINER}>
        <SectionHeading id="about-capabilities-heading" eyebrow={<RichText text={t('marketing.about.capabilities_eyebrow')} />} heading={t('marketing.about.capabilities_heading')} />

        <div className="grid grid-cols-3 items-start justify-items-center gap-x-[clamp(1rem,2vw,1.5rem)] gap-y-[clamp(1.25rem,2.5vw,1.75rem)] max-[1080px]:grid-cols-2 max-[768px]:mx-auto max-[768px]:max-w-[22rem] max-[768px]:grid-cols-1">
          {STICKY_NOTES.map((tone, index) => (
            <article
              key={tone}
              className={`relative min-h-[11.5rem] w-[min(100%,17.5rem)] rounded-[0.15rem] px-5 pt-[1.6rem] pb-[1.35rem] text-foreground shadow-elevated-soft transition duration-200 before:absolute before:-top-[0.45rem] before:left-1/2 before:h-[0.9rem] before:w-[3.25rem] before:-translate-x-1/2 before:-rotate-2 before:rounded-[0.15rem] before:bg-background/60 before:shadow-sm before:content-[''] hover:-translate-y-1 hover:scale-[1.02] hover:shadow-elevated motion-reduce:transition-none max-[768px]:w-full max-[768px]:rotate-0 ${tone}`}
            >
              <h3 className="mb-[0.55rem] text-[1.15rem] font-[650] leading-[1.25] tracking-[-0.02em] text-foreground">{t(`marketing.about.capability_${index + 1}_title`)}</h3>
              <p className="m-0 text-[0.9375rem] leading-[1.55] text-foreground/75">{t(`marketing.about.capability_${index + 1}_copy`)}</p>
            </article>
          ))}
        </div>
      </div>
    </section>
  );
}

function IconBadge({ icon, tone }: { icon: IconComponent; tone: 'blue' | 'green' }) {
  return (
    <div aria-hidden="true" className={`mb-5 inline-flex size-11 shrink-0 items-center justify-center rounded-full text-site-on-solid ${tone === 'green' ? 'bg-site-accent' : 'bg-primary'}`}>
      <Icon icon={icon} size="md" />
    </div>
  );
}

function AboutCard({ icon, tone, title, copy, topRule = false, raised = false }: { icon: IconComponent; tone: 'blue' | 'green'; title: string; copy: string; topRule?: boolean; raised?: boolean }) {
  return (
    <article
      className={`min-w-0 rounded-xl border border-foreground/10 bg-background p-7 transition duration-200 hover:-translate-y-1 hover:border-primary/25 hover:shadow-elevated-soft motion-reduce:transition-none max-[480px]:p-6 ${topRule ? 'border-t-[3px] border-t-primary' : ''} ${raised ? 'shadow-card' : ''}`}
    >
      <IconBadge icon={icon} tone={tone} />
      <h3 className={`${H3} mb-[11px]`}>{title}</h3>
      <p className="m-0 text-base leading-[1.6] text-muted-foreground">{copy}</p>
    </article>
  );
}

function CardGrid({ children }: { children: ReactNode }) {
  return <div className="grid grid-cols-3 gap-5 max-[1080px]:grid-cols-2 max-[768px]:grid-cols-1">{children}</div>;
}

/** `.tl-about-trust`: the tinted band with three privacy cards. */
export function AboutTrust() {
  const { t } = useT();
  const cards: [IconComponent, 'blue' | 'green'][] = [
    [ShieldCheckIcon, 'blue'],
    [ListIcon, 'green'],
    [CircleCheckIcon, 'blue'],
  ];

  return (
    <section aria-labelledby="about-trust-heading" className={`${SECTION} bg-primary/8`}>
      <div className={CONTAINER}>
        <SectionHeading
          id="about-trust-heading"
          eyebrow={t('marketing.about.trust_eyebrow')}
          heading={t('marketing.about.trust_heading')}
          lead={<RichText text={t('marketing.about.trust_lead')} />}
        />
        <CardGrid>
          {cards.map(([icon, tone], index) => (
            <AboutCard key={index} icon={icon} tone={tone} raised title={t(`marketing.about.trust_${index + 1}_title`)} copy={t(`marketing.about.trust_${index + 1}_copy`)} />
          ))}
        </CardGrid>
      </div>
    </section>
  );
}

/** `.tl-about-audience`: who it is for, plus the availability note. */
export function AboutAudience() {
  const { t } = useT();
  const cards: [IconComponent, 'blue' | 'green'][] = [
    [CircleUserIcon, 'blue'],
    [Building2Icon, 'green'],
    [UsersIcon, 'blue'],
  ];

  return (
    <section aria-labelledby="about-audience-heading" className={`${SECTION} bg-background`}>
      <div className={CONTAINER}>
        <SectionHeading id="about-audience-heading" eyebrow={t('marketing.about.audience_eyebrow')} heading={t('marketing.about.audience_heading')} />
        <CardGrid>
          {cards.map(([icon, tone], index) => (
            <AboutCard key={index} icon={icon} tone={tone} topRule title={t(`marketing.about.audience_${index + 1}_title`)} copy={t(`marketing.about.audience_${index + 1}_copy`)} />
          ))}
        </CardGrid>
        <p className="mx-auto mt-[30px] mb-0 flex max-w-[980px] items-center gap-[18px] rounded-xl border border-site-accent/25 bg-site-accent/10 px-5 py-[18px] text-base leading-[1.6] text-foreground/80 max-[768px]:flex-col max-[768px]:items-start max-[768px]:gap-3">
          <span className="flex-none rounded-lg bg-site-accent/15 px-[9px] py-1.5 text-xs font-extrabold uppercase tracking-[0.12em] text-foreground">{t('marketing.about.availability_label')}</span>
          {t('marketing.about.availability_note')}
        </p>
      </div>
    </section>
  );
}

/** The four About questions, shown as disclosures and published as FAQPage JSON-LD. */
export function AboutFaq() {
  const { t } = useT();
  const items: FaqEntry[] = [1, 2, 3, 4].map((index) => ({
    question: t(`marketing.about.faq_${index}_question`),
    answer: t(`marketing.about.faq_${index}_answer`),
  }));

  return (
    <>
      <section id="faq" aria-labelledby="about-faq-heading" className={SECTION}>
        <div className={CONTAINER}>
          <SectionHeading id="about-faq-heading" eyebrow={t('marketing.about.faq_kicker')} heading={t('marketing.about.faq_heading')} />
          <Faq items={items} />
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

/** `.tl-about-final`: the closing panel with the two-dot connector. */
export function AboutFinal({ homeUrl, contactUrl }: { homeUrl: string; contactUrl: string }) {
  const { t } = useT();

  return (
    <section aria-labelledby="about-final-heading" className={`${SECTION} bg-background`}>
      <div className={CONTAINER}>
        <div className="relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-8 overflow-hidden rounded-[20px] border border-primary/15 bg-linear-135 from-primary/10 to-site-accent/10 p-[clamp(34px,6vw,60px)] before:pointer-events-none before:absolute before:inset-0 before:bg-radial-[circle_at_90%_12%] before:from-site-accent/15 before:to-transparent before:to-30% before:content-[''] max-[1080px]:grid-cols-1 max-[480px]:rounded-2xl max-[480px]:px-6 max-[480px]:py-8">
          <div aria-hidden="true" className="absolute top-[22px] right-[30px] h-[46px] w-[110px] opacity-30 before:absolute before:inset-x-[18px] before:top-1/2 before:h-0.5 before:bg-linear-to-r before:from-primary before:to-site-accent before:content-[''] max-[480px]:right-3.5 max-[480px]:opacity-20">
            <span className="absolute top-1/2 left-0 size-[18px] -translate-y-1/2 rounded-full border-4 border-primary bg-background" />
            <span className="absolute top-1/2 right-0 size-[18px] -translate-y-1/2 rounded-full border-4 border-site-accent bg-background" />
          </div>
          <div className="relative z-[1] max-w-[760px]">
            <Eyebrow>{t('marketing.about.final_eyebrow')}</Eyebrow>
            <h2 id="about-final-heading" className="m-0 text-balance text-[clamp(1.75rem,3.2vw,2.5rem)] font-semibold leading-[1.2] tracking-[-0.025em] text-primary">
              <RichText text={t('marketing.about.final_heading')} />
            </h2>
            <p className="mt-5 mb-0 max-w-[690px] text-pretty text-[1.0625rem] leading-[1.7] text-foreground/80">
              <RichText text={t('marketing.about.final_copy')} />
            </p>
          </div>
          <div className="relative z-[1]">
            <CtaRow align="end" spaced={false}>
              <CtaLink href={contactUrl}>{t('site.nav.contact')}</CtaLink>
              <CtaLink href={homeUrl} variant="secondary">{t('site.nav.back_to_home')}</CtaLink>
            </CtaRow>
          </div>
        </div>
      </div>
    </section>
  );
}
