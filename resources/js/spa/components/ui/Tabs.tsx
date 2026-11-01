import { useId, type ReactNode } from 'react';
import { cn } from '../../lib/cn';

export interface TabItem {
  id: string;
  label: ReactNode;
  hint?: ReactNode;
}

/**
 * Tabs — `nav.tm-settings-tabs` / `button.tm-settings-tab.is-active`.
 * On a narrow screen the row scrolls sideways, which is the existing settings rule.
 */
export function Tabs({
  tabs,
  value,
  onChange,
  label = 'Sections',
  className,
}: {
  tabs: TabItem[];
  value: string;
  onChange: (id: string) => void;
  label?: string;
  className?: string;
}) {
  const baseId = useId();

  return (
    <nav className={cn('tm-settings-tabs', className)} role="tablist" aria-label={label}>
      {tabs.map((tab) => {
        const selected = tab.id === value;
        return (
          <button
            key={tab.id}
            type="button"
            role="tab"
            id={`${baseId}-${tab.id}`}
            className={cn('tm-settings-tab', selected && 'is-active')}
            aria-selected={selected ? 'true' : 'false'}
            tabIndex={selected ? 0 : -1}
            onClick={() => onChange(tab.id)}
          >
            <span className="tm-settings-tab__text">
              <span className="tm-settings-tab__label">{tab.label}</span>
              {tab.hint !== undefined && <span className="tm-settings-tab__hint">{tab.hint}</span>}
            </span>
          </button>
        );
      })}
    </nav>
  );
}
