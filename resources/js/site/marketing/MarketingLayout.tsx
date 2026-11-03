import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { JsonLd, organizationJsonLd } from '@site/components/head/JsonLd';
import { SiteLayout } from '@site/components/layout/SiteLayout';
import { MarketingHead, type MarketingHeadCopy } from './MarketingHead';
import type { MarketingPageProps } from './schema';

/** One marketing page: the S3 site frame, its head, and the Organization block every page carries. */
export function MarketingLayout({ chrome, seo, head, children }: MarketingPageProps & { head: MarketingHeadCopy; children: ReactNode }) {
  const { t } = useT();

  return (
    <SiteLayout links={chrome.links} contact={chrome.contact} current={chrome.current} assetVersion={chrome.assetVersion}>
      <MarketingHead seo={seo} copy={head} />
      <JsonLd node={organizationJsonLd({ name: t('site.seo.organization_name'), url: seo.siteUrl, logo: seo.logoUrl, sameAs: seo.sameAs })} />
      {children}
    </SiteLayout>
  );
}
