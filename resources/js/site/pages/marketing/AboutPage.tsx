import { useT } from '@/lib/i18n/I18nProvider';
import { AboutAudience, AboutCapabilities, AboutFaq, AboutFinal, AboutHero, AboutTrust } from '@site/marketing/about/AboutSections';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import type { MarketingPageProps } from '@site/marketing/schema';

/** /{locale}/about (was resources/views/public/about.blade.php). */
export function AboutPage({ chrome, seo }: MarketingPageProps) {
  const { t } = useT();
  const { home, contact } = chrome.links;

  return (
    <MarketingLayout
      chrome={chrome}
      seo={seo}
      head={{
        title: t('marketing.about.meta_title'),
        description: t('marketing.about.meta_description'),
        ogTitle: t('marketing.about.og_title'),
        ogDescription: t('marketing.about.og_description'),
        twitterTitle: t('marketing.about.twitter_title'),
        twitterDescription: t('marketing.about.twitter_description'),
      }}
    >
      <AboutHero homeUrl={home} contactUrl={contact} />
      <AboutCapabilities />
      <AboutTrust />
      <AboutAudience />
      <AboutFaq />
      <AboutFinal homeUrl={home} contactUrl={contact} />
    </MarketingLayout>
  );
}
