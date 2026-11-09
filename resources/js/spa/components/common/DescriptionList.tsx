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
  6: 'grid-cols-2 md:grid-cols-3 xl:grid-cols-6',
} as const;

/** Key/value block. Props: items, columns. */
export function DescriptionList({ items, columns = 1 }: { items: DescriptionItem[]; columns?: 1 | 2 | 3 | 4 | 6 }) {
  return (
    <dl className={`grid gap-4 ${COLUMNS[columns]}`}>
      {items.map((item, index) => (
        <div key={index} className="min-w-0">
          <dt className="text-label text-muted-foreground">{item.label}</dt>
          <dd className="m-0 mt-1 text-sm font-medium">{item.value}</dd>
        </div>
      ))}
    </dl>
  );
}
