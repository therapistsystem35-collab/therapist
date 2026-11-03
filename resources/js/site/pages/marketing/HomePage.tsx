import { useT } from '@/lib/i18n/I18nProvider';
import { FeatureWheel } from '@site/marketing/home/FeatureWheel';
import { HomeHero } from '@site/marketing/home/HomeHero';
import { ClinicalRecord, FeaturesSection, HomeClose, HomeFaq, HomePlans, HomeStructuredData, ProblemSolution, Testimonials, WaitingListSection } from '@site/marketing/home/HomeSections';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import type { HomePageProps } from '@site/marketing/schema';

/** /{locale}/home (was resources/views/public/home.blade.php and its partials). */
export function HomePage({ chrome, seo, plans, waitingList }: HomePageProps) {
  const { t } = useT();
  const { home, contact } = chrome.links;

  return (
    <MarketingLayout
      chrome={chrome}
      seo={seo}
      head={{
        title: t('site.seo.title'),
        description: t('site.seo.description'),
        ogTitle: t('site.seo.og_title'),
        ogDescription: t('site.seo.og_description'),
        twitterTitle: t('site.seo.twitter_title'),
        twitterDescription: t('site.seo.twitter_description'),
      }}
    >
      <HomeStructuredData canonical={seo.canonical} siteUrl={seo.siteUrl} />
      <HomeHero contactUrl={contact} />
      {waitingList !== null ? <WaitingListSection waitingList={waitingList} /> : null}
      <FeaturesSection>
        <FeatureWheel />
      </FeaturesSection>
      <ProblemSolution />
      <Testimonials />
      <HomePlans plans={plans} contactUrl={contact} />
      <ClinicalRecord />
      <HomeFaq />
      <HomeClose homeUrl={home} contactUrl={contact} />
    </MarketingLayout>
  );
}
