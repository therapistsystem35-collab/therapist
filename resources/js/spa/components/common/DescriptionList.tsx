import { useCompactAdmin } from '@/lib/kit/adminKit';
import type { ReactNode } from 'react';

export interface DescriptionItem {
  label: ReactNode;
  value: ReactNode;
}

const COLUMNS = {
  1: 'grid-cols-1',
  2: 'grid-cols-1 md:grid-cols-2',
  3: 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3',
  4: 'grid-cols-2 lg:grid-cols-4',
  5: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5',
  6: 'grid-cols-2 md:grid-cols-3 xl:grid-cols-6',
  /** As many columns as fit at least 5rem each, on a 12px gap (a library card's facts). */
  fit: 'grid-cols-[repeat(auto-fit,minmax(5rem,1fr))]',
} as const;

function valueTitle(value: ReactNode): string | undefined {
  if (typeof value === 'string' || typeof value === 'number') {
    return String(value);
  }

  return undefined;
}

/** Key/value block. Props: items, columns. Values truncate so dense rows stay on one line; `wrap` lets them wrap instead. `inline` is one wrapping line of "name value" pairs (a zero-state summary). */
export function DescriptionList({ items, columns = 1, compact = false, wrap = false, inline = false }: { items: DescriptionItem[]; columns?: keyof typeof COLUMNS; compact?: boolean; wrap?: boolean; inline?: boolean }) {
  const dense = useCompactAdmin();
  compact ||= dense;
  wrap ||= dense && columns !== 'fit';
  if (inline) {
    return (
      <dl className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
        {items.map((item, index) => (
          <div key={index} className="flex items-baseline gap-1.5">
            <dt className="text-muted-foreground">{item.label}</dt>
            <dd className="m-0 font-semibold tabular-nums">{item.value}</dd>
          </div>
        ))}
      </dl>
    );
  }

  const wrapping = compact ? '[overflow-wrap:anywhere]' : 'break-words';

  return (
    <dl className={`grid ${compact ? 'gap-x-4 gap-y-2.5' : columns === 'fit' ? 'gap-3' : 'gap-4'} ${COLUMNS[columns]}`}>
      {items.map((item, index) => (
        <div key={index} className="min-w-0">
          <dt className={compact ? 'text-label font-medium text-muted-foreground' : 'truncate text-label text-muted-foreground'}>{item.label}</dt>
          <dd className={`m-0 text-sm ${compact ? 'mt-0.5 font-semibold' : 'mt-1 font-medium'} ${wrap ? wrapping : 'truncate'}`} title={valueTitle(item.value)}>
            {item.value}
          </dd>
        </div>
      ))}
    </dl>
  );
}

/** Each profile section has its own heading and a single row of facts on wide screens. */
export function DescriptionGroup({ title, items }: { title: string; items: DescriptionItem[] }) {
  return (
    <section className="grid gap-2 border-t border-border pt-3 first:border-t-0 first:pt-0 xl:grid-cols-[8rem_minmax(0,1fr)] xl:gap-4">
      <h3 className="m-0 text-sm font-semibold text-primary-ink">{title}</h3>
      <DescriptionList columns={3} compact wrap items={items} />
    </section>
  );
}
