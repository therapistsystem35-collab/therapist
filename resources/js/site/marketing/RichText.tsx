import { Fragment, type ReactNode } from 'react';

const LTR_SPAN = /<span dir="ltr">([\s\S]*?)<\/span>/g;

/**
 * A translation line that the Blade pages printed raw ({!! !!}). The only markup in
 * lang/{en,ar}/marketing.php is `<span dir="ltr">…</span>` (TheraLink and the email inside
 * Arabic copy), so that one pattern becomes an element and everything else stays text.
 */
export function RichText({ text }: { text: string }) {
  const parts: ReactNode[] = [];
  let last = 0;

  for (const match of text.matchAll(LTR_SPAN)) {
    const index = match.index ?? 0;
    if (index > last) {
      parts.push(text.slice(last, index));
    }
    parts.push(<span key={index} dir="ltr">{match[1]}</span>);
    last = index + match[0].length;
  }

  if (last < text.length) {
    parts.push(text.slice(last));
  }

  return <>{parts.map((part, index) => <Fragment key={index}>{part}</Fragment>)}</>;
}
