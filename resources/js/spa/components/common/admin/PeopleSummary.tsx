import { ChevronRightIcon, Icon } from '@/components/common/icons';
import type { ReactNode } from 'react';
import type { StatTone } from '@/components/common/StatCard';
import { Skeleton } from '@/components/ui/skeleton';

const colors: Record<StatTone, string> = {
  neutral: 'bg-muted text-muted-foreground',
  primary: 'bg-primary-soft text-primary-ink',
  success: 'bg-status-success text-status-success-foreground',
  warning: 'bg-status-warning text-status-warning-foreground',
  danger: 'bg-status-danger text-status-danger-foreground',
};

export function PeopleSummary({ columns, children }: { columns: 3 | 4; children: ReactNode }) {
  const layout = columns === 3 ? 'sm:grid-cols-3' : 'grid-cols-2 xl:grid-cols-4';

  return (
    <dl className={`grid gap-px overflow-hidden rounded-lg border border-border bg-border shadow-card ${layout}`}>
      {children}
    </dl>
  );
}

interface FactProps {
  label: string;
  value: ReactNode;
  icon: ReactNode;
  tone?: StatTone;
  hint?: ReactNode;
  loading?: boolean;
  children?: ReactNode;
  onSelect?: () => void;
  selected?: boolean;
}

export function PeopleFact({ label, value, icon, tone = 'neutral', hint, loading, children, onSelect, selected }: FactProps) {
  return (
    <div className={`group relative flex min-w-0 flex-col justify-center gap-1 bg-card px-3 py-3 sm:px-4 ${selected ? 'ring-2 ring-inset ring-primary' : ''}`} aria-busy={loading}>
      <dt className="flex items-center gap-2 text-label font-semibold">
        <span aria-hidden="true" className={`inline-flex size-6 shrink-0 items-center justify-center rounded-md ${colors[tone]}`}>{icon}</span>
        {onSelect ? (
          <button type="button" className="flex flex-1 items-center justify-between gap-1 text-start after:absolute after:inset-0 hover:text-primary hover:after:bg-primary/5 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-primary"
            aria-pressed={selected} onClick={onSelect} disabled={loading}>
            {label}
            <span aria-hidden="true" className="text-muted-foreground group-hover:text-primary rtl:rotate-180"><Icon icon={ChevronRightIcon} size="sm" /></span>
          </button>
        ) : label}
      </dt>
      <dd className="flex flex-wrap items-center gap-x-2 gap-y-1 [overflow-wrap:anywhere]">
        {loading ? <Skeleton className="h-6 w-12" /> : <strong className="text-xl leading-tight font-bold tabular-nums">{value}</strong>}
        {hint && <span className="text-label text-muted-foreground">{hint}</span>}
      </dd>
      {children && <dd>{children}</dd>}
    </div>
  );
}
