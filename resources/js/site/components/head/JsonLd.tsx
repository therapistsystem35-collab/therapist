import { jsonLdString, type JsonLdNode } from '@site/head/jsonld';

/** One structured-data block in the page body (the head blocks come from site/head). */
export function JsonLd({ node }: { node: JsonLdNode }) {
  return <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdString(node) }} />;
}
