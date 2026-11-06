import { t } from '@/lib/i18n/t';
import { useState } from 'react';
import { Button, ButtonAnchor, ButtonLink } from '@/components/common/Button';
import { ComparisonTable } from '@/components/common/ComparisonTable';
import { CalendarDaysIcon, Icon, TriangleAlertIcon, UsersIcon } from '@/components/common/icons';
import { useT, useTranslationGroups } from '@/lib/i18n/I18nProvider';
import { ArticleMeta } from '@site/components/content/ArticleMeta';
import { BlogCard } from '@site/components/content/BlogCard';
import { BlogPagination } from '@site/components/content/BlogPagination';
import { BlogToc } from '@site/components/content/BlogToc';
import { Prose } from '@site/components/content/Prose';
import { SiteLayout } from '@site/components/layout/SiteLayout';
import { StatusLayout } from '@site/components/layout/StatusLayout';
import { PlanComparison } from '@site/components/PlanComparison';
import { ClinicalRecordShowcase } from '@site/components/sections/ClinicalRecordShowcase';
import { ClosingCta } from '@site/components/sections/ClosingCta';
import { FeatureGrid } from '@site/components/sections/FeatureGrid';
import { Hero } from '@site/components/sections/Hero';
import { Section } from '@site/components/sections/Section';
import { WaitingListForm } from '@site/components/sections/WaitingListForm';
import type { SiteChrome } from '@site/components/types';

/** Fixture data only: the real pages get these from Laravel. */
const CHROME: SiteChrome = {
  links: {
    home: '/en/home',
    about: '/en/about',
    blog: '/en/blog',
    policies: '/en/policies',
    contact: '/en/contact',
    signIn: '/login',
    locales: { en: '/en/home', ar: '/ar/home' },
  },
  contact: { phoneE164: '+96170123456', phoneDisplay: '+961 70 123 456', email: 'info@theralink.cloud', instagramUrl: 'https://www.instagram.com/theralink.lb' },
  current: 'home',
};

const DEMO = {
  get heading() { return t('dev.site_kit.site_kit'); },
  feature: { get title() { return t('dev.site_kit.patient_records'); }, copy: 'Cases, sessions and progress in one place.' },
  stage: { get title() { return t('dev.site_kit.scattered_notes'); }, copy: 'Paper, chats and spreadsheets.' },
  post: { get title() { return t('dev.site_kit.managing_a_physiotherapy_practice'); }, excerpt: 'What to track, and why.', category: 'Practice' },
  toc: [
    { id: 'one', get title() { return t('dev.site_kit.first_heading'); } },
    { id: 'two', get title() { return t('dev.site_kit.second_heading'); } },
    { id: 'three', get title() { return t('dev.site_kit.third_heading'); } },
  ],
  plan: { name: 'Basic', price: '$29', feature: 'Unlimited sessions' },
  status: { code: '419', get title() { return t('dev.site_kit.page_expired'); }, get message() { return t('dev.site_kit.refresh_to_continue'); }, primary: 'Refresh page', secondary: 'Go to login' },
};

/** /_components: the site/ kit, so S3 components can be looked at before a track uses them. */
export function SiteKit() {
  const { t } = useT();
  const ready = useTranslationGroups(['site', 'marketing', 'blog']);
  const [waitlistOpen, setWaitlistOpen] = useState(false);

  if (!ready) {
    return null;
  }

  return (
    <section data-portal="site" aria-label={DEMO.heading}>
      <SiteLayout {...CHROME}>
        <Hero
          heading={t('marketing.hero.heading_line_1')}
          headingAccent={t('marketing.hero.heading_line_2')}
          eyebrow={t('marketing.hero.eyebrow_line_1')}
          actions={(
            <>
              <ButtonLink to={CHROME.links.contact}>{t('marketing.hero.primary_cta')}</ButtonLink>
              <Button variant="secondary" onClick={() => setWaitlistOpen(true)}>{t('marketing.waitlist.join_cta')}</Button>
            </>
          )}
        />
        <Section id="kit-features" kicker={t('marketing.features.kicker')} heading={t('marketing.features.heading')}>
          <FeatureGrid
            items={[1, 2, 3].map((n) => ({ key: String(n), icon: <Icon icon={n === 2 ? CalendarDaysIcon : UsersIcon} size="md" />, ...DEMO.feature }))}
          />
        </Section>
        <ClinicalRecordShowcase
          id="kit-record"
          heading={t('marketing.features.record_heading')}
          stages={[1, 2, 3].map((n) => ({ key: String(n), number: `0${n}`, ...DEMO.stage }))}
        />
        <Section id="kit-plans" kicker={t('marketing.features.plans_kicker')} heading={t('marketing.features.plans_heading')}>
          <PlanComparison
            periods={[1, 12]}
            contactUrl={CHROME.links.contact}
            plans={[
              { id: 1, name: DEMO.plan.name, recommended: true, periods: { '1': { available: true, price: DEMO.plan.price }, '12': { available: false, price: DEMO.plan.price } }, features: [DEMO.plan.feature] },
            ]}
          />
          <ComparisonTable
            caption={DEMO.heading}
            columns={[{ key: 'a', header: DEMO.plan.name, highlight: true }, { key: 'b', header: DEMO.plan.price }]}
            rows={[{ key: 'r', label: DEMO.plan.feature, values: { a: true, b: false } }]}
          />
        </Section>
        <Section id="kit-blog" width="prose" heading={t('blog.blog')}>
          <ArticleMeta author={DEMO.plan.name} published={{ iso: '2026-11-03', label: t('dev.site_kit.nov_3_2026') }} minutes={4} />
          <BlogToc items={DEMO.toc} variant="mobile" />
          <Prose html={t('dev.site_kit.sample_prose_html')} />
          <BlogCard post={{ url: '#', published: { iso: '2026-11-03', label: t('dev.site_kit.nov_3_2026') }, minutes: 4, ...DEMO.post }} />
          <BlogPagination currentPage={2} lastPage={5} pageUrl={(page) => `?page=${page}`} />
        </Section>
        <ClosingCta
          heading={t('marketing.features.close_heading')}
          lead={t('marketing.features.close_lead')}
          actions={<ButtonLink to={CHROME.links.contact}>{t('marketing.features.contact_us')}</ButtonLink>}
        />
      </SiteLayout>
      <StatusLayout
        icon={TriangleAlertIcon}
        tone="warning"
        code={DEMO.status.code}
        title={DEMO.status.title}
        message={DEMO.status.message}
        actions={(
          <>
            <ButtonAnchor href="#">{DEMO.status.primary}</ButtonAnchor>
            <ButtonAnchor href={CHROME.links.signIn} variant="secondary">{DEMO.status.secondary}</ButtonAnchor>
          </>
        )}
      />
      <WaitingListForm
        open={waitlistOpen}
        onClose={() => setWaitlistOpen(false)}
        action="/waiting-list"
        limits={{ fullName: 120, phone: 30, email: 254 }}
        phoneOptions={[]}
      />
    </section>
  );
}
