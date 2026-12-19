import { FeatureWheel } from '@site/marketing/home/FeatureWheel';
import { HomeHero } from '@site/marketing/home/HomeHero';
import { HomeI18n } from '@site/marketing/home/HomeI18n';
import { ClinicalRecord, HomeClose, HomeFaq, HomeMain, ProblemSolution, Testimonials } from '@site/marketing/home/HomeSections';
import { HomePlans, IconSprite } from '@site/marketing/home/Plans';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import type { HomePageProps } from '@site/marketing/schema';

/** /{locale}/home. The hero sits outside `.tl-ph-main`, like production's <main>. */
export function HomePage({ chrome, plans }: HomePageProps) {
  const { contact } = chrome.links;

  return (
    <MarketingLayout chrome={chrome}>
      <HomeHero contactUrl={contact} />
      <IconSprite />
      <HomeMain>
        <FeatureWheel />
        <ProblemSolution />
        <Testimonials />
        <HomePlans plans={plans} contactUrl={contact} />
        <ClinicalRecord />
        <HomeFaq />
        <HomeClose contactUrl={contact} />
      </HomeMain>
      <HomeI18n plans={plans.plans.length > 0} />
    </MarketingLayout>
  );
}
