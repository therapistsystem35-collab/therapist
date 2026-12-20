import { useEffect, useId, useRef, type KeyboardEvent, type ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_SECTION_NAV_ITEM } from '@/components/ui/adminLooks';

export interface SectionNavItem {
  id: string;
  label: ReactNode;
  icon?: ReactNode;
  /** One short muted line under the label. Shown by `appearance="rail"` from the `xl` screen (1280px) up only. */
  hint?: ReactNode;
}

export type SectionNavAppearance = 'default' | 'rail';

const TAB = 'min-h-11 border-b-2 px-[0.8rem] py-2 text-[0.82rem] leading-normal font-semibold whitespace-nowrap max-sm:justify-center max-sm:rounded-lg max-sm:border-b-0 max-sm:px-1.5 xl:border-b-0 xl:whitespace-normal';
const RAIL_ITEM =
  'relative flex w-full items-center gap-3 text-start transition-colors motion-reduce:transition-none xl:rounded-xl xl:px-[0.65rem] xl:py-[0.6rem] ' +
  'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary xl:focus-visible:outline-offset-2';
const RAIL_BAR = "xl:before:absolute xl:before:inset-y-2 xl:before:-start-[0.35rem] xl:before:w-[3px] xl:before:rounded-full xl:before:bg-primary xl:before:content-['']";

function step(index: number, key: string, count: number, rtl: boolean): number | null {
  const forward = rtl ? 'ArrowLeft' : 'ArrowRight';
  const backward = rtl ? 'ArrowRight' : 'ArrowLeft';
  if (key === 'ArrowDown' || key === forward) return (index + 1) % count;
  if (key === 'ArrowUp' || key === backward) return (index - 1 + count) % count;
  if (key === 'Home') return 0;
  if (key === 'End') return count - 1;
  return null;
}

/**
 * The small sidebar of a settings-style page, held together in one card: one entry per section, the current one marked. A column beside the
 * content on desktop; on a phone the entries sit above it. Entries are buttons that call
 * `onChange`, so the page owns which section shows (and can keep it in the URL).
 */
export function SectionNav({
  items,
  value,
  onChange,
  label,
  appearance = 'default',
}: {
  items: SectionNavItem[];
  value: string;
  onChange: (id: string) => void;
  label: string;
  /**
   * `rail` is the settings-page navigation: from 1280px a sticky card whose entries have an icon tile, the label and a `hint` line, with an
   * accent bar on the start side of the current one; below 1280px a label strip that wraps on phones. Arrow keys,
   * Home and End move focus between the entries (wrapping, and flipped for RTL); Enter or Space picks the focused one.
   */
  appearance?: SectionNavAppearance;
}) {
  const list = useRef<HTMLUListElement>(null);
  const strip = useRef<HTMLElement>(null);
  const base = useId();
  const admin = useAdminKit();

  // Rail tab strip (below 1280px): bring the current tab to the middle of the strip, sideways only, without animation under reduced motion.
  useEffect(() => {
    const nav = strip.current;
    const tab = nav?.querySelector<HTMLElement>('[aria-current="page"]');
    if (appearance !== 'rail' || !nav || !tab || nav.scrollWidth <= nav.clientWidth) return;
    const navBox = nav.getBoundingClientRect();
    const tabBox = tab.getBoundingClientRect();
    const left = nav.scrollLeft + (tabBox.left - navBox.left) - (navBox.width - tabBox.width) / 2;
    const reduced = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    nav.scrollTo({ left, behavior: reduced ? 'instant' : 'smooth' });
  }, [appearance, value]);

  if (appearance === 'rail') {
    const tabbable = items.some((item) => item.id === value) ? value : items[0]?.id;

    const onKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
      const buttons = Array.from(list.current?.querySelectorAll('button') ?? []);
      const index = buttons.findIndex((button) => button === document.activeElement);
      if (index < 0) return;
      const rtl = list.current?.closest('[dir]')?.getAttribute('dir') === 'rtl';
      const next = step(index, event.key, buttons.length, rtl);
      if (next === null) return;
      event.preventDefault();
      buttons[next]?.focus();
    };

    return (
      <nav ref={strip} aria-label={label} className="max-w-full overflow-x-auto border-b border-border xl:sticky xl:top-4 xl:z-10 xl:overflow-visible xl:rounded-2xl xl:border xl:bg-card xl:p-2 xl:shadow-xs">
        <ul ref={list} className="m-0 flex list-none gap-[0.15rem] p-0 max-sm:flex-wrap max-sm:pb-1 xl:flex-col xl:gap-1">
          {items.map((item) => {
            const current = item.id === value;
            const hasIcon = item.icon !== undefined && item.icon !== null;
            const hasHint = item.hint !== undefined && item.hint !== null && item.hint !== '';
            return (
              <li key={item.id} className={cn('shrink-0 max-sm:grow xl:shrink', items.length > 6 ? 'max-sm:basis-1/5' : 'max-sm:basis-[28%]')}>
                <button
                  type="button"
                  aria-current={current ? 'page' : undefined}
                  aria-labelledby={`${base}-${item.id}-label`}
                  aria-describedby={hasHint ? `${base}-${item.id}-hint` : undefined}
                  onKeyDown={onKeyDown}
                  tabIndex={item.id === tabbable ? 0 : -1}
                  onClick={() => onChange(item.id)}
                  className={`${RAIL_ITEM} ${TAB} ${
                    current
                      ? `border-primary text-primary-ink max-sm:bg-primary-soft xl:bg-primary-soft ${RAIL_BAR}`
                      : 'border-transparent text-muted-foreground hover:text-foreground xl:hover:bg-primary-tint'
                  }`}
                >
                  {hasIcon ? (
                    <span
                      aria-hidden="true"
                      className={`hidden size-9 shrink-0 place-items-center rounded-[0.625rem] transition-colors motion-reduce:transition-none xl:grid [&_svg:not([class*='size-'])]:size-[1.2rem] ${
                        current ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'
                      }`}
                    >
                      {item.icon}
                    </span>
                  ) : null}
                  <span className="flex min-w-0 flex-col">
                    <span id={`${base}-${item.id}-label`} className={`xl:text-[0.9rem] xl:leading-tight ${current ? 'xl:text-primary-ink' : 'xl:text-foreground'}`}>{item.label}</span>
                    {hasHint ? <span id={`${base}-${item.id}-hint`} className="hidden truncate text-xs leading-[1.3] font-semibold text-slate-600 dark:text-muted-foreground xl:mt-[0.1rem] xl:block">{item.hint}</span> : null}
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      </nav>
    );
  }

  return (
    <nav aria-label={label} className="max-w-full overflow-x-auto rounded-xl border border-border bg-card p-2 shadow-xs md:sticky md:top-4 md:z-10 md:overflow-visible">
      <ul className="m-0 flex list-none gap-1.5 p-0 md:flex-col">
        {items.map((item) => {
          const current = item.id === value;
          return (
            <li key={item.id} className="shrink-0">
              <button
                type="button"
                data-slot="section-nav-item"
                aria-current={current ? 'page' : undefined}
                onClick={() => onChange(item.id)}
                className={cn(
                  'flex w-full items-center gap-3 rounded-xl px-4 py-3 text-start text-base font-medium whitespace-nowrap transition-colors',
                  'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                  current ? 'bg-primary/10 font-semibold text-primary' : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                  admin && ADMIN_SECTION_NAV_ITEM,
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

/**
 * The two-column frame of a page with a `SectionNav appearance="rail"`: the nav on the start side in a 15.5rem column and the section
 * beside it from 1280px; below that the nav (a tab strip) sits above the section.
 */
export function SectionNavLayout({ nav, children }: { nav: ReactNode; children?: ReactNode }) {
  return (
    <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-[15.5rem_minmax(0,1fr)] xl:gap-6">
      {nav}
      {children}
    </div>
  );
}
