import { FeatureWheel } from '@site/marketing/home/FeatureWheel';
import { HomeHero } from '@site/marketing/home/HomeHero';
import { HomeI18n } from '@site/marketing/home/HomeI18n';
import { ClinicalRecord, HomeClose, HomeFaq, HomeMain, ProblemSolution, Testimonials } from '@site/marketing/home/HomeSections';
import { HomePlans, IconSprite } from '@site/marketing/home/Plans';
import { WaitingListSection, WaitingListSuccessTemplate } from '@site/marketing/home/WaitingList';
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
      <HomeMain>
        <FeatureWheel />
        <ProblemSolution />
        <Testimonials />
        <HomePlans plans={plans} contactUrl={contact} />
        <ClinicalRecord />
        <HomeFaq />
        <HomeClose homeUrl={home} contactUrl={contact} />
      </HomeMain>
      {waitingList !== null ? <WaitingListSuccessTemplate /> : null}
      <HomeI18n plans={plans.plans.length > 0} waitingList={waitingList !== null} />
    </MarketingLayout>
  );
}
