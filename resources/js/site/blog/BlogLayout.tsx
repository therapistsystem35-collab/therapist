import type { ReactNode } from 'react';
import type { JsonLdNode } from '@site/components/head/JsonLd';
import { SiteLayout } from '@site/components/layout/SiteLayout';
import { BlogHead } from './BlogHead';
import type { BlogHeadProps, SiteChromeProps } from './schema';

/** Every blog page: the site frame (nav, main, footer) and the blog head. */
export function BlogLayout({ chrome, head, jsonLd, children }: { chrome: SiteChromeProps; head: BlogHeadProps; jsonLd: JsonLdNode[]; children?: ReactNode }) {
  return (
    <SiteLayout links={chrome.links} contact={chrome.contact} current={chrome.current} assetVersion={chrome.assetVersion}>
      <BlogHead head={head} jsonLd={jsonLd} chrome={chrome} />
      {children}
    </SiteLayout>
  );
}

/** The blog's content column (`.tl-blog-container`), with the section rhythm above and below. */
export function BlogContainer({ children }: { children?: ReactNode }) {
  return <div className="mx-auto grid w-[min(100%_-_2.5rem,72rem)] gap-8 py-section-sm">{children}</div>;
}

/** A visible results heading inside the content column ("Results for …"). */
export function ResultsTitle({ children }: { children?: ReactNode }) {
  return <h2 className="text-title font-bold tracking-tight">{children}</h2>;
}
