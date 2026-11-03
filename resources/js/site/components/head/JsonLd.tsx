/** A schema.org node. `@context` is added by JsonLd. */
export type JsonLdNode = { '@type': string } & Record<string, unknown>;

/**
 * JSON for a <script type="application/ld+json"> body, safe to inline: `<`, `>`, `&` and `'`
 * become \u escapes (same as JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS in
 * components/blog-json-ld), so a `</script>` inside the data cannot end the element.
 */
export function jsonLdString(node: JsonLdNode): string {
  return JSON.stringify({ '@context': 'https://schema.org', ...node }, (_key, value: unknown) => (value === null ? undefined : value))
    .replace(/</g, '\\u003c')
    .replace(/>/g, '\\u003e')
    .replace(/&/g, '\\u0026')
    .replace(/'/g, '\\u0027')
    .replace(/\u2028/g, '\\u2028')
    .replace(/\u2029/g, '\\u2029');
}

/** One structured-data block. Null and undefined values are left out of the JSON. */
export function JsonLd({ node }: { node: JsonLdNode }) {
  return <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdString(node) }} />;
}

export function organizationJsonLd({ name, url, logo, sameAs = [] }: { name: string; url: string; logo: string; sameAs?: string[] }): JsonLdNode {
  return { '@type': 'Organization', name, url, logo, sameAs: sameAs.length > 0 ? sameAs : undefined };
}

export function webSiteJsonLd({ name, url, inLanguage }: { name: string; url: string; inLanguage: string }): JsonLdNode {
  return { '@type': 'WebSite', name, url, inLanguage };
}

export interface BreadcrumbEntry {
  name: string;
  url: string;
}

export function breadcrumbJsonLd(items: BreadcrumbEntry[]): JsonLdNode {
  return {
    '@type': 'BreadcrumbList',
    itemListElement: items.map((item, index) => ({ '@type': 'ListItem', position: index + 1, name: item.name, item: item.url })),
  };
}

export function collectionPageJsonLd({
  name,
  description,
  url,
  inLanguage,
  items,
}: {
  name: string;
  description: string;
  url: string;
  inLanguage: string;
  items: { name: string; url: string }[];
}): JsonLdNode {
  return {
    '@type': 'CollectionPage',
    name,
    description,
    url,
    inLanguage,
    mainEntity: {
      '@type': 'ItemList',
      numberOfItems: items.length,
      itemListElement: items.map((item, index) => ({ '@type': 'ListItem', position: index + 1, url: item.url, name: item.name })),
    },
  };
}

export interface BlogPostingInput {
  headline: string;
  description: string;
  url: string;
  inLanguage: string;
  image?: { url: string; width: number; height: number } | null;
  datePublished?: string | null;
  dateModified?: string | null;
  author: string;
  publisher: { id: string; name: string; url: string; description: string; sameAs: string[] };
  section?: string | null;
}

export function blogPostingJsonLd(post: BlogPostingInput): JsonLdNode {
  return {
    '@type': 'BlogPosting',
    headline: post.headline,
    description: post.description,
    image: post.image ? { '@type': 'ImageObject', url: post.image.url, width: post.image.width, height: post.image.height } : null,
    datePublished: post.datePublished ?? null,
    dateModified: post.dateModified ?? null,
    author: { '@type': 'Person', name: post.author },
    publisher: {
      '@type': 'Organization',
      '@id': post.publisher.id,
      name: post.publisher.name,
      url: post.publisher.url,
      description: post.publisher.description,
      sameAs: post.publisher.sameAs,
    },
    inLanguage: post.inLanguage,
    mainEntityOfPage: { '@type': 'WebPage', '@id': post.url },
    articleSection: post.section ?? null,
  };
}
