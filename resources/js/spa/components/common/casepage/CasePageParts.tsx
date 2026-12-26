import { createContext, Fragment, useContext, useLayoutEffect, useRef, type ReactNode, type RefObject } from 'react';
import { LockIcon } from '@/components/common/icons';
import { SEVERITY_DOT } from './severity';
import { STICKY_HEADER_VAR } from '@/components/common/Tabs';
import { useIsMobile } from '@/lib/hooks/use-mobile';

/*
 * The frame of the physio case page: the sticky title row with its actions and the closed-case callout. The page passes
 * the copy and the buttons.
 *
 * Sticky stack: `CaseStickyScope` wraps the header and the tabs (panel included). `CaseHeader` sticks at the top of the
 * shell's scroll container ([data-shell-body]; the shell top bar is a sibling above it, so the offset is 0) and writes
 * its own height to `--sticky-header-h` on the scope; a `<Tabs appearance="underline" sticky>` inside the scope sticks
 * right under it at that offset. Both are on the page-header layer, z-[21].
 */

const ScopeContext = createContext<RefObject<HTMLDivElement | null> | null>(null);

/**
 * The element that owns `--sticky-header-h`. Put the case header, its meta line and the tabs (with the active panel)
 * inside it: a sticky element only sticks while its parent is on screen, so the scope must run to the end of the page
 * content. It draws nothing of its own; its `data-case-sticky-scope` also gives the shell body a stable scrollbar gutter
 * (styles/app.css), so the header does not shift between tabs that scroll and tabs that do not.
 */
export function CaseStickyScope({ children }: { children?: ReactNode }) {
  const ref = useRef<HTMLDivElement>(null);

  return (
    <ScopeContext.Provider value={ref}>
      <div ref={ref} data-case-sticky-scope="">
        {children}
      </div>
    </ScopeContext.Provider>
  );
}

/** Writes the header's height to `--sticky-header-h` on the scope (or, outside a scope, on the header's parent). */
function usePublishedHeight(header: RefObject<HTMLElement | null>): void {
  const scope = useContext(ScopeContext);

  useLayoutEffect(() => {
    const element = header.current;
    const target = scope?.current ?? element?.parentElement ?? null;
    if (element === null || target === null) {
      return undefined;
    }
    const publish = () => target.style.setProperty(STICKY_HEADER_VAR, `${element.offsetHeight}px`);
    publish();
    if (typeof ResizeObserver === 'undefined') {
      return () => target.style.removeProperty(STICKY_HEADER_VAR);
    }
    const observer = new ResizeObserver(publish);
    observer.observe(element);

    return () => {
      observer.disconnect();
      target.style.removeProperty(STICKY_HEADER_VAR);
    };
  }, [header, scope]);
}

function hasContent(node: ReactNode): boolean {
  return node !== undefined && node !== null && node !== false && node !== '';
}

/**
 * The quiet line under the title: the page passes separate spans with `CaseMetaSeparator` between them. Inline flow
 * (not flex), so the separator's spaces survive and the line reads "Moderate · Lower back" to everyone.
 */
function CaseMetaLine({ sticky, children }: { sticky: boolean; children?: ReactNode }) {
  return (
    <div data-case-meta="" className={sticky ? 'mt-1 text-[13px] leading-snug xl:mt-0 xl:border-s xl:border-border xl:ps-4 text-muted-foreground [overflow-wrap:anywhere]' : 'border-x border-border bg-card px-3 pb-2 text-xs leading-snug text-muted-foreground [overflow-wrap:anywhere]'}>
      {children}
    </div>
  );
}

/** A neutral dot between two meta items, with a space either side; the dot itself is hidden from screen readers. */
export function CaseMetaSeparator() {
  return (
    <>
      {' '}
      <span aria-hidden="true" className="text-faint-foreground">
        ·
      </span>{' '}
    </>
  );
}

export type CaseMetaItem = { text: string; severity?: string | null };

/** The meta line's items ("Sprain", "Mild", "Knee", …) with a `CaseMetaSeparator` between each two; pass it as `meta`. A known `severity` draws its colour dot before the text. */
export function CaseMetaItems({ items }: { items: CaseMetaItem[] }) {
  return (
    <>
      {items.map((item, index) => (
        <Fragment key={`${index}-${item.text}`}>
          {index > 0 ? <CaseMetaSeparator /> : null}
          <span>
            {item.severity && item.severity in SEVERITY_DOT ? (
              <span aria-hidden="true" data-case-meta-dot="" className={`me-1.5 inline-block size-2 rounded-full align-middle ${SEVERITY_DOT[item.severity]}`} />
            ) : null}
            {item.text}
          </span>
        </Fragment>
      ))}
    </>
  );
}

/**
 * The case title row, sticky at the top of the scroll container at every width, on an opaque background.
 *
 * - `title`: the h1; two lines at most below 768px, wraps freely from there.
 * - `status`: a badge right after the title.
 * - `meta`: a quiet inline line (severity, body area, timeline). From 768px it sits inside the sticky header; below
 *   768px it renders once, as the next sibling of the header, and scrolls away.
 * - `actions`: end-aligned, on the title row.
 *
 * Publishes its height as `--sticky-header-h` (see CaseStickyScope) so a sticky tab bar can sit right under it.
 */
export function CaseHeader({ title, status, meta, actions }: { title: ReactNode; status?: ReactNode; meta?: ReactNode; actions?: ReactNode }) {
  const ref = useRef<HTMLElement>(null);
  const mobile = useIsMobile();
  usePublishedHeight(ref);
  const hasMeta = hasContent(meta);

  return (
    <>
      <header ref={ref} data-case-header="" className="sticky top-0 z-[21] rounded-t-lg border border-border border-b-0 bg-card px-3 py-2.5 sm:px-4">
        {/* The title takes the row; actions that cannot fit beside an 8rem title wrap under it, still end-aligned. */}
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
          <div className="flex min-w-0 flex-[1_1_8rem] flex-wrap items-center gap-x-2.5 gap-y-1">
            <h1 className="m-0 min-w-0 text-base leading-tight font-semibold text-foreground [overflow-wrap:anywhere] max-md:line-clamp-2 md:text-xl xl:text-[22px]">{title}</h1>
            {hasContent(status) ? <span className="inline-flex shrink-0">{status}</span> : null}
            {hasMeta && !mobile ? <div className="basis-full xl:basis-auto"><CaseMetaLine sticky>{meta}</CaseMetaLine></div> : null}
          </div>
          {hasContent(actions) ? <div className="ms-auto flex max-w-full shrink-0 flex-wrap items-center justify-end gap-2">{actions}</div> : null}
        </div>
      </header>
      {hasMeta && mobile ? <CaseMetaLine sticky={false}>{meta}</CaseMetaLine> : null}
    </>
  );
}

/** "This case is closed" (.pcd-callout--warning): amber, with a lock. */
export function CaseClosedNotice({ children }: { children?: ReactNode }) {
  return (
    <div role="status" className="flex items-start gap-2.5 rounded-[10px] border border-soft-warning-hover-border bg-soft-warning px-3.5 py-2.5 text-[13px] leading-normal text-warning-soft-foreground [&_strong]:font-semibold">
      <LockIcon aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-warning-dot-foreground" />
      <p className="m-0">{children}</p>
    </div>
  );
}
