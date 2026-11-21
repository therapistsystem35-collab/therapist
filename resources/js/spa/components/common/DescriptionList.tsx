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
} as const;

function valueTitle(value: ReactNode): string | undefined {
  if (typeof value === 'string' || typeof value === 'number') {
    return String(value);
  }

  return undefined;
}

/** Key/value block. Props: items, columns. Values truncate so dense rows stay on one line; `wrap` lets them wrap instead. */
export function DescriptionList({ items, columns = 1, wrap = false }: { items: DescriptionItem[]; columns?: 1 | 2 | 3 | 4 | 5 | 6; wrap?: boolean }) {
  return (
    <dl className={`grid gap-4 ${COLUMNS[columns]}`}>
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
