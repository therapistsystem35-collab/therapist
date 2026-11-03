import type { Locale } from '@/lib/i18n/translator';

export interface SeoImage {
  url: string;
  width?: number | null;
  height?: number | null;
}

export interface SeoProps {
  title: string;
  description: string;
  canonical: string;
  locale: Locale;
  siteName: string;
  /** hreflang → URL, including `x-default` when there is one. */
  alternates?: Record<string, string>;
  robots?: string;
  type?: 'website' | 'article';
  image?: SeoImage | null;
}

/**
 * The page head facts (components/blog-seo-head): title, description, robots, canonical,
 * hreflang, Open Graph and Twitter. React 19 hoists these elements into <head>.
 */
export function Seo({ title, description, canonical, locale, siteName, alternates = {}, robots = 'index,follow', type = 'website', image = null }: SeoProps) {
  return (
    <>
      <title>{title}</title>
      <meta name="description" content={description} />
      <meta name="robots" content={robots} />
      <link rel="canonical" href={canonical} />
      {Object.entries(alternates).map(([language, url]) => (
        <link key={language} rel="alternate" hrefLang={language} href={url} />
      ))}
      <meta property="og:type" content={type} />
      <meta property="og:title" content={title} />
      <meta property="og:description" content={description} />
      <meta property="og:url" content={canonical} />
      <meta property="og:locale" content={locale === 'ar' ? 'ar_LB' : 'en_US'} />
      <meta property="og:site_name" content={siteName} />
      {image ? <meta property="og:image" content={image.url} /> : null}
      {image?.width ? <meta property="og:image:width" content={String(image.width)} /> : null}
      {image?.height ? <meta property="og:image:height" content={String(image.height)} /> : null}
      <meta name="twitter:card" content={image ? 'summary_large_image' : 'summary'} />
      <meta name="twitter:title" content={title} />
      <meta name="twitter:description" content={description} />
      {image ? <meta name="twitter:image" content={image.url} /> : null}
    </>
  );
}
