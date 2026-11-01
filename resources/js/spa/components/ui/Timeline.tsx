import type { ReactNode } from 'react';

/** A vertical history. Props: items, renderItem. The rail belongs to the component. */
export function Timeline<Item>({ items, renderItem }: { items: Item[]; renderItem: (item: Item, index: number) => ReactNode }) {
  return (
    <ol className="grid">
      {items.map((item, index) => (
        <li key={index} className="grid grid-cols-[1.25rem_minmax(0,1fr)] gap-3">
          <div className="flex flex-col items-center" aria-hidden="true">
            <span className="mt-1.5 size-2.5 rounded-full bg-primary" />
            {index < items.length - 1 ? <span className="mt-1 w-px flex-1 bg-border" /> : null}
          </div>
          <div className={index < items.length - 1 ? 'pb-6' : undefined}>{renderItem(item, index)}</div>
        </li>
      ))}
    </ol>
  );
}
