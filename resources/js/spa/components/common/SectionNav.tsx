import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

export interface SectionNavItem {
  id: string;
  label: ReactNode;
  icon?: ReactNode;
}

/**
 * The small sidebar of a settings-style page: one entry per section, the current one marked. A column beside the
 * content on desktop; on a phone it becomes a row that scrolls sideways above it. Entries are buttons that call
 * `onChange`, so the page owns which section shows (and can keep it in the URL).
 */
export function SectionNav({ items, value, onChange, label }: { items: SectionNavItem[]; value: string; onChange: (id: string) => void; label: string }) {
  return (
    <nav aria-label={label} className="max-w-full overflow-x-auto md:overflow-visible">
      <ul className="m-0 flex list-none gap-1 p-0 md:flex-col">
        {items.map((item) => {
          const current = item.id === value;
          return (
            <li key={item.id} className="shrink-0">
              <button
                type="button"
                aria-current={current ? 'page' : undefined}
                onClick={() => onChange(item.id)}
                className={cn(
                  'flex w-full items-center gap-2 rounded-md px-3 py-2 text-start text-sm font-medium whitespace-nowrap transition-colors',
                  'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                  current ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground',
                )}
              >
                {item.icon !== undefined && item.icon !== null ? <span aria-hidden="true" className="inline-flex shrink-0 [&_svg:not([class*='size-'])]:size-4">{item.icon}</span> : null}
                {item.label}
              </button>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
