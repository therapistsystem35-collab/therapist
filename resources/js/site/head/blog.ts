import type { RenderContextValue } from '@renderer/render/context';
import type { HeadTag } from '@renderer/render/head';
import { ogLocaleOf } from './ogLocale';
import type { BlogArticleProps, BlogIndexProps } from '@site/blog/schema';
import { organizationJsonLd } from './jsonld';
import { alternates, ASSETS, favicons, fontPreloads, link, meta, verification } from './tags';

/**
 * The head of a blog page, in production's tag order (prod-head/en_blog): the page facts, the Organization
 * block, the page's own structured data, favicons, the RSS link and the font preloads.
 */
export function blogHead({ chrome, head, jsonLd }: Pick<BlogIndexProps | BlogArticleProps, 'chrome' | 'head' | 'jsonLd'>, ctx: RenderContextValue): HeadTag[] {
  const { image } = head;

  return [
    meta({ charset: 'utf-8' }),
    meta({ name: 'viewport', content: 'width=device-width, initial-scale=1' }),
    meta({ name: 'theme-color', content: head.themeColor }),
    ...verification(head.verification),
    { type: 'title', text: head.title },
    meta({ name: 'description', content: head.description }),
    meta({ name: 'robots', content: head.robots }),
    link({ rel: 'canonical', href: head.canonical }),
    ...alternates(head.alternates),
    meta({ property: 'og:type', content: head.type }),
    meta({ property: 'og:title', content: head.title }),
    meta({ property: 'og:description', content: head.description }),
    meta({ property: 'og:url', content: head.canonical }),
    meta({ property: 'og:locale', content: ogLocaleOf(ctx.locale, 'blog') }),
    meta({ property: 'og:site_name', content: chrome.siteName }),
    ...(image ? [meta({ property: 'og:image', content: image.url })] : []),
    ...(image?.width ? [meta({ property: 'og:image:width', content: String(image.width) })] : []),
    ...(image?.height ? [meta({ property: 'og:image:height', content: String(image.height) })] : []),
    meta({ name: 'twitter:card', content: image ? 'summary_large_image' : 'summary' }),
    meta({ name: 'twitter:title', content: head.title }),
    meta({ name: 'twitter:description', content: head.description }),
    ...(image ? [meta({ name: 'twitter:image', content: image.url })] : []),
    { type: 'jsonld', node: organizationJsonLd(chrome.organization) },
    ...jsonLd.map((node): HeadTag => ({ type: 'jsonld', node: node as { '@type': string } })),
    ...favicons(head.icons),
    link({ rel: 'alternate', type: 'application/rss+xml', title: head.feed.title, href: head.feed.url }),
    ...fontPreloads(head.fonts),
    ASSETS,
  ];
}
