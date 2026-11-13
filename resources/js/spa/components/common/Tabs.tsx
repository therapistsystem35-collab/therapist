import type { ReactNode } from 'react';
import { Tabs as TabsRoot, TabsContent, TabsList, TabsTrigger, tabsListVariants } from '@/components/ui/tabs';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { Badge } from './Badge';
import { useT } from '@/lib/i18n/I18nProvider';

export interface TabItem {
  id: string;
  label: ReactNode;
  hint?: ReactNode;
}

/**
 * Tab row. On a narrow screen the row scrolls sideways. Pass the active panel as
 * `children` so the tabs point at it; a tab row that only filters a list below passes none.
 * Optional `actions` sit on the same row, right-aligned (e.g. case detail tools).
 */
export function Tabs({
  tabs,
  value,
  onChange,
  label,
  actions,
  children,
}: {
  tabs: TabItem[];
  value: string;
  onChange: (id: string) => void;
  label?: string;
  actions?: ReactNode;
  children?: ReactNode;
}) {
  const { t } = useT();
  label ??= t('kit.sections');
  return (
    <TabsRoot value={value} onValueChange={onChange}>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-2">
        <div className="min-w-0 max-w-full overflow-x-auto overflow-y-hidden">
          <TabsList aria-label={label}>
            {tabs.map((tab) => (
              <TabsTrigger key={tab.id} value={tab.id}>
                {tab.label}
                {tab.hint !== undefined && tab.hint !== null && tab.hint !== '' ? <Badge>{tab.hint}</Badge> : null}
              </TabsTrigger>
            ))}
          </TabsList>
        </div>
        {actions !== undefined && actions !== null ? <div className="ms-auto shrink-0">{actions}</div> : null}
      </div>
      {children !== undefined && children !== null ? <TabsContent value={value}>{children}</TabsContent> : null}
    </TabsRoot>
  );
}

export interface TabLinkItem {
  id: string;
  label: ReactNode;
  to: string;
}

/** Same pill row as `ui/tabs` TabsTrigger, but each tab is a page link (record sections). */
const TAB_LINK_CLASS =
  'inline-flex h-[calc(100%-1px)] flex-1 items-center justify-center gap-1.5 rounded-md border border-transparent px-2 py-1 text-sm font-medium whitespace-nowrap text-foreground/60 transition-all hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-1 focus-visible:outline-ring data-[state=active]:bg-background data-[state=active]:text-foreground data-[state=active]:shadow-sm dark:text-muted-foreground dark:hover:text-foreground dark:data-[state=active]:border-input dark:data-[state=active]:bg-input/30 dark:data-[state=active]:text-foreground';

export function TabLinks({ tabs, current, label }: { tabs: TabLinkItem[]; current: string; label?: string }) {
  const { t } = useT();
  label ??= t('kit.sections');
  return (
    <div className="flex max-w-full justify-center overflow-x-auto">
      <nav className={cn(tabsListVariants(), 'h-9')} aria-label={label}>
        {tabs.map((tab) => {
          const active = tab.id === current;
          return (
            <PanelLink
              key={tab.id}
              to={tab.to}
              className={TAB_LINK_CLASS}
              data-state={active ? 'active' : 'inactive'}
              {...(active ? { 'aria-current': 'page' as const } : {})}
            >
              {tab.label}
            </PanelLink>
          );
        })}
      </nav>
    </div>
  );
}
