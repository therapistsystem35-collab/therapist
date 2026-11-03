import { useId, type ReactNode } from 'react';
import { PanelLink } from '@/lib/navigation/PanelLink';

export interface TabItem {
  id: string;
  label: ReactNode;
  hint?: ReactNode;
}

/** Tab row. On a narrow screen the row scrolls sideways. */
export function Tabs({
  tabs,
  value,
  onChange,
  label = 'Sections',
}: {
  tabs: TabItem[];
  value: string;
  onChange: (id: string) => void;
  label?: string;
}) {
  const baseId = useId();

  return (
    <nav className="flex gap-1 overflow-x-auto border-b border-border" role="tablist" aria-label={label}>
      {tabs.map((tab) => {
        const selected = tab.id === value;
        return (
          <button
            key={tab.id}
            type="button"
            role="tab"
            id={`${baseId}-${tab.id}`}
            className={`-mb-px shrink-0 border-b-2 px-3 py-2 text-control ${selected ? 'border-primary font-semibold text-primary' : 'border-transparent text-muted-foreground'}`}
            aria-selected={selected ? 'true' : 'false'}
            tabIndex={selected ? 0 : -1}
            onClick={() => onChange(tab.id)}
          >
            <span className="flex flex-col items-start">
              <span>{tab.label}</span>
              {tab.hint !== undefined && <span className="text-label text-muted-foreground">{tab.hint}</span>}
            </span>
          </button>
        );
      })}
    </nav>
  );
}

export interface TabLinkItem {
  id: string;
  label: ReactNode;
  to: string;
}

/** Same row as Tabs, but each tab is a page link (record sections). */
export function TabLinks({ tabs, current, label = 'Sections' }: { tabs: TabLinkItem[]; current: string; label?: string }) {
  return (
    <nav className="flex gap-1 overflow-x-auto border-b border-border" aria-label={label}>
      {tabs.map((tab) => {
        const active = tab.id === current;
        return (
          <PanelLink
            key={tab.id}
            to={tab.to}
            className={`-mb-px shrink-0 border-b-2 px-3 py-2 text-control ${active ? 'border-primary font-semibold text-primary' : 'border-transparent text-muted-foreground hover:text-foreground'}`}
            {...(active ? { 'aria-current': 'page' as const } : {})}
          >
            {tab.label}
          </PanelLink>
        );
      })}
    </nav>
  );
}
