import type { ReactNode } from 'react';
import { Card } from '@/components/common/Card';

export type AssessmentFact = { label: string; value: ReactNode };

/**
 * The open assessment on the case Assessments tab: the name with its state beside it ("Filled Dec 28, 2026", "Not
 * filled yet"), the header actions (Edit answers, delete), a band of facts under the header (Assigned, Measured,
 * Largest left/right gap), the answers, and while filling a footer with a note on the start side and the actions on the
 * end side. `error` is the save's message, announced as an alert above the answers.
 */
export function AssessmentDetailCard({
  title,
  state,
  headerActions,
  facts,
  error,
  footerNote,
  footerActions,
  children,
}: {
  title: string;
  state: string;
  headerActions?: ReactNode;
  facts: AssessmentFact[];
  error?: string | null;
  footerNote?: ReactNode;
  footerActions?: ReactNode;
  children: ReactNode;
}) {
  const header = (
    <div className="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
      <h2 className="m-0 min-w-0 text-section-title leading-snug font-semibold [overflow-wrap:anywhere]">{title}</h2>
      <span className="text-xs text-muted-foreground tabular-nums">{state}</span>
    </div>
  );
  const footer = footerActions === undefined ? undefined : (
    <div className="flex w-full flex-wrap items-center justify-between gap-2">
      <span className="text-xs text-muted-foreground">{footerNote}</span>
      <div className="flex flex-wrap gap-2">{footerActions}</div>
    </div>
  );

  return (
    <Card spacing="relaxed" header={header} headerActions={headerActions} actions={footer}>
      <div className="-mx-4 -mt-4 mb-4 border-b bg-band">
        <dl className="m-0 grid grid-cols-1 divide-y sm:auto-cols-fr sm:grid-flow-col sm:divide-x sm:divide-y-0 rtl:sm:divide-x-reverse">
          {facts.map((fact) => (
            <div key={fact.label} className="flex min-w-0 flex-col gap-0.5 px-4 py-3">
              <dt className="text-xs text-muted-foreground">{fact.label}</dt>
              <dd className="m-0 text-sm font-medium tabular-nums">{fact.value}</dd>
            </div>
          ))}
        </dl>
      </div>
      <div className="flex flex-col gap-4">
        {error ? (
          <p role="alert" className="m-0 text-sm text-destructive">
            {error}
          </p>
        ) : null}
        {children}
      </div>
    </Card>
  );
}

/** A muted line standing in for the answers ("Not filled. Reopen the case to fill it."). */
export function AssessmentNote({ children }: { children: ReactNode }) {
  return <p className="m-0 text-sm text-muted-foreground">{children}</p>;
}
