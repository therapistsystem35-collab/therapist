import type { ReactNode } from 'react';
import { SiteLayout } from '@site/components/layout/SiteLayout';
import type { MarketingPageProps } from './schema';

/** One marketing page: the site frame. Its head is built by site/head/marketing.ts. */
export function MarketingLayout({ chrome, children }: Pick<MarketingPageProps, 'chrome'> & { children: ReactNode }) {
  return (
    <SiteLayout links={chrome.links} contact={chrome.contact} current={chrome.current}>
      {children}
    </SiteLayout>
  );
}
