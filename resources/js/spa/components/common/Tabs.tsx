import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Tabs as TabsRoot, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { Badge, type BadgeTone } from './Badge';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_TABS_SCROLL } from '@/components/ui/adminLooks';

export interface TabItem {
  id: string;
  label: ReactNode;
  hint?: ReactNode;
  hintTone?: BadgeTone;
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

/*
 * `appearance="underline"`: one line of tabs over a hairline, the active tab marked by a 2px primary bar under it
 * (the case detail page). The list never wraps: it scrolls sideways with its scrollbar hidden, and the active tab is
 * brought into view by moving the list's own scroll position. Triggers keep their width, are 44px tall and 8px apart,
 * and draw the focus outline inside their box (the list clips anything outside it), for keyboard focus only (see
 * usePointerModality). A count (`hint`) follows the label after a real space, so the tab's name reads "Sessions 7".
 *
 * `sticky`: the list sticks to the top of the scroll container, under a sticky page header. Its offset is the CSS
 * variable `--sticky-header-h` (STICKY_HEADER_VAR), which that header publishes on a shared ancestor (see
 * CaseStickyScope in casepage/CasePageParts.tsx); with no header it falls back to 0px. Same layer as the page
 * header (z-[21]: above page content and the sidebar rail, under the mobile nav at 30 and overlays at 50).
 */
/** The CSS variable holding the height of the sticky page header above a sticky tab bar. */
export const STICKY_HEADER_VAR = '--sticky-header-h';

const UNDERLINE_ROOT = 'gap-0';
/* Case page: the tab bar continues the header card (shared border/radius/shadow), then a gap before the panel. */
const UNDERLINE_BAR = 'mb-4 flex items-center gap-2 border border-border bg-card px-2 shadow-card';
const UNDERLINE_ATTACHED = 'rounded-b-lg border-t-0';
/* A bar with no card above it (the exercises library filter): a whole card of its own, the actions inset evenly. */
const UNDERLINE_STANDALONE = 'rounded-lg pe-1';
const UNDERLINE_STICKY = 'sticky top-[var(--sticky-header-h,0px)] z-[21] bg-card';
const UNDERLINE_LIST =
  'flex h-auto w-full min-w-0 flex-1 items-stretch justify-start gap-2 overflow-x-auto overflow-y-hidden overscroll-x-contain p-0 [scrollbar-width:none] group-data-[orientation=horizontal]/tabs:h-auto [&::-webkit-scrollbar]:hidden';
const UNDERLINE_TRIGGER =
  'h-auto min-h-11 flex-none shrink-0 rounded-none border-0 px-3 py-2 text-sm font-medium whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary focus-visible:ring-0 group-data-[pointer]/tabs:focus-visible:outline-none data-[state=active]:text-primary-ink dark:text-muted-foreground dark:data-[state=active]:text-primary-ink group-data-[orientation=horizontal]/tabs:after:bottom-0 after:bg-primary';
/*
 * The panel is a tab stop (Radix gives it tabindex 0), so it shows the same 2px primary outline as the triggers when it
 * takes keyboard focus. The primitive's `outline-none` also zeroes Tailwind's outline-style variable, which
 * `outline-2` reads, so the style is set back to solid on focus-visible.
 */
const UNDERLINE_PANEL = 'focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary group-data-[pointer]/tabs:focus-visible:outline-none';

/**
 * Whether the user's last input anywhere was a pointer press (true) or a key (false). Radix focuses a tab trigger from
 * script on mousedown, and Chromium then matches `:focus-visible` even for a mouse click; the underline tabs mark their
 * root `data-pointer` while this is true so the outline only follows keyboard use.
 */
function usePointerModality(): boolean {
  const [pointer, setPointer] = useState(false);

  useEffect(() => {
    const onPointer = () => setPointer(true);
    const onKey = (event: KeyboardEvent) => {
      if (!event.metaKey && !event.ctrlKey && !event.altKey) setPointer(false);
    };
    document.addEventListener('pointerdown', onPointer, true);
    document.addEventListener('mousedown', onPointer, true);
    document.addEventListener('keydown', onKey, true);

    return () => {
      document.removeEventListener('pointerdown', onPointer, true);
      document.removeEventListener('mousedown', onPointer, true);
      document.removeEventListener('keydown', onKey, true);
    };
  }, []);

  return pointer;
}

/**
 * `onChange` once per activation. A mouse press makes Radix report the same tab twice in one go (the trigger's focus
 * activates it, then the press does), which would push two history entries for one click on a URL-backed tab row.
 */
function useSingleChange(onChange: (id: string) => void): (id: string) => void {
  const last = useRef<string | null>(null);

  return useCallback(
    (id: string) => {
      if (last.current === id) return;
      last.current = id;
      queueMicrotask(() => {
        last.current = null;
      });
      onChange(id);
    },
    [onChange],
  );
}

/** Brings the active trigger fully into the list's view by moving the list's own scroll offset (never the page's). */
function revealActiveTab(list: HTMLElement): void {
  const active = list.querySelector<HTMLElement>('[data-slot="tabs-trigger"][data-state="active"]');
  if (active === null || list.scrollWidth <= list.clientWidth) {
    return;
  }
  const bounds = list.getBoundingClientRect();
  const tab = active.getBoundingClientRect();
  // Physical edges on both sides, so the delta is right for LTR and RTL (a larger scrollLeft always shows content further right).
  const margin = 16;
  if (tab.left < bounds.left + margin) {
    list.scrollLeft -= bounds.left - tab.left + margin;
  } else if (tab.right > bounds.right - margin) {
    list.scrollLeft += tab.right - bounds.right + margin;
  }
}

function hasHint(hint: ReactNode): boolean {
  return hint !== undefined && hint !== null && hint !== '';
}

/** The underline appearance; a component of its own so its hooks are not behind the appearance branch in `Tabs`. */
function UnderlineTabs({
  tabs,
  value,
  onChange,
  label,
  actions,
  sticky,
  standalone,
  children,
}: {
  tabs: TabItem[];
  value: string;
  onChange: (id: string) => void;
  label: string;
  actions?: ReactNode;
  sticky: boolean;
  standalone: boolean;
  children?: ReactNode;
}) {
  const { dir } = useLocale();
  const listRef = useRef<HTMLDivElement>(null);
  const pointer = usePointerModality();
  const change = useSingleChange(onChange);

  useEffect(() => {
    const list = listRef.current;
    if (!list) return;
    const fade = () => {
      const start = Math.abs(list.scrollLeft) > 1;
      const end = list.scrollWidth - list.clientWidth - Math.abs(list.scrollLeft) > 1;
      list.style.maskImage = start || end
        ? `linear-gradient(${dir === 'rtl' ? '270deg' : '90deg'}, ${start ? 'transparent' : 'black'}, black 14px, black calc(100% - 14px), ${end ? 'transparent' : 'black'})`
        : '';
    };
    const reveal = () => { revealActiveTab(list); fade(); };
    reveal();
    const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(reveal);
    observer?.observe(list);
    for (const child of list.children) observer?.observe(child);
    list.addEventListener('scroll', fade);
    return () => {
      observer?.disconnect();
      list.removeEventListener('scroll', fade);
    };
  }, [value, dir]);

  return (
    <TabsRoot value={value} onValueChange={change} dir={dir} className={UNDERLINE_ROOT} data-appearance="underline" data-pointer={pointer ? '' : undefined}>
      <div className={cn(UNDERLINE_BAR, standalone ? UNDERLINE_STANDALONE : UNDERLINE_ATTACHED, sticky && UNDERLINE_STICKY)} data-sticky={sticky ? '' : undefined}>
        <TabsList ref={listRef} variant="line" aria-label={label} className={UNDERLINE_LIST}>
          {tabs.map((tab) => (
            <TabsTrigger key={tab.id} value={tab.id} className={UNDERLINE_TRIGGER}>
              {/* An inline (not flex) run, so the space before the count is rendered and spoken: "Sessions 7". */}
              <span>
                {tab.label}
                {hasHint(tab.hint) ? (
                  <>
                    {' '}
                    <Badge tone={tab.hintTone}>{tab.hint}</Badge>
                  </>
                ) : null}
              </span>
            </TabsTrigger>
          ))}
        </TabsList>
        {actions !== undefined && actions !== null ? <div className="shrink-0">{actions}</div> : null}
      </div>
      {children !== undefined && children !== null ? <TabsContent value={value} className={UNDERLINE_PANEL}>{children}</TabsContent> : null}
    </TabsRoot>
  );
}

/**
 * Tab row. On a narrow screen the row scrolls sideways. Pass the active panel as
 * `children` so the tabs point at it; a tab row that only filters a list below passes none.
 * Optional `actions` sit on the same row, right-aligned (e.g. case detail tools).
 * `appearance="record"` is the patient record pages' full-width bar (see RECORD_* above); it wraps
 * instead of scrolling and its arrow keys follow the reading direction (RTL swaps them).
 * `appearance="underline"` is the case page's single-line bar (see UNDERLINE_* above); `sticky` pins it under the
 * page header. Only the active panel is rendered, whatever the appearance.
 */
export function Tabs({
  tabs,
  value,
  onChange,
  label,
  actions,
  appearance = 'default',
  sticky = false,
  standalone = false,
  children,
}: {
  tabs: TabItem[];
  value: string;
  onChange: (id: string) => void;
  label?: string;
  actions?: ReactNode;
  /**
   * `record`: the patient record pages' full-width bordered tab bar. `underline`: a single scrolling line with an
   * underlined active tab and RTL arrow keys. Default `default` (the small segmented row).
   */
  appearance?: 'default' | 'record' | 'underline';
  /** `underline` only: the bar sticks under the page header (offset `var(--sticky-header-h, 0px)`). */
  sticky?: boolean;
  /** `underline` only: the bar is its own card (full border, rounded) instead of continuing the card above it. */
  standalone?: boolean;
  children?: ReactNode;
}) {
  const { t } = useT();
  const { dir } = useLocale();
  const admin = useAdminKit();
  label ??= t('kit.sections');
  const hasActions = actions !== undefined && actions !== null;
  const hasPanel = children !== undefined && children !== null;

  if (appearance === 'underline') {
    return (
      <UnderlineTabs tabs={tabs} value={value} onChange={onChange} label={label} actions={actions} sticky={sticky} standalone={standalone}>
        {children}
      </UnderlineTabs>
    );
  }

  if (appearance === 'record') {
    return (
      <TabsRoot value={value} onValueChange={onChange} dir={dir} className={RECORD_ROOT} data-appearance="record">
        <div className="mb-4 flex items-center gap-2">
          <TabsList aria-label={label} className={RECORD_LIST} data-record-tabs="">
            {tabs.map((tab) => (
              <TabsTrigger key={tab.id} value={tab.id} className={RECORD_TRIGGER} data-record-tab="">
                {tab.label}
                {tab.hint !== undefined && tab.hint !== null && tab.hint !== '' ? <Badge tone={tab.hintTone}>{tab.hint}</Badge> : null}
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
        <div data-slot="tabs-scroll" className={cn('min-w-0 max-w-full overflow-x-auto overflow-y-hidden', admin && ADMIN_TABS_SCROLL)}>
          <TabsList aria-label={label}>
            {tabs.map((tab) => (
              <TabsTrigger key={tab.id} value={tab.id}>
                {tab.label}
                {tab.hint !== undefined && tab.hint !== null && tab.hint !== '' ? <Badge tone={tab.hintTone}>{tab.hint}</Badge> : null}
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
