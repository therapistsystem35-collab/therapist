import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

export type TimelineTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

const DOT: Record<TimelineTone, string> = {
  neutral: 'bg-muted-foreground',
  primary: 'bg-primary',
  success: 'bg-success',
  warning: 'bg-warning',
  danger: 'bg-destructive',
};

/** Missed / cancelled sit on the end side; completed / scheduled / other stay on the start side. */
function chainSide(tone: TimelineTone): 'start' | 'end' {
  return tone === 'danger' || tone === 'warning' ? 'end' : 'start';
}

/**
 * A vertical history. `layout="rail"` keeps every card on the right of a left rail.
 * `layout="chain"` places cards by status around a center spine from `md` up
 * (start = completed/scheduled, end = missed/cancelled; mobile stays left-rail).
 */
export function Timeline<Item>({
  items,
  renderItem,
  layout = 'rail',
  getTone,
}: {
  items: Item[];
  renderItem: (item: Item, index: number) => ReactNode;
  layout?: 'rail' | 'chain';
  getTone?: (item: Item, index: number) => TimelineTone;
}) {
  if (layout === 'chain') {
    return (
      <ol className="relative mx-auto w-full max-w-5xl">
        {items.length > 1 ? (
          <span
            aria-hidden="true"
            className="pointer-events-none absolute top-3 bottom-3 left-[0.625rem] w-px -translate-x-1/2 bg-border md:left-1/2"
          />
        ) : null}
        {items.map((item, index) => {
          const tone = getTone?.(item, index) ?? 'neutral';
          const startSide = chainSide(tone) === 'start';

          return (
            <li
              key={index}
              className={cn(
                'relative pb-6 ps-8 last:pb-0',
                'md:grid md:grid-cols-2 md:gap-x-10 md:ps-0',
              )}
            >
              <span
                aria-hidden="true"
                className={cn(
                  'absolute top-1.5 left-[0.625rem] z-10 size-2.5 -translate-x-1/2 rounded-full md:left-1/2',
                  DOT[tone],
                )}
              />
              <div
                className={cn(
                  'min-w-0',
                  startSide ? 'md:col-start-1 md:pe-2' : 'md:col-start-2 md:ps-2',
                )}
              >
                {renderItem(item, index)}
              </div>
            </li>
          );
        })}
      </ol>
    );
  }

  return (
    <ol className="grid">
      {items.map((item, index) => {
        const tone = getTone?.(item, index);
        const dotClass = tone === undefined ? 'bg-primary' : DOT[tone];

        return (
          <li key={index} className="grid grid-cols-[1.25rem_minmax(0,1fr)] gap-3">
            <div className="flex flex-col items-center" aria-hidden="true">
              <span className={cn('mt-1.5 size-2.5 rounded-full', dotClass)} />
              {index < items.length - 1 ? <span className="mt-1 w-px flex-1 bg-border" /> : null}
            </div>
            <div className={index < items.length - 1 ? 'pb-6' : undefined}>{renderItem(item, index)}</div>
          </li>
        );
      })}
    </ol>
  );
}
