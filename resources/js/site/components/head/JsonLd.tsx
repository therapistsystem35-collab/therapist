/** A schema.org node. `@context` is added by JsonLd. */
export type JsonLdNode = { '@type': string } & Record<string, unknown>;

/**
 * JSON for a <script type="application/ld+json"> body, safe to inline: `<`, `>`, `&` and `'`
 * become \u escapes (like PHP's JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS), so a `</script>`
 * inside the data cannot end the element.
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
