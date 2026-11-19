import type { ReactNode } from 'react';

const TONE = {
  strong: 'font-semibold text-foreground',
  success: 'font-semibold text-success-soft-foreground',
  plain: 'font-semibold',
} as const;

export type CountLineItem = { key: string; tone: keyof typeof TONE; text: ReactNode };

/**
 * A line of totals joined by middots, as the Filament patients header draws it ("12 patients · 9 open · 3 closed").
 * Each total takes a tone: `strong` (foreground), `success` (the open count) or `plain` (inherits the line color).
 */
export function CountLine({ items }: { items: CountLineItem[] }) {
  return (
    <span>
      {items.map((item, index) => (
        <span key={item.key}>
          {index > 0 ? <>{' '}<span aria-hidden="true">·</span>{' '}</> : null}
          <span className={TONE[item.tone]}>{item.text}</span>
        </span>
      ))}
    </span>
  );
}
