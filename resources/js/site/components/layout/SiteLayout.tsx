import type { ReactNode } from 'react';
import type { SiteChrome } from '../types';
import { SiteFooter } from './SiteFooter';
import { SiteNav } from './SiteNav';

/**
 * The frame of every marketing, blog and site error page (layouts/blog + the public partials):
 * favicon links (React hoists them into <head>), nav, the <main id="main-content"> landmark, footer.
 * The document root carries data-portal="site" (SpaDocument), which sets the site tokens.
 */
export function SiteLayout({ links, contact, current = null, assetVersion, children }: SiteChrome & { children?: ReactNode }) {
  const version = assetVersion ? `?v=${encodeURIComponent(assetVersion)}` : '';

  return (
    <>
      <link rel="icon" type="image/x-icon" href={`/favicon.ico${version}`} sizes="any" />
      <link rel="icon" type="image/png" href={`/favicon-32x32.png${version}`} sizes="32x32" />
      <link rel="apple-touch-icon" href={`/apple-touch-icon.png${version}`} />

      <div className="flex min-h-screen flex-col bg-site-surface font-sans text-foreground" data-site-layout>
        <SiteNav links={links} current={current} />
        <main id="main-content" tabIndex={-1} className="flex-1 focus:outline-none">
          {children}
        </main>
        <SiteFooter links={links} contact={contact} current={current} />
      </div>
    </>
  );
}
