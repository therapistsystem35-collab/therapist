import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/*
 * The appointment detail modal's body (Filament appointment-detail-modal.blade.php; Physio/Pages/appointments.css):
 * a label / value sheet, its value texts, the day-session rows and the status action row.
 */

const TH =
  'w-[38%] max-w-44 whitespace-nowrap bg-kv-label px-[0.9rem] py-3 text-start align-top text-[11px] font-bold uppercase tracking-[0.04em] text-kv-label-foreground max-md:w-[34%] max-md:whitespace-normal max-md:px-3 max-md:py-[0.65rem]';
const TD = 'px-[0.9rem] py-3 align-top text-[13px] text-kv-value max-md:px-3 max-md:py-[0.65rem]';

const VALUE = {
  /** A plain value (13px). */
  value: 'block text-[13px] leading-[1.45] [overflow-wrap:anywhere]',
  /** A softer value (the visit notes). */
  muted: 'block text-[13px] leading-[1.45] text-kv-value-muted [overflow-wrap:anywhere]',
  /** The small print under a value (10px italic). */
  fine: 'mt-1.5 block text-[10px] leading-[1.45] text-kv-value-muted italic',
} as const;

export type DetailValueTone = keyof typeof VALUE;

/** A value inside the sheet. */
export function DetailValue({ tone = 'value', children }: { tone?: DetailValueTone; children?: ReactNode }) {
  return <span className={VALUE[tone]}>{children}</span>;
}

/** A note under a value or under the sheet (12px, muted). `narrow` caps its width at 28rem. */
export function DetailNote({ narrow = false, children }: { narrow?: boolean; children?: ReactNode }) {
  return <p className={cn('mt-[0.35rem] text-xs leading-[1.45] text-kv-value-muted', narrow && 'max-w-[28rem]')}>{children}</p>;
}

export type DetailRow = { key: string; label: ReactNode; node: ReactNode };

/** The sheet and the note under it: 1.25rem sides (1rem on phones). */
export function DetailSheet({ rows, note }: { rows: DetailRow[]; note?: ReactNode }) {
  return (
    <div className="px-5 pt-4 pb-1 max-md:px-4 max-md:pt-[0.85rem] max-md:pb-[0.15rem]">
      <table className="w-full border-collapse overflow-hidden rounded-lg border border-kv-border bg-kv">
        <tbody>
          {rows.map((row, index) => {
            const line = index === rows.length - 1 ? '' : 'border-b border-kv-border';

            return (
              <tr key={row.key}>
                <th scope="row" className={cn(TH, line)}>{row.label}</th>
                <td className={cn(TD, line)}>{row.node}</td>
              </tr>
            );
          })}
        </tbody>
      </table>
      {note}
    </div>
  );
}

/** A visit of the same day (.appt-day-session): its name and its payment pill. */
export function DetailSessionRow({ name, trailing }: { name: ReactNode; trailing?: ReactNode }) {
  return (
    <div className="flex items-center justify-between gap-2 rounded-sm border border-appt-day-session-border bg-appt-day-session px-2.5 py-1.5">
      <span className="truncate text-xs font-medium text-kv-value">{name}</span>
      {trailing}
    </div>
  );
}

/** The stack of day-session rows. */
export function DetailSessionList({ children }: { children?: ReactNode }) {
  return <div className="flex flex-col gap-1.5">{children}</div>;
}

/** The status actions under the sheet: a row, a column below 480px. */
export function DetailActions({ children }: { children?: ReactNode }) {
  return (
    <div className="px-5 pt-4 pb-[1.15rem] max-md:px-4 max-md:pt-[0.85rem] max-md:pb-4">
      <div className="flex w-full gap-2.5 max-[480px]:flex-col">{children}</div>
    </div>
  );
}
