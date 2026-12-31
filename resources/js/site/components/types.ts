import type { Locale } from '@/lib/i18n/translator';

/** Pages the site nav and footer link to. */
export type SitePage = 'home' | 'about' | 'blog' | 'policies' | 'contact';

/**
 * Every URL the site chrome needs, built by Laravel (route()) and passed as page props:
 * the React side never builds a public URL itself.
 */
export interface SiteLinks {
  home: string;
  about: string;
  /** Omitted when the blog is hidden for this locale (blog.arabic_enabled). */
  blog?: string | null;
  policies: string;
  contact: string;
  signIn: string;
  /** The current page in each locale (the nav's locale switcher). */
  /** The page in each enabled locale; a locale left out is not offered. */
  locales: Partial<Record<Locale, string>>;
}

/** Footer "Reach us" facts (config/contact.php). */
export interface SiteContact {
  phoneE164: string;
  phoneDisplay: string;
  email: string;
  instagramUrl: string;
}

export interface SiteChrome {
  links: SiteLinks;
  contact: SiteContact;
  /** The page the visitor is on (aria-current in the nav and footer). */
  current?: SitePage | 'sign-in' | null;
  /** Cache-busting version of the favicon files (filemtime on the server). */
  assetVersion?: string;
}
