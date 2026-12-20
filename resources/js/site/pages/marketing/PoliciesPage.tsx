import { MarketingLayout } from '@site/marketing/MarketingLayout';
import { PoliciesContact, PoliciesGlance, PoliciesLegal, PoliciesMain } from '@site/marketing/policies/PoliciesSections';
import type { MarketingPageProps } from '@site/marketing/schema';

/** /{locale}/policies. */
export function PoliciesPage({ chrome }: MarketingPageProps) {
  const { home, contact } = chrome.links;

  return (
    <MarketingLayout chrome={chrome}>
      <PoliciesMain>
        <PoliciesGlance contactUrl={contact} email={chrome.contact.email} />
        <PoliciesLegal />
        <PoliciesContact contactUrl={contact} homeUrl={home} />
      </PoliciesMain>
    </MarketingLayout>
  );
}
