import type { ReactNode } from 'react';
import type { SiteChrome } from '../types';
import { SiteFooter } from './SiteFooter';
import { SiteNav } from './SiteNav';

/**
 * The frame of every marketing, blog and site error page: nav, the <main id="main-content"> landmark, footer.
 * The body reads production's tokens and font (spa/styles/site.css); the wrapper is production's sticky-footer column.
 * Like production, <main> takes focus from the skip link on every page but Home.
 */
export function SiteLayout({ links, contact, current = null, children }: SiteChrome & { children?: ReactNode }) {
  return (
    <div id="site-top" className="relative flex min-h-svh flex-col" data-site-layout>
      <SiteNav links={links} current={current} />
      <main id="main-content" tabIndex={current === 'home' ? undefined : -1} className="flex-[1_0_auto]">
        {children}
      </main>
      <SiteFooter links={links} contact={contact} current={current} />
    </div>
  );
}
