import { AboutAudience, AboutCapabilities, AboutFaq, AboutFinal, AboutHero, AboutMain, AboutTrust } from '@site/marketing/about/AboutSections';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import type { MarketingPageProps } from '@site/marketing/schema';

/** /{locale}/about. */
export function AboutPage({ chrome }: MarketingPageProps) {
  const { home, contact } = chrome.links;

  return (
    <MarketingLayout chrome={chrome}>
      <AboutMain>
        <AboutHero homeUrl={home} contactUrl={contact} />
        <AboutCapabilities />
        <AboutTrust />
        <AboutAudience />
        <AboutFaq />
        <AboutFinal homeUrl={home} contactUrl={contact} />
      </AboutMain>
    </MarketingLayout>
  );
}
