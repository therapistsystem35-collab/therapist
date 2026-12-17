import { useId, type ReactNode, type Ref } from 'react';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';

/*
 * The selected session of the physio case page: the heading row (the "Session 7" h2, a quiet line with the date,
 * duration, pain and payment, and the actions), then plain cards 16px apart, each with a sentence-case title and at
 * most one main action on its title row. Same surface and padding as the case page's other cards (components/common/Card).
 */

function hasContent(node: ReactNode): boolean {
  return node !== undefined && node !== null && node !== false && node !== '';
}

/** The panel's column, positioned so its loading overlay covers it; the heading row and the cards sit 16px apart. */
export function SessionPanelFrame({
  loading = false,
  loadingLabel,
  children,
}: {
  loading?: boolean;
  loadingLabel?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <div className="relative flex min-h-40 min-w-0 flex-col gap-4">
      <SectionOverlay show={loading} variant="spinner" message={loadingLabel} />
      {children}
    </div>
  );
}

/** Keep the heading focusable on navigation and the actions separate from the clinical values. */
export function SessionHeader({
  title,
  headingRef,
  meta,
  actions,
  children,
}: {
  title: ReactNode;
  headingRef?: Ref<HTMLHeadingElement>;
  meta: ReactNode;
  actions?: ReactNode;
  children: ReactNode;
}) {
  return (
    <div data-session-header="" className="@container min-w-0 overflow-hidden rounded-lg border border-border bg-card">
      <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
        <div className="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
          <h2
            ref={headingRef}
            tabIndex={-1}
            className="m-0 scroll-mt-[calc(var(--sticky-header-h,0px)+4rem)] rounded-sm text-lg font-semibold text-foreground outline-none focus-visible:outline-2 focus-visible:outline-primary"
          >
            {title}
          </h2>
          <span className="text-sm text-muted-foreground tabular-nums">{meta}</span>
        </div>
        {hasContent(actions) && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
      </div>
      {children}
    </div>
  );
}

/**
 * One card of the session: a region named by its h3 title (sentence case), the title row's `action` on the end side
 * (at most one main action, plus quiet ones), and the body 16px under it. Padding and surface match the case page's cards.
 */
export function SessionSection({ title, action, children }: { title: ReactNode; action?: ReactNode; children?: ReactNode }) {
  const headingId = useId();

  return (
    <section aria-labelledby={headingId} className="flex min-w-0 flex-col gap-4 rounded-lg border bg-card p-4 text-card-foreground shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <h3 id={headingId} className="m-0 min-w-0 text-section-title leading-snug font-semibold text-foreground [overflow-wrap:anywhere]">
          {title}
        </h3>
        {hasContent(action) ? <div className="flex flex-wrap items-center gap-2">{action}</div> : null}
      </div>
      {children}
    </section>
  );
}

/** Two text blocks side by side from 1024px (notes and feedback), stacked below, 16px apart. `single` keeps one column at every width. */
export function SessionTextColumns({ single = false, children }: { single?: boolean; children?: ReactNode }) {
  return <div className={single ? 'grid min-w-0 grid-cols-1 gap-4' : 'grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-2'}>{children}</div>;
}

/** One labelled text block of a card: an accent label over the text. */
export function SessionTextBlock({ label, children }: { label: ReactNode; children?: ReactNode }) {
  return (
    <div className="flex min-w-0 flex-col gap-1.5 rounded-md border border-border bg-band p-3">
      <h4 className="m-0 text-[13px] font-semibold text-primary-ink">{label}</h4>
      {children}
    </div>
  );
}

/** A muted line of text standing in for an empty value ("No notes for this session."). */
export function SessionMutedText({ children }: { children?: ReactNode }) {
  return <p className="m-0 text-sm leading-normal text-muted-foreground">{children}</p>;
}
