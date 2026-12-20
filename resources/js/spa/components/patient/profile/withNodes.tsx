import { Fragment, type ReactNode } from 'react';

/**
 * Puts React nodes where a translated sentence has markers. The sentence comes from one translation key with
 * `:name` style placeholders, so Arabic keeps its own word order; each placeholder is passed as `\u0001key\u0001`
 * and swapped for its node here (a name from the database in <bdi>, a phone number kept left to right).
 */
export function withNodes(text: string, nodes: Record<string, ReactNode>): ReactNode {
  // oxlint-disable-next-line no-control-regex -- U+0001 is the placeholder marker on purpose (see `mark` in profileLogic).
  const parts = text.split(/\u0001(\w+)\u0001/);
  return parts.map((part, index) => (index % 2 === 1 ? <Fragment key={index}>{nodes[part] ?? ''}</Fragment> : part));
}
