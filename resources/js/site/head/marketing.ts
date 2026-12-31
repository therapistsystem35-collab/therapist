import { createTranslator, type Translator } from '@/lib/i18n/translator';
import { fullCatalog } from '@/lib/i18n/server';
import type { HeadTag } from '@renderer/render/head';
import type { RenderContextValue } from '@renderer/render/context';
import type { MarketingPageProps } from '@site/marketing/schema';
import { HOME_INLINE_SCRIPT } from './homeInlineScript';
import { organizationJsonLd } from './jsonld';
import { ogLocaleOf } from './ogLocale';
import { alternates, ASSETS, favicons, fontPreloads, link, meta, verification } from './tags';

interface Copy {
  title: string;
  description: string;
  ogTitle: string;
  ogDescription: string;
  twitterTitle: string;
  twitterDescription: string;
}

type Page = MarketingPageProps['chrome']['current'];

/** Where each page's copy lives: Home keeps `site.seo.*`, every other page its own `marketing.<page>.*`. */
function copyOf(page: Page, { t }: Translator): Copy {
  if (page === 'home') {
    return {
      title: t('site.seo.title'),
      description: t('site.seo.description'),
      ogTitle: t('site.seo.og_title'),
      ogDescription: t('site.seo.og_description'),
      twitterTitle: t('site.seo.twitter_title'),
      twitterDescription: t('site.seo.twitter_description'),
    };
  }

  return {
    title: t(`marketing.${page}.meta_title`),
    description: t(`marketing.${page}.meta_description`),
    ogTitle: t(`marketing.${page}.og_title`),
    ogDescription: t(`marketing.${page}.og_description`),
    twitterTitle: t(`marketing.${page}.twitter_title`),
    twitterDescription: t(`marketing.${page}.twitter_description`),
  };
}

/**
 * The head of a marketing page, in production's tag order for that page (prod-head/): the groups below
 * are the same tags in a different order per page. Home also carries its structured data and inline script.
 */
export function marketingHead({ chrome, seo }: MarketingPageProps, ctx: RenderContextValue): HeadTag[] {
  const translator = createTranslator(ctx.locale, fullCatalog(ctx.locale));
  const { t } = translator;
  const page = chrome.current;
  const copy = copyOf(page, translator);
  const others = Object.keys(seo.alternates).filter((code) => code !== 'x-default' && code !== ctx.locale);

  const verify = verification(seo.verification);
  const themeColor = meta({ name: 'theme-color', content: seo.themeColor });
  const title: HeadTag = { type: 'title', text: copy.title };
  const description = meta({ name: 'description', content: copy.description });
  const canonical = link({ rel: 'canonical', href: seo.canonical });
  const hreflang = alternates(seo.alternates);
  const openGraph = [
    meta({ property: 'og:type', content: 'website' }),
    meta({ property: 'og:title', content: copy.ogTitle }),
    meta({ property: 'og:description', content: copy.ogDescription }),
    meta({ property: 'og:url', content: seo.canonical }),
    meta({ property: 'og:locale', content: ogLocaleOf(ctx.locale) }),
    ...others.map((code) => meta({ property: 'og:locale:alternate', content: ogLocaleOf(code) })),
    meta({ property: 'og:site_name', content: seo.siteName }),
    meta({ property: 'og:image', content: seo.image.url }),
    meta({ property: 'og:image:width', content: String(seo.image.width) }),
    meta({ property: 'og:image:height', content: String(seo.image.height) }),
  ];
  const twitter = [
    meta({ name: 'twitter:card', content: 'summary_large_image' }),
    meta({ name: 'twitter:title', content: copy.twitterTitle }),
    meta({ name: 'twitter:description', content: copy.twitterDescription }),
    meta({ name: 'twitter:image', content: seo.image.url }),
  ];
  const organization: HeadTag = {
    type: 'jsonld',
    node: organizationJsonLd({ name: t('site.seo.organization_name'), url: seo.siteUrl, logo: seo.logoUrl, sameAs: seo.sameAs }),
  };
  const icons = favicons(seo.icons);
  const fonts = fontPreloads(seo.fonts);
  const base: HeadTag[] = [meta({ charset: 'utf-8' }), meta({ name: 'viewport', content: 'width=device-width, initial-scale=1' }), ...verify, themeColor, title];

  switch (page) {
    case 'home':
      return [
        ...base,
        description,
        canonical,
        ...hreflang,
        ...openGraph,
        ...twitter,
        ...icons,
        ...fonts,
        ...seo.preloadImages.map(({ href, type }) => link({ rel: 'preload', href, as: 'image', type })),
        ASSETS,
        {
          type: 'jsonld',
          node: {
            '@type': 'SoftwareApplication',
            name: t('site.seo.schema_name'),
            url: seo.canonical,
            description: t('site.seo.schema_description'),
            applicationCategory: t('site.seo.schema_application_category'),
            operatingSystem: t('site.seo.schema_operating_system'),
            inLanguage: ctx.locale,
          },
        },
        organization,
        {
          type: 'jsonld',
          node: {
            '@type': 'WebSite',
            name: t('site.entity.name'),
            url: seo.siteUrl,
            inLanguage: [ctx.locale, ...others],
            description: t('site.entity.one_line'),
            publisher: { '@type': 'Organization', name: t('site.seo.organization_name'), url: seo.siteUrl },
          },
        },
        { type: 'inlineScript', code: HOME_INLINE_SCRIPT },
      ];
    case 'policies':
      return [...base, description, ...openGraph, ...twitter, canonical, ...hreflang, organization, ...icons, ...fonts, ASSETS];
    default:
      // About and Contact.
      return [...base, ...icons, description, ...openGraph, ...twitter, canonical, ...hreflang, organization, ...fonts, ASSETS];
  }
}
