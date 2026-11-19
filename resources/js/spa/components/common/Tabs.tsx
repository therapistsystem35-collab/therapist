import type { ReactNode } from 'react';
import { Tabs as TabsRoot, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { Badge } from './Badge';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';

export interface TabItem {
  id: string;
  label: ReactNode;
  hint?: ReactNode;
}

/*
 * `appearance="record"`: the physio patient record pages' full-width tab bar (Filament .mh-tabs on
 * Health Profile, .pp-tabs on Subjective Info; public/css/filament/Physio/Patient/patientMedicalHistory.css
 * and mobile-flow.css on origin/main). A white bordered bar, 12px radius, 4px padding and gap; tabs share
 * the width (flex 1 1 auto), 13px medium muted, 8px radius, 10px 14px; hover band fill; active is the
 * clinical blue soft fill with a 1px inset 28% blue ring, ink text, semibold. Under 1024px the tabs wrap
 * (flex 1 1 130px, 44px tall, 14px, 6px gap); under 768px the bar pads 3px and tabs 8px 10px.
 */
const RECORD_ROOT = 'gap-0';
const RECORD_LIST =
  'flex h-auto w-full min-w-0 flex-wrap items-stretch justify-start gap-1 rounded-lg border border-border bg-card p-1 group-data-[orientation=horizontal]/tabs:h-auto max-lg:gap-1.5 max-md:p-[3px]';
const RECORD_TRIGGER =
  'h-auto min-w-0 flex-[1_1_auto] rounded-sm border-0 px-3.5 py-2.5 text-[13px] font-medium text-record-tab-foreground transition-[background-color,color] duration-150 ease-in-out hover:text-control-foreground focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary focus-visible:ring-0 data-[state=inactive]:hover:bg-band data-[state=active]:bg-primary-soft data-[state=active]:font-semibold data-[state=active]:text-primary-ink data-[state=active]:inset-ring data-[state=active]:inset-ring-primary/28 group-data-[variant=default]/tabs-list:data-[state=active]:shadow-none dark:data-[state=active]:border-transparent dark:data-[state=active]:bg-primary-soft dark:data-[state=active]:text-primary-ink max-lg:min-h-11 max-lg:flex-[1_1_130px] max-lg:text-sm max-lg:whitespace-normal max-md:px-2.5 max-md:py-2';

/**
 * Tab row. On a narrow screen the row scrolls sideways. Pass the active panel as
 * `children` so the tabs point at it; a tab row that only filters a list below passes none.
 * Optional `actions` sit on the same row, right-aligned (e.g. case detail tools).
 * `appearance="record"` is the patient record pages' full-width bar (see RECORD_* above); it wraps
 * instead of scrolling and its arrow keys follow the reading direction (RTL swaps them).
 */
export function Tabs({
  tabs,
  value,
  onChange,
  label,
  actions,
  appearance = 'default',
  children,
}: {
  tabs: TabItem[];
  value: string;
  onChange: (id: string) => void;
  label?: string;
  actions?: ReactNode;
  /** `record`: the patient record pages' full-width bordered tab bar. Default `default` (the small segmented row). */
  appearance?: 'default' | 'record';
  children?: ReactNode;
}) {
  const { t } = useT();
  const { dir } = useLocale();
  label ??= t('kit.sections');
  const hasActions = actions !== undefined && actions !== null;
  const hasPanel = children !== undefined && children !== null;

  if (appearance === 'record') {
    return (
      <TabsRoot value={value} onValueChange={onChange} dir={dir} className={RECORD_ROOT} data-appearance="record">
        <div className="mb-4 flex items-center gap-2">
          <TabsList aria-label={label} className={RECORD_LIST} data-record-tabs="">
            {tabs.map((tab) => (
              <TabsTrigger key={tab.id} value={tab.id} className={RECORD_TRIGGER} data-record-tab="">
                {tab.label}
                {tab.hint !== undefined && tab.hint !== null && tab.hint !== '' ? <Badge>{tab.hint}</Badge> : null}
              </TabsTrigger>
            ))}
          </TabsList>
          {hasActions ? <div className="shrink-0">{actions}</div> : null}
        </div>
        {hasPanel ? <TabsContent value={value}>{children}</TabsContent> : null}
      </TabsRoot>
    );
  }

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

/*
 * The patient record nav (Filament .patient-mobile-record-nav, mobile-flow.css): a white bordered 10px-radius grid,
 * 4px padding and gap, equal-width links 44px tall, 13px, 6px radius; the current page takes the record tab tint.
 */
const TAB_LINK_CLASS =
  'flex min-h-11 items-center justify-center rounded-sm px-0.5 py-1.5 text-[13px] font-normal text-foreground no-underline [overflow-wrap:anywhere] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary data-[state=active]:bg-primary-soft data-[state=active]:font-bold data-[state=active]:text-primary-ink';

/** `heading` is a name shown above the links (the patient name on the record sub-pages). */
export function TabLinks({ tabs, current, label, heading }: { tabs: TabLinkItem[]; current: string; label?: string; heading?: string }) {
  const { t } = useT();
  label ??= t('kit.sections');
  const nav = (
    <nav className="grid auto-cols-fr grid-flow-col gap-1 rounded-[10px] border border-border bg-card p-1" aria-label={label}>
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
  );

  if (heading === undefined || heading === '') {
    return nav;
  }

  return (
    <div>
      <p data-record-nav-name="" className="mb-2 text-base font-semibold text-foreground [overflow-wrap:anywhere]">{heading}</p>
      {nav}
    </div>
  );
}
