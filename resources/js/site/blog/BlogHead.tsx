import { useLocale } from '@/lib/i18n/I18nProvider';
import { JsonLd, organizationJsonLd, type JsonLdNode } from '@site/components/head/JsonLd';
import { Seo } from '@site/components/head/Seo';
import type { BlogHeadProps, SiteChromeProps } from './schema';

/**
 * The head of a blog page, as layouts/blog + components/blog-seo-head printed it: verification,
 * theme color, the Seo facts, the RSS link, the font preloads, the page's structured data and the
 * Organization block. React 19 hoists the tags into <head>.
 */
export function BlogHead({ head, jsonLd, chrome }: { head: BlogHeadProps; jsonLd: JsonLdNode[]; chrome: SiteChromeProps }) {
  const { locale } = useLocale();

  return (
    <>
      {head.verification.google ? <meta name="google-site-verification" content={head.verification.google} /> : null}
      {head.verification.bing ? <meta name="msvalidate.01" content={head.verification.bing} /> : null}
      <meta name="theme-color" content={head.themeColor} />
      <Seo
        title={head.title}
        description={head.description}
        canonical={head.canonical}
        locale={locale}
        siteName={chrome.siteName}
        alternates={head.alternates}
        robots={head.robots}
        type={head.type}
        image={head.image}
      />
      <link rel="alternate" type="application/rss+xml" title={head.feed.title} href={head.feed.url} />
      {head.fonts.map((href) => (
        <link key={href} rel="preload" href={href} as="font" type="font/woff2" crossOrigin="" />
      ))}
      {jsonLd.map((node, index) => (
        <JsonLd key={`${node['@type']}-${index}`} node={node} />
      ))}
      <JsonLd node={organizationJsonLd(chrome.organization)} />
    </>
  );
}
