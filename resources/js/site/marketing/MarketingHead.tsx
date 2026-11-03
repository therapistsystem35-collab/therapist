import { useLocale } from '@/lib/i18n/I18nProvider';
import type { MarketingSeo } from './schema';

export interface MarketingHeadCopy {
  title: string;
  description: string;
  ogTitle: string;
  ogDescription: string;
  twitterTitle: string;
  twitterDescription: string;
}

/**
 * The head the Blade marketing pages printed: verification, theme color, title, description,
 * canonical, hreflang, Open Graph (with the alternate locale), Twitter, and the font preloads.
 * No robots tag (the pages are indexable by default). React 19 hoists these into <head>.
 */
export function MarketingHead({ seo, copy }: { seo: MarketingSeo; copy: MarketingHeadCopy }) {
  const { locale } = useLocale();
  const ogLocale = locale === 'ar' ? 'ar_SA' : 'en_US';
  const ogAlternate = locale === 'ar' ? 'en_US' : 'ar_SA';

  return (
    <>
      {seo.verification.google ? <meta name="google-site-verification" content={seo.verification.google} /> : null}
      {seo.verification.bing ? <meta name="msvalidate.01" content={seo.verification.bing} /> : null}
      <meta name="theme-color" content={seo.themeColor} />
      <title>{copy.title}</title>
      <meta name="description" content={copy.description} />
      <link rel="canonical" href={seo.canonical} />
      {Object.entries(seo.alternates).map(([language, url]) => (
        <link key={language} rel="alternate" hrefLang={language} href={url} />
      ))}
      <meta property="og:type" content="website" />
      <meta property="og:title" content={copy.ogTitle} />
      <meta property="og:description" content={copy.ogDescription} />
      <meta property="og:url" content={seo.canonical} />
      <meta property="og:locale" content={ogLocale} />
      <meta property="og:locale:alternate" content={ogAlternate} />
      <meta property="og:site_name" content={seo.siteName} />
      <meta property="og:image" content={seo.image.url} />
      <meta property="og:image:width" content={String(seo.image.width)} />
      <meta property="og:image:height" content={String(seo.image.height)} />
      <meta name="twitter:card" content="summary_large_image" />
      <meta name="twitter:title" content={copy.twitterTitle} />
      <meta name="twitter:description" content={copy.twitterDescription} />
      <meta name="twitter:image" content={seo.image.url} />
      {seo.fonts.map((href) => (
        <link key={href} rel="preload" href={href} as="font" type="font/woff2" crossOrigin="" />
      ))}
    </>
  );
}
