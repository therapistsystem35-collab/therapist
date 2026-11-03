import type { ReactNode } from 'react';

export interface FeatureItem {
  key: string;
  icon?: ReactNode;
  title: ReactNode;
  copy: ReactNode;
}

/** A grid of feature cards (icon, title, copy), two or three across. */
export function FeatureGrid({ items, columns = 3 }: { items: FeatureItem[]; columns?: 2 | 3 }) {
  return (
    <ul className={`grid gap-5 sm:grid-cols-2 ${columns === 3 ? 'lg:grid-cols-3' : ''}`}>
      {items.map((item) => (
        <li key={item.key} className="grid content-start gap-3 rounded-xl border border-border bg-card p-section-sm shadow-card">
          {item.icon !== undefined ? (
            <span className="flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary" aria-hidden="true">
              {item.icon}
            </span>
          ) : null}
          <h3 className="text-lg font-semibold">{item.title}</h3>
          <p className="text-control text-muted-foreground">{item.copy}</p>
        </li>
      ))}
    </ul>
  );
}
