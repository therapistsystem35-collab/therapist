import { useId, useLayoutEffect, useRef, type ReactNode } from 'react';
import { Card } from '@/components/common/Card';
import { Checkbox } from '@/components/common/Checkbox';

/*
 * The case page's Sessions tab as list and detail. From 1280px `CaseSplitView` puts the session list (a 20rem pane, under a Compare button or its selection bar,
 * sticky under the case header and the tab bar, scrolling on its own when it is taller than the window) beside the
 * open session, which scrolls with the page. Below 1280px the page shows one of them at a time: the full-width list,
 * or `CaseSessionView` (the session under its Back / previous / next bar, `CaseSessionNav`).
 *
 * Sticky offsets: the tab bar sits at `--sticky-header-h` (published by CaseHeader on CaseStickyScope) and is 45px
 * (2.75rem tabs and a 1px line) with 16px under it, so the list pane sticks at that offset plus 3.75rem and 1px. The
 * pane publishes the shell scroller's height as `--case-scroller-h` so the list can cap itself to what is left of it.
 */

const SCROLLER = '[data-shell-body]';

/** Writes the shell scroller's visible height to `--case-scroller-h` on the element while it is mounted. */
function usePublishedScrollerHeight(ref: { current: HTMLElement | null }): void {
  useLayoutEffect(() => {
    const element = ref.current;
    const scroller = element?.closest<HTMLElement>(SCROLLER) ?? null;
    if (element === null || scroller === null) {
      return undefined;
    }
    const publish = () => element.style.setProperty('--case-scroller-h', `${scroller.clientHeight}px`);
    publish();
    if (typeof ResizeObserver === 'undefined') {
      return () => element.style.removeProperty('--case-scroller-h');
    }
    const observer = new ResizeObserver(publish);
    observer.observe(scroller);

    return () => {
      observer.disconnect();
      element.style.removeProperty('--case-scroller-h');
    };
  }, [ref]);
}

/**
 * The two panes from 1280px: `list` in a 20rem start pane that sticks under the case header and tab bar, the open
 * session (`children`) in the end pane at the remaining width. Render it only at 1280px and up.
 */
export function CaseSplitView({ list, children }: { list: ReactNode; children?: ReactNode }) {
  const pane = useRef<HTMLDivElement>(null);
  usePublishedScrollerHeight(pane);

  return (
    <div className="grid grid-cols-[20rem_minmax(0,1fr)] items-start gap-4">
      <div ref={pane} data-case-list-pane="" className="sticky top-[calc(var(--sticky-header-h,0px)+3.75rem+1px)] min-w-0">
        {list}
      </div>
      <div className="min-w-0">{children}</div>
    </div>
  );
}

/**
 * The session list: one card of rows (`CaseSessionRow`), named by `label`. `scroll` (in the split view's pane): the
 * list keeps to the window under the sticky header, tab bar and a 16px margin, and scrolls on its own beyond that,
 * bringing the current row into view. Rows bleed 8px into the card padding so their text lines up with card text.
 */
export function CaseSessionList({ label, scroll = false, currentId, children }: { label: string; scroll?: boolean; /** Re-run the keep-in-view scroll only when the open row changes. */ currentId?: string; children?: ReactNode }) {
  const list = useRef<HTMLUListElement>(null);

  // Keep the current row visible inside the list's own scroll box (never the page's).
  useLayoutEffect(() => {
    const box = list.current;
    const current = box?.querySelector<HTMLElement>('[aria-current="true"]') ?? null;
    if (!scroll || box === null || current === null || box.scrollHeight <= box.clientHeight) {
      return;
    }
    const top = current.offsetTop - box.offsetTop;
    if (top < box.scrollTop) {
      box.scrollTop = top;
    } else if (top + current.offsetHeight > box.scrollTop + box.clientHeight) {
      box.scrollTop = top + current.offsetHeight - box.clientHeight;
    }
  }, [scroll, currentId]);

  return (
    <Card spacing="relaxed">
      <ul
        ref={list}
        aria-label={label}
        className={
          scroll
            ? '@container relative -mx-2 my-0 flex max-h-[calc(var(--case-scroller-h,100dvh)-var(--sticky-header-h,0px)-10.75rem-3px)] list-none flex-col gap-0.5 overflow-y-auto overscroll-contain p-0'
            : '@container -mx-2 my-0 flex list-none flex-col gap-0.5 p-0'
        }
      >
        {children}
      </ul>
    </Card>
  );
}

const ROW_GRID = 'grid min-h-11 w-full grid-cols-[2.5rem_minmax(0,1fr)_3.25rem_5.5rem] items-center gap-1.5 text-[13px] @md:grid-cols-[3rem_9rem_4.5rem_minmax(0,1fr)] @md:gap-3';

/**
 * One session in the list: the whole row is the button. "#7" (never wraps), the date, the duration and the pain chips
 * (`pain`), on one line; wider lists (from 28rem) give the date a fixed column so rows line up. `selected` marks the
 * open session (tinted, a 3px primary bar on the start edge, `aria-current="true"`). `label` is the accessible name;
 * it should start with the visible number. `focusOnMount`: takes focus when it mounts (the row a user came back from).
 * `onPrefetch`: pointer over or keyboard focus (warm the session's data). `selection` (compare mode): the row gets a
 * checkbox (named `selection.label`) and the whole row toggles it instead of opening the session.
 */
export function CaseSessionRow({
  selected,
  label,
  number,
  date,
  duration,
  pain,
  focusOnMount = false,
  onPrefetch,
  selection,
  onClick,
}: {
  selected: boolean;
  label: string;
  number: ReactNode;
  date: ReactNode;
  duration: ReactNode;
  pain: ReactNode;
  focusOnMount?: boolean;
  onPrefetch?: () => void;
  selection?: { checked: boolean; disabled: boolean; label: string; onChange: (checked: boolean) => void };
  onClick: () => void;
}) {
  const button = useRef<HTMLButtonElement>(null);
  const checkboxId = useId();

  useLayoutEffect(() => {
    if (focusOnMount) button.current?.focus();
    // eslint-disable-next-line react-hooks/exhaustive-deps -- on mount only
  }, []);

  const cells = (
    <>
      <span className="font-semibold whitespace-nowrap text-muted-foreground tabular-nums">{number}</span>
      <span className="min-w-0 truncate">{date}</span>
      <span className="whitespace-nowrap text-muted-foreground tabular-nums">{duration}</span>
      <span className="flex min-w-0 justify-end @md:justify-start">{pain}</span>
    </>
  );

  if (selection !== undefined) {
    return (
      <li className="min-w-0">
        <div className="flex items-center gap-2 rounded-md px-2 py-1.5 transition-[background-color] duration-150 hover:bg-band has-[[data-state=checked]]:bg-primary-soft">
          <Checkbox id={checkboxId} size="md" aria-label={selection.label} checked={selection.checked} disabled={selection.disabled && !selection.checked} onCheckedChange={selection.onChange} />
          <label htmlFor={checkboxId} aria-hidden="true" className={`${ROW_GRID} cursor-pointer text-foreground`}>
            {cells}
          </label>
        </div>
      </li>
    );
  }

  return (
    <li className="min-w-0">
      <button
        ref={button}
        onPointerEnter={onPrefetch}
        onFocus={onPrefetch}
        type="button"
        aria-label={label}
        aria-current={selected ? 'true' : undefined}
        onClick={onClick}
        className="grid min-h-11 w-full cursor-pointer grid-cols-[2.5rem_minmax(0,1fr)_3.25rem_5.5rem] items-center gap-1.5 rounded-md border-0 bg-transparent px-2 py-1.5 text-start text-[13px] text-foreground transition-[background-color] duration-150 hover:bg-band focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-[current=true]:bg-primary-soft aria-[current=true]:shadow-[inset_3px_0_0_var(--primary)] rtl:aria-[current=true]:shadow-[inset_-3px_0_0_var(--primary)] @md:grid-cols-[3rem_9rem_4.5rem_minmax(0,1fr)] @md:gap-3"
      >
        {cells}
      </button>
    </li>
  );
}

/**
 * The open session below 1280px: its navigation bar (`nav`, a `CaseSessionNav`) above the session. The page scrolls
 * this block (not the session heading) under the sticky header, so the bar stays in view.
 */
export function CaseSessionView({ nav, children }: { nav: ReactNode; children?: ReactNode }) {
  return (
    <div data-case-session-view="" className="flex min-w-0 flex-col gap-4">
      {nav}
      {children}
    </div>
  );
}

/** The session view's bar: `back` ("Back to sessions") on the start side, previous and next (`children`) on the end side. */
export function CaseSessionNav({ label, back, children }: { label: string; back: ReactNode; children?: ReactNode }) {
  return (
    <nav aria-label={label} className="flex flex-wrap items-center justify-between gap-2">
      {back}
      <div className="flex flex-wrap items-center gap-2">{children}</div>
    </nav>
  );
}

/**
 * Scrolls the shell so `target` sits right under the case page's sticky header and tab bar (16px below the bar, the
 * same gap as the tab content), up or down; inside a `CaseSessionView` the whole view (its bar included) is placed
 * there instead. Instant, so reduced motion needs nothing else.
 */
export function scrollUnderCaseHeader(target: HTMLElement): void {
  const anchor = target.closest<HTMLElement>('[data-case-session-view]') ?? target;
  const scroller = anchor.closest<HTMLElement>(SCROLLER);
  if (scroller === null) {
    return;
  }
  const scope = anchor.closest<HTMLElement>('[data-case-sticky-scope]');
  const header = scope === null ? 0 : Number.parseFloat(getComputedStyle(scope).getPropertyValue('--sticky-header-h')) || 0;
  const tabBar = scope?.querySelector<HTMLElement>('[data-sticky]')?.offsetHeight ?? 0;
  const offset = header + tabBar + 16;
  const delta = anchor.getBoundingClientRect().top - scroller.getBoundingClientRect().top - offset;
  scroller.scrollTop = Math.max(0, scroller.scrollTop + delta);
}
