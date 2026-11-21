import { FeatureWheel } from '@site/marketing/home/FeatureWheel';
import { HomeHero } from '@site/marketing/home/HomeHero';
import { HomeI18n } from '@site/marketing/home/HomeI18n';
import { ClinicalRecord, HomeClose, HomeFaq, ProblemSolution, Testimonials } from '@site/marketing/home/HomeSections';
import { HomePlans, IconSprite } from '@site/marketing/home/Plans';
import { WaitingListSection } from '@site/marketing/home/WaitingList';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import type { HomePageProps } from '@site/marketing/schema';

/** /{locale}/home. The hero and the waiting list sit outside `.tl-ph-main`, like production's <main>. */
export function HomePage({ chrome, plans, waitingList }: HomePageProps) {
  const { home, contact } = chrome.links;

  return (
    <MarketingLayout chrome={chrome}>
      <HomeHero contactUrl={contact} />
      {waitingList !== null ? <WaitingListSection waitingList={waitingList} /> : null}
      <IconSprite />
      <div className="tl-ph-main">
        <FeatureWheel />
        <ProblemSolution />
        <Testimonials />
        <HomePlans plans={plans} contactUrl={contact} />
        <ClinicalRecord />
        <HomeFaq />
        <HomeClose homeUrl={home} contactUrl={contact} />
      </div>
      <HomeI18n plans={plans.plans.length > 0} waitingList={waitingList !== null} />
    </MarketingLayout>
  );
}
