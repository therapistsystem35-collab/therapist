import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/*
 * The case info card and the blocks under it (Filament physio-pcd-components.css .pcd-case-*): one bordered card whose
 * facts sit in a row from 768px (stacked below), a notes grid under them, and a 150px pain map column on the end side.
 */

/** The card: the facts and notes column, then the pain map panel. */
export function CaseInfoCard({ id, label, children }: { id?: string; label: string; children?: ReactNode }) {
  return (
    <section id={id} aria-label={label} className="scroll-mt-3 overflow-hidden rounded-lg border border-border bg-card shadow-card">
      <div className="flex flex-col md:flex-row md:items-stretch">{children}</div>
    </section>
  );
}

/** The left column of the card (facts, then notes). */
export function CaseInfoMain({ children }: { children?: ReactNode }) {
  return <div className="min-w-0 flex-1">{children}</div>;
}

/** The row of facts: dividers between them, and a line under the row. */
export function CaseFacts({ children }: { children?: ReactNode }) {
  return (
    <div role="list" className="flex flex-col items-stretch border-b border-border md:flex-row">
      {children}
    </div>
  );
}

/** One fact. `wide` is the diagnosis cell (flex 1.35). */
export function CaseFact({ label, wide = false, children }: { label: string; wide?: boolean; children?: ReactNode }) {
  return (
    <div
      role="listitem"
      className={cn(
        'flex min-w-0 flex-col gap-[3px] px-3.5 py-3 not-first:border-t not-first:border-border md:flex-1 md:not-first:border-t-0 md:not-first:border-s',
        wide && 'md:flex-[1.35]',
      )}
    >
      <span className="text-xs leading-[1.2] font-bold tracking-[0.06em] text-primary-ink uppercase">{label}</span>
      {children}
    </div>
  );
}

const FACT_VALUE = {
  value: 'text-[13px] leading-[1.35] font-semibold text-foreground [overflow-wrap:anywhere] min-[1100px]:text-xs',
  empty: 'text-[13px] leading-[1.35] font-medium text-muted-foreground [overflow-wrap:anywhere] min-[1100px]:text-xs',
  pre: 'text-[13px] leading-[1.35] font-medium whitespace-pre-wrap text-foreground [overflow-wrap:anywhere] min-[1100px]:text-xs',
} as const;

/** A fact's value; `empty` is the muted "—" / "No diagnosis yet", `pre` keeps the line breaks (the diagnosis). */
export function CaseFactValue({ tone = 'value', children }: { tone?: keyof typeof FACT_VALUE; children?: ReactNode }) {
  return <span className={FACT_VALUE[tone]}>{children}</span>;
}

/** The green "Ongoing" and the dividers inside the timeline value. */
export function CaseFactSeparator({ children }: { children?: ReactNode }) {
  return <span className="mx-0.5 font-medium text-muted-foreground">{children}</span>;
}

export function CaseFactOngoing({ children }: { children?: ReactNode }) {
  return <span className="text-success-dot-foreground">{children}</span>;
}

/** The 11px italic line under an empty diagnosis. */
export function CaseFactHint({ children }: { children?: ReactNode }) {
  return <p className="m-0 mt-1.5 text-[11px] leading-[1.4] text-muted-foreground italic">{children}</p>;
}

/** The 150px pain map column (below the facts on phones). */
export function CasePainPanel({ label, children }: { label: string; children?: ReactNode }) {
  return (
    <div className="flex w-full shrink-0 flex-col self-stretch border-t border-border px-4 py-3.5 md:w-[150px] md:border-t-0 md:border-s">
      <p className="m-0 mb-2 text-xs font-bold tracking-[0.06em] text-status-danger-foreground uppercase">{label}</p>
      {children}
    </div>
  );
}

/** The thumbnail button: the body chart and its caption. */
export function PainMapThumbButton({ label, caption, onClick, children }: { label: string; caption: string; onClick: () => void; children?: ReactNode }) {
  return (
    <button type="button" aria-label={label} onClick={onClick} className="flex w-full cursor-pointer flex-col gap-1 border-0 bg-transparent p-0 text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
      <span aria-hidden="true" className="block w-[100px] max-w-full">
        {children}
      </span>
      <span className="text-[11px] text-muted-foreground">{caption}</span>
    </button>
  );
}

const GRID = {
  /** Notes and discharge: one column, two from 640px with a line between. */
  notes: 'grid grid-cols-1 sm:grid-cols-2 max-sm:[&>*+*]:border-t sm:[&>*+*]:border-s [&>*+*]:border-border',
  /** Referral, activities and assessments: 1, 2 and 3 columns at 0, 640 and 1100px, each with a colored start accent. */
  referral:
    'grid grid-cols-1 sm:max-[1099px]:grid-cols-2 min-[1100px]:grid-cols-3 max-sm:[&>*+*]:border-t sm:max-[1099px]:[&>*:nth-child(n+3)]:border-t [&>*+*]:border-border',
} as const;

export function CaseBlockGrid({ layout, children }: { layout: keyof typeof GRID; children?: ReactNode }) {
  return <div className={GRID[layout]}>{children}</div>;
}

const ACCENT = {
  none: { block: '', labelClass: 'text-xs font-bold tracking-[0.06em] text-primary-ink' },
  referral: { block: 'border-s-[3px] border-s-primary/30', labelClass: 'text-xs font-extrabold tracking-[0.08em] text-primary-ink' },
  activities: { block: 'border-s-[3px] border-s-status-warning-dot/30', labelClass: 'text-xs font-extrabold tracking-[0.08em] text-status-warning-foreground' },
  assessment: { block: 'border-s-[3px] border-s-control-quiet-foreground/30', labelClass: 'text-xs font-extrabold tracking-[0.08em] text-control-foreground' },
} as const;

export type CaseBlockAccent = keyof typeof ACCENT;

/** One block: its small caps label, the icon buttons on the end side, then the body. */
export function CaseBlock({ label, accent = 'none', actions, children }: { label: string; accent?: CaseBlockAccent; actions?: ReactNode; children?: ReactNode }) {
  const style = ACCENT[accent];

  return (
    <div className={cn('min-w-0 px-4 py-3.5', style.block)}>
      <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
        <p className={cn('m-0 uppercase', style.labelClass)}>{label}</p>
        {actions !== undefined ? <div className="inline-flex shrink-0 items-center gap-1.5">{actions}</div> : null}
      </div>
      {children}
    </div>
  );
}

/** A block's text (13px, 500): clamped to one line for the notes cells, which the eye button opens in full. */
export function CaseBlockText({ tone = 'value', clamp = false, children }: { tone?: 'value' | 'empty'; clamp?: boolean; children?: ReactNode }) {
  return (
    <p
      className={cn(
        'm-0 text-[13px] leading-normal font-medium',
        tone === 'empty' ? 'text-muted-foreground' : 'text-foreground',
        clamp && 'block truncate',
      )}
    >
      {children}
    </p>
  );
}

/** The labelled fields of a referral or activities block. */
export function CaseFieldList({ children }: { children?: ReactNode }) {
  return <div className="flex flex-col gap-3">{children}</div>;
}

const FIELD_LABEL = { referral: 'text-primary-ink', activities: 'text-status-warning-foreground', assessment: 'text-control-foreground' } as const;

export function CaseField({ label, accent, children }: { label: string; accent: keyof typeof FIELD_LABEL; children?: ReactNode }) {
  return (
    <div>
      <p className={cn('m-0 mb-0.5 text-[11px] leading-[1.3] font-bold tracking-[0.06em] uppercase', FIELD_LABEL[accent])}>{label}</p>
      <p className="m-0 rounded-[5px] border border-tile bg-subtle px-[7px] py-1 text-[13px] leading-normal font-medium whitespace-pre-wrap text-foreground [overflow-wrap:anywhere]">{children}</p>
    </div>
  );
}

export type CaseAssessAction = { key: string; label: string; tone?: 'default' | 'danger'; onSelect: () => void };

/** The "Assign template" link in a block's head. */
export function CaseBlockLink({ onClick, children }: { onClick: () => void; children?: ReactNode }) {
  return (
    <button type="button" onClick={onClick} className="cursor-pointer border-0 bg-transparent p-0 text-[11px] font-semibold text-control-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary max-lg:min-h-11 max-lg:min-w-11">
      {children}
    </button>
  );
}

/** One assigned template: its name, the Filled / Not yet filled badge, the status line and the text actions. */
export function CaseAssessRow({ name, badge, meta, actions }: { name: string; badge: ReactNode; meta: string; actions?: CaseAssessAction[] }) {
  return (
    <div className="flex min-w-0 flex-col items-start gap-[3px] rounded-[5px] border border-tile bg-subtle px-[7px] py-[5px] not-first:mt-1.5">
      <div className="flex w-full min-w-0 items-start justify-between gap-2">
        <span className="min-w-0 flex-1 text-[13px] leading-[1.35] font-semibold text-foreground [overflow-wrap:anywhere]">{name}</span>
        <span className="mt-px shrink-0">{badge}</span>
      </div>
      <span className="text-xs leading-[1.4] text-muted-foreground">{meta}</span>
      {actions !== undefined && actions.length > 0 ? (
        <div className="mt-0.5 flex flex-wrap gap-x-3 gap-y-2">
          {actions.map((action) => (
            <button
              key={action.key}
              type="button"
              onClick={action.onSelect}
              className={cn(
                'cursor-pointer border-0 bg-transparent p-0 text-[11px] font-semibold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                action.tone === 'danger' ? 'text-status-danger-foreground' : 'text-control-foreground',
              )}
            >
              {action.label}
            </button>
          ))}
        </div>
      ) : null}
    </div>
  );
}

/** The assessment rows stacked. */
export function CaseAssessList({ children }: { children?: ReactNode }) {
  return <div className="flex flex-col">{children}</div>;
}
