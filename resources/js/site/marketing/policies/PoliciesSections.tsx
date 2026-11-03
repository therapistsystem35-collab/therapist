import { Fragment, type ReactNode } from 'react';
import { Building2Icon, CircleUserIcon, ClipboardListIcon, DatabaseIcon, DownloadIcon, FolderIcon, Icon, LayersIcon, LockIcon, MailIcon } from '@/components/common/icons';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { JsonLd } from '@site/components/head/JsonLd';
import { RichText } from '../RichText';
import { CtaLink } from '../ui';

type IconComponent = Parameters<typeof Icon>[0]['icon'];
type Tone = 'blue' | 'green';

const CONTAINER = 'mx-auto w-[min(100%_-_40px,1240px)] max-[768px]:w-[min(100%_-_28px,1240px)] max-[480px]:w-[min(100%_-_24px,1240px)]';
const EYEBROW = 'm-0 mb-3 text-[0.76rem] font-extrabold uppercase leading-[1.35] tracking-[0.16em] text-primary';
const BADGE: Record<Tone, string> = {
  blue: 'border-primary/15 bg-primary/10 text-primary',
  green: 'border-site-accent/25 bg-site-accent/10 text-foreground',
};

/** Splits a line on `:name` placeholders and puts an element in each one. */
function withPlaceholders(line: string, nodes: Record<string, ReactNode>): ReactNode {
  return line.split(/:([a-z_]+)/).map((part, index) => <Fragment key={index}>{index % 2 === 1 ? (nodes[part] ?? `:${part}`) : <RichText text={part} />}</Fragment>);
}

function GlanceHeading({ id, eyebrow, heading, children, legal = false }: { id: string; eyebrow: string; heading: string; children: ReactNode; legal?: boolean }) {
  return (
    <div className={`mx-auto text-center ${legal ? 'mb-8 max-w-[820px]' : 'mb-5 max-w-[720px]'}`}>
      <p className={EYEBROW}>{eyebrow}</p>
      <h2 id={id} className="m-0 text-[clamp(1.2rem,2.2vw,1.45rem)] leading-[1.2] tracking-[-0.025em] text-primary">{heading}</h2>
      {children}
    </div>
  );
}

function GlanceCard({ icon, tone, title, children }: { icon: IconComponent; tone: Tone; title: string; children: ReactNode }) {
  return (
    <article className="min-w-0 rounded-xl border border-muted-foreground/20 bg-background px-[0.95rem] py-[0.9rem] shadow-card transition duration-200 hover:-translate-y-0.5 hover:border-primary/35 hover:shadow-overlay motion-reduce:transition-none motion-reduce:hover:translate-y-0">
      <div aria-hidden="true" className={`mb-[0.65rem] grid size-8 place-items-center overflow-hidden rounded-lg border ${BADGE[tone]}`}>
        <Icon icon={icon} size="sm" />
      </div>
      <h3 className="m-0 mb-[0.35rem] text-[0.9rem] font-bold leading-[1.3] text-foreground">{title}</h3>
      <p className="m-0 text-[0.8125rem] leading-normal text-muted-foreground [&_a]:font-[650] [&_a]:text-primary [&_a]:underline [&_a]:decoration-1 [&_a]:underline-offset-[3px]">{children}</p>
    </article>
  );
}

/** "At a glance": the hidden page h1, the last-updated date and four summary cards. */
export function PoliciesGlance({ contactUrl, email }: { contactUrl: string; email: string }) {
  const { t } = useT();
  const { locale } = useLocale();
  const updated = t('marketing.policies.last_updated_date');

  const accessCopy =
    locale === 'ar'
      ? <RichText text={t('marketing.policies.glance_4_copy')} />
      : withPlaceholders(t('marketing.policies.glance_4_copy'), {
          email: (
            <a href={`mailto:${email}`}>
              <span dir="ltr">{email}</span>
            </a>
          ),
          link: <a href={contactUrl}>{t('marketing.policies.glance_4_contact_form_link')}</a>,
        });

  return (
    <>
      <h1 id="policies-title" className="sr-only">{t('marketing.policies.page_title')}</h1>
      <section aria-labelledby="policy-glance-title" className="relative z-[1] bg-background pt-16 pb-6">
        <div className={CONTAINER}>
          <GlanceHeading id="policy-glance-title" eyebrow={t('marketing.policies.glance_eyebrow')} heading={t('marketing.policies.glance_heading')}>
            <p className="mt-[0.65rem] mb-0 text-[0.8125rem] leading-[1.4] text-muted-foreground">
              <span>{t('marketing.policies.last_updated_label')}:</span>{' '}
              <time dateTime={updated} className="tabular-nums">{updated}</time>
            </p>
            <p className="mx-auto mt-[0.4rem] mb-0 max-w-[48ch] text-control leading-normal text-muted-foreground">
              <RichText text={t('marketing.policies.glance_lead')} />
            </p>
          </GlanceHeading>

          <div className="grid grid-cols-4 gap-3 max-[1080px]:grid-cols-2 max-[768px]:grid-cols-1">
            <GlanceCard icon={DatabaseIcon} tone="blue" title={t('marketing.policies.glance_1_title')}>{t('marketing.policies.glance_1_copy')}</GlanceCard>
            <GlanceCard icon={LockIcon} tone="green" title={t('marketing.policies.glance_2_title')}>{t('marketing.policies.glance_2_copy')}</GlanceCard>
            <GlanceCard icon={Building2Icon} tone="blue" title={t('marketing.policies.glance_3_title')}><RichText text={t('marketing.policies.glance_3_copy')} /></GlanceCard>
            <GlanceCard icon={MailIcon} tone="green" title={t('marketing.policies.glance_4_title')}>{accessCopy}</GlanceCard>
          </div>
        </div>
      </section>
    </>
  );
}

function SubHeading({ children }: { children: ReactNode }) {
  return (
    <div className="mt-[clamp(1.9rem,4vw,2.8rem)] mb-4 flex items-center gap-[0.85rem] after:h-px after:flex-auto after:bg-linear-to-r after:from-primary/25 after:via-site-accent/15 after:to-transparent after:content-[''] max-[768px]:mt-8 max-[768px]:flex-col max-[768px]:items-start max-[768px]:gap-3 max-[768px]:after:w-full max-[768px]:after:flex-none">
      <h3 className="m-0 text-[clamp(1.2rem,1.8vw,1.42rem)] leading-[1.35] tracking-[-0.012em] text-foreground">{children}</h3>
    </div>
  );
}

const PROTECTIONS: [IconComponent, Tone][] = [
  [LayersIcon, 'blue'],
  [LockIcon, 'green'],
  [ClipboardListIcon, 'blue'],
  [FolderIcon, 'green'],
  [CircleUserIcon, 'blue'],
  [DownloadIcon, 'green'],
];

/** Security and privacy: what protects the data, common scenarios (FAQPage), what TheraLink won't do. */
export function PoliciesLegal() {
  const { t } = useT();
  const scenarios = [1, 2, 3, 4].map((index) => ({
    question: t(`marketing.policies.faq_${index}_question`),
    answer: t(`marketing.policies.faq_${index}_answer`),
  }));

  return (
    <section aria-labelledby="security-privacy-title" className="relative z-[1] bg-background pt-[clamp(2rem,4vw,3rem)] pb-[clamp(2.5rem,5vw,3.5rem)]">
      <div className={CONTAINER}>
        <GlanceHeading id="security-privacy-title" eyebrow={t('marketing.policies.security_eyebrow')} heading={t('marketing.policies.security_heading')} legal>
          <p className="mx-auto mt-[0.4rem] mb-0 max-w-[62ch] text-control leading-normal text-muted-foreground">{t('marketing.policies.security_lead')}</p>
        </GlanceHeading>

        <section id="security-and-privacy" aria-labelledby="security-privacy-title" className="scroll-mt-24 max-[768px]:pt-5">
          <SubHeading>{t('marketing.policies.protection_heading')}</SubHeading>
          <div aria-label={t('marketing.policies.protection_list_aria_label')} className="mb-[26px] grid gap-3">
            {PROTECTIONS.map(([icon, tone], index) => (
              <article key={index} className="grid min-w-0 grid-cols-[2.6rem_minmax(0,1fr)] items-start gap-[1.05rem] rounded-xl border border-muted-foreground/20 bg-background px-[1.1rem] py-4 shadow-card max-[480px]:grid-cols-[2.35rem_minmax(0,1fr)] max-[480px]:gap-[0.85rem] max-[480px]:p-[0.95rem]">
                <div aria-hidden="true" className={`grid size-[2.6rem] place-items-center rounded-[0.65rem] border max-[480px]:size-[2.35rem] ${BADGE[tone]}`}>
                  <Icon icon={icon} size="md" />
                </div>
                <div className="min-w-0">
                  <h4 className="m-0 mb-[0.35rem] text-base leading-[1.35] text-foreground">{t(`marketing.policies.protection_${index + 1}_title`)}</h4>
                  <p className="m-0 max-w-[78ch] text-[0.94rem] leading-[1.65] text-foreground/75">{t(`marketing.policies.protection_${index + 1}_copy`)}</p>
                </div>
              </article>
            ))}
          </div>

          <SubHeading>{t('marketing.policies.scenarios_heading')}</SubHeading>
          <JsonLd
            node={{
              '@type': 'FAQPage',
              mainEntity: scenarios.map((item) => ({ '@type': 'Question', name: item.question, acceptedAnswer: { '@type': 'Answer', text: item.answer.replace(/<[^>]+>/g, '') } })),
            }}
          />
          <div aria-label={t('marketing.policies.scenarios_aria_label')} className="mb-[26px] border-t border-muted-foreground/20">
            {scenarios.map((item) => (
              <details key={item.question} className="group border-b border-muted-foreground/20">
                <summary className="relative flex min-h-[3.75rem] cursor-pointer list-none items-center py-4 ps-1 pe-12 text-base font-[750] leading-[1.4] text-foreground focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-primary/25 [&::-webkit-details-marker]:hidden">
                  {item.question}
                  <span aria-hidden="true" className="absolute end-1 top-1/2 grid size-7 -translate-y-1/2 place-items-center rounded-full border border-primary/20 bg-primary/10 text-[1.1rem] font-[650] leading-none text-primary group-open:bg-site-accent/10">
                    <span className="group-open:hidden">+</span>
                    <span className="hidden group-open:inline">-</span>
                  </span>
                </summary>
                <p className="mt-[-0.15rem] mb-4 ms-1 max-w-[74ch] text-[0.94rem] leading-[1.68] text-foreground/75"><RichText text={item.answer} /></p>
              </details>
            ))}
          </div>

          <SubHeading>{t('marketing.policies.wont_do_heading')}</SubHeading>
          <ul className="m-0 mb-[1.6rem] grid max-w-[82ch] list-none gap-[0.65rem] p-0">
            {[1, 2, 3, 4].map((index) => (
              <li key={index} className="relative m-0 min-w-0 ps-[1.85rem] text-[0.96rem] leading-[1.62] text-foreground/75">
                <span aria-hidden="true" className="absolute start-0 top-[0.08rem] text-base font-black leading-[1.4] text-site-accent">✓</span>
                {t(`marketing.policies.wont_do_${index}`)}
              </li>
            ))}
          </ul>
        </section>
      </div>
    </section>
  );
}

/** The closing contact card. */
export function PoliciesContact({ contactUrl, homeUrl }: { contactUrl: string; homeUrl: string }) {
  const { t } = useT();

  return (
    <section aria-labelledby="policies-contact-title" className="relative z-[1] bg-background pt-[clamp(0.5rem,1.5vw,1rem)] pb-[clamp(2.5rem,5vw,3.5rem)]">
      <div className={CONTAINER}>
        <div className="mx-auto flex w-[min(100%,1080px)] items-center justify-between gap-8 rounded-xl border border-primary/20 bg-primary/10 p-[clamp(26px,4vw,38px)] shadow-card max-[768px]:flex-col max-[768px]:items-start max-[768px]:gap-[22px]">
          <div className="max-w-[650px]">
            <p className={EYEBROW}>{t('marketing.policies.contact_eyebrow')}</p>
            <h2 id="policies-contact-title" className="m-0 mb-2 text-[clamp(1.65rem,2.6vw,2.3rem)] leading-[1.18] tracking-[-0.025em] text-foreground">{t('marketing.policies.contact_heading')}</h2>
            <p className="m-0 leading-[1.65] text-muted-foreground"><RichText text={t('marketing.policies.contact_copy')} /></p>
          </div>
          <div className="flex flex-none gap-2.5 max-[768px]:w-full max-[480px]:flex-col">
            <CtaLink href={contactUrl}>{t('site.nav.contact')}</CtaLink>
            <CtaLink href={homeUrl} variant="secondary">{t('site.nav.back_to_home')}</CtaLink>
          </div>
        </div>
      </div>
    </section>
  );
}
