import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

export interface SectionNavItem {
  id: string;
  label: ReactNode;
  icon?: ReactNode;
}

/**
 * The small sidebar of a settings-style page, held together in one card: one entry per section, the current one marked. A column beside the
 * content on desktop; on a phone it becomes a row that scrolls sideways above it. Entries are buttons that call
 * `onChange`, so the page owns which section shows (and can keep it in the URL).
 */
export function SectionNav({ items, value, onChange, label }: { items: SectionNavItem[]; value: string; onChange: (id: string) => void; label: string }) {
  return (
    <nav aria-label={label} className="max-w-full overflow-x-auto rounded-xl border border-border bg-card p-2 shadow-xs md:sticky md:top-4 md:z-10 md:overflow-visible">
      <ul className="m-0 flex list-none gap-1.5 p-0 md:flex-col">
        {items.map((item) => {
          const current = item.id === value;
          return (
            <li key={item.id} className="shrink-0">
              <button
                type="button"
                aria-current={current ? 'page' : undefined}
                onClick={() => onChange(item.id)}
                className={cn(
                  'flex w-full items-center gap-3 rounded-xl px-4 py-3 text-start text-base font-medium whitespace-nowrap transition-colors',
                  'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                  current ? 'bg-primary/10 font-semibold text-primary' : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                )}
              >
                {item.icon !== undefined && item.icon !== null ? <span aria-hidden="true" className="inline-flex shrink-0 [&_svg:not([class*='size-'])]:size-5">{item.icon}</span> : null}
                <span className="min-w-0 flex-1">{item.label}</span>
              </button>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
