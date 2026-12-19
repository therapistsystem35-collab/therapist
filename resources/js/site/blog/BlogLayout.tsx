import type { ReactNode } from 'react';
import { SiteLayout } from '@site/components/layout/SiteLayout';
import type { SiteChromeProps } from './schema';

/**
 * Every blog page: the site frame (nav, main, footer) and production's `.tl-blog-main` column. Its head is
 * built by site/head/blog.ts; the `tl-blog-page` body class comes from the registry entry's `document`.
 */
export function BlogLayout({ chrome, children }: { chrome: SiteChromeProps; children?: ReactNode }) {
  return (
    <SiteLayout links={chrome.links} contact={chrome.contact} current={chrome.current}>
      <div className="tl-blog-main tl-support-background">{children}</div>
    </SiteLayout>
  );
}

/** The blog's content column (`.tl-blog-container`): min(100%, 1220px) with production's gutter. */
export function BlogContainer({ className = '', children }: { className?: string; children?: ReactNode }) {
  return <div className={`tl-blog-container ${className}`.trim()}>{children}</div>;
}
