import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { ChevronRightIcon, Icon, type IconComponent } from '@/components/common/icons';

/**
 * Pieces of the admin operations dashboard. The classes are the ones the page used inline, so the dashboard looks the same.
 */

/** Below 1280px the children flow into the page's own stack; from 1280px they sit in two columns (attention | the rest). */
export function DashboardColumns({ children }: { children?: ReactNode }) {
  return <div className="contents xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,1.12fr)] xl:items-start xl:gap-4">{children}</div>;
}

/** The right-hand column of `DashboardColumns` (quick actions over recent activity). */
export function DashboardColumnStack({ children }: { children?: ReactNode }) {
  return <div className="contents xl:grid xl:gap-4">{children}</div>;
}

/** Four quick-action buttons: 2 columns on a phone, 4 from 640px, 2 in the 1280px split column, 4 again from 1536px. */
export function QuickActionGrid({ children }: { children?: ReactNode }) {
  return <div className="grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-2 2xl:grid-cols-4">{children}</div>;
}

/** The rows of the "Needs attention" card, split by hairlines and flush with the card edges. */
export function AttentionList({ children }: { children?: ReactNode }) {
  return <div className="-my-3 divide-y">{children}</div>;
}

const ATTENTION_ROW = 'group -mx-4 flex items-center gap-3 px-4 py-3';

/**
 * One "Needs attention" row: icon, title with its status badge, the count, and the hint. A raised row (count > 0) links to
 * the filtered list; a quiet row is plain text in muted colours.
 */
export function AttentionRow({
  title,
  hint,
  badge,
  count,
  raised,
  tone,
  icon,
  to,
  busy,
}: {
  title: ReactNode;
  hint: ReactNode;
  badge?: ReactNode;
  count: ReactNode;
  raised: boolean;
  tone: 'danger' | 'warning' | string;
  icon: IconComponent;
  to: string;
  busy: boolean;
}) {
  const content = (
    <>
      <span aria-hidden="true" className={`hidden size-9 shrink-0 items-center justify-center rounded-lg sm:flex ${!raised ? 'bg-muted text-muted-foreground' : tone === 'danger' ? 'bg-destructive/10 text-destructive' : 'bg-warning/10 text-warning'}`}>
        <Icon icon={icon} size="md" />
      </span>
      <span className="grid min-w-0 flex-1 gap-1">
        <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold">
          {title}{raised && badge}
          <strong className="ms-auto text-lg font-bold tabular-nums">{count}</strong>
        </span>
        <span className="text-label text-muted-foreground"><bdi>{hint}</bdi></span>
      </span>
      {raised && <span className="text-muted-foreground group-hover:text-primary rtl:rotate-180"><Icon icon={ChevronRightIcon} /></span>}
    </>
  );

  return raised ? (
    <Link className={ATTENTION_ROW + ' hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary'} to={to}>{content}</Link>
  ) : (
    <div className={ATTENTION_ROW} aria-busy={busy}>{content}</div>
  );
}
