import type { ReactNode } from 'react';

export interface PrintDescriptionItem {
  key: string;
  label: ReactNode;
  value: ReactNode;
}

/** Label / value rows (patient details, case facts), one or two columns. */
export function PrintDescriptionList({ items, columns = 1 }: { items: PrintDescriptionItem[]; columns?: 1 | 2 }) {
  return (
    <dl className={`grid gap-x-6 gap-y-1.5 text-print-table ${columns === 2 ? 'grid-cols-2' : 'grid-cols-1'}`}>
      {items.map((item) => (
        <div key={item.key} className="grid grid-cols-[9rem_1fr] gap-2 break-inside-avoid">
          <dt className="text-muted-foreground">{item.label}</dt>
          <dd className="text-foreground">{item.value}</dd>
        </div>
      ))}
    </dl>
  );
}
