import type { ReactNode } from 'react';

/** A titled key for colours, types, or icons used on a page. */
export function LegendGroup({ title, items }: { title: ReactNode; items: { key: string; label: ReactNode }[] }) {
  return (
    <div className="grid gap-1">
      <p className="text-label font-medium text-muted-foreground">{title}</p>
      <ul className="grid gap-1 text-control text-foreground">
        {items.map((item) => (
          <li key={item.key} className="flex items-center gap-2">{item.label}</li>
        ))}
      </ul>
    </div>
  );
}
