import { useMemo } from 'react';
import { cn } from '../../lib/cn';

/**
 * Renders server-rendered svg markup from the shell payload as a real svg element,
 * and merges the size classes passed in with the classes already on that svg.
 */
const cache = new Map<string, { attrs: Record<string, string>; className: string; inner: string } | null>();

function toReactAttr(name: string): string {
  if (name.startsWith('data-') || name.startsWith('aria-')) {
    return name;
  }
  return name.replace(/[-:]([a-z])/g, (_, char: string) => char.toUpperCase());
}

function parse(svg: string) {
  if (cache.has(svg)) {
    return cache.get(svg) ?? null;
  }
  const doc = new DOMParser().parseFromString(svg, 'image/svg+xml');
  const root = doc.documentElement;
  if (!root || root.nodeName.toLowerCase() !== 'svg') {
    cache.set(svg, null);
    return null;
  }
  const attrs: Record<string, string> = {};
  let className = '';
  for (const attr of Array.from(root.attributes)) {
    if (attr.name === 'class') {
      className = attr.value;
    } else {
      attrs[toReactAttr(attr.name)] = attr.value;
    }
  }
  const parsed = { attrs, className, inner: root.innerHTML };
  cache.set(svg, parsed);
  return parsed;
}

export function RawSvg({ svg, className }: { svg: string | null | undefined; className?: string }) {
  const parsed = useMemo(() => (svg ? parse(svg) : null), [svg]);
  if (!parsed) {
    return null;
  }
  return <svg {...parsed.attrs} className={cn(parsed.className, className)} dangerouslySetInnerHTML={{ __html: parsed.inner }} />;
}
