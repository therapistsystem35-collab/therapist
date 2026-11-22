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
export function DescriptionList({ items, columns = 1, wrap = false, inline = false }: { items: DescriptionItem[]; columns?: keyof typeof COLUMNS; wrap?: boolean; inline?: boolean }) {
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

  return (
    <dl className={`grid ${columns === 'fit' ? 'gap-3' : 'gap-4'} ${COLUMNS[columns]}`}>
      {items.map((item, index) => (
        <div key={index} className="min-w-0">
          <dt className="truncate text-label text-muted-foreground">{item.label}</dt>
          <dd className={`m-0 mt-1 text-sm font-medium ${wrap ? 'break-words' : 'truncate'}`} title={valueTitle(item.value)}>
            {item.value}
          </dd>
        </div>
      ))}
    </dl>
  );
}

/** A titled group of key/value pairs: the title in a 12rem column beside the pairs from 1024px, above them on a phone; groups after the first get a rule above. */
export function DescriptionGroup({ title, items }: { title: string; items: DescriptionItem[] }) {
  return (
    <section className="grid gap-3 border-t border-border pt-4 first:border-t-0 first:pt-0 lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-6">
      <h3 className="m-0 text-sm font-semibold text-foreground">{title}</h3>
      <DescriptionList columns={2} wrap items={items} />
    </section>
  );
}
