import { useT } from '@/lib/i18n/I18nProvider';
import { MarketingLayout } from '@site/marketing/MarketingLayout';
import { PoliciesContact, PoliciesGlance, PoliciesLegal } from '@site/marketing/policies/PoliciesSections';
import type { MarketingPageProps } from '@site/marketing/schema';

/** /{locale}/policies (was resources/views/public/policies.blade.php). */
export function PoliciesPage({ chrome, seo }: MarketingPageProps) {
  const { t } = useT();
  const { home, contact } = chrome.links;

  return (
    <MarketingLayout
      chrome={chrome}
      seo={seo}
      head={{
        title: t('marketing.policies.meta_title'),
        description: t('marketing.policies.meta_description'),
        ogTitle: t('marketing.policies.og_title'),
        ogDescription: t('marketing.policies.og_description'),
        twitterTitle: t('marketing.policies.twitter_title'),
        twitterDescription: t('marketing.policies.twitter_description'),
      }}
    >
      <PoliciesGlance contactUrl={contact} email={chrome.contact.email} />
      <PoliciesLegal />
      <PoliciesContact contactUrl={contact} homeUrl={home} />
    </MarketingLayout>
  );
}
