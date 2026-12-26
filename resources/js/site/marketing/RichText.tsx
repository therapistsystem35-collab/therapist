import { Fragment, type ReactNode } from 'react';

const INLINE_MARKUP = /<span dir="ltr">([\s\S]*?)<\/span>|<strong>([\s\S]*?)<\/strong>/g;

/** Only render the inline direction and emphasis tags used in the marketing translations. */
export function RichText({ text }: { text: string }) {
  const parts: ReactNode[] = [];
  let last = 0;

  for (const match of text.matchAll(INLINE_MARKUP)) {
    const index = match.index ?? 0;
    if (index > last) {
      parts.push(text.slice(last, index));
    }
    parts.push(match[2] !== undefined ? <strong>{match[2]}</strong> : <span dir="ltr">{match[1]}</span>);
    last = index + match[0].length;
  }

  if (last < text.length) {
    parts.push(text.slice(last));
  }

  return <>{parts.map((part, index) => <Fragment key={index}>{part}</Fragment>)}</>;
}
