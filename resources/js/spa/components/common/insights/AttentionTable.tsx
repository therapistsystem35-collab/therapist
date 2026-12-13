import type { ReactNode } from 'react';
import { CircleCheckIcon } from '@/components/common/icons';
import { IdentityCell } from '@/components/common/IdentityCell';
import { Badge } from '@/components/common/Badge';
import { SoftButton } from '@/components/common/SoftButton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

export interface AttentionRow {
  key: string;
  name: string;
  initials: string;
  /** An in-app path to the patient's profile. */
  to: string;
  /** The last visit, or null for "No visits yet". */
  lastActivity: string | null;
  /** Days since that activity: above 35 the pill is red, else amber. */
  days: number;
  /** The pill text ("40 days"). */
  daysText: string;
  /** The open cases text ("1 open"); it reads muted at zero. */
  openText: string;
  openCases: number;
  /** The Book button's accessible name ("Book an appointment for Rana"). */
  bookLabel: string;
  onBook: () => void;
}

export interface AttentionTableLabels {
  patient: string;
  lastActivity: string;
  days: string;
  openCases: string;
  /** The screen reader heading of the actions column. */
  actions: string;
  book: string;
  noVisits: string;
  empty: string;
}

const HEAD = 'sticky top-0 z-[1] h-auto bg-card px-0 py-2 pe-2 text-start text-[11px] font-semibold tracking-[0.05em] whitespace-nowrap text-muted-foreground uppercase shadow-[inset_0_-1px_0_var(--border)]';
const HEAD_END = HEAD.replace('text-start', 'text-end');
const CELL = 'py-3 ps-0 pe-2 align-middle text-[13px]';

/**
 * The named-patient list of the Analytics page (Filament's `analytics-patient-table`): one fixed-layout table in a
 * 285px scroll box with a sticky header. Columns Patient, Last activity (hidden below a 40rem container), Days since
 * activity, Open cases and a Book button. `footnote` is the note under the table ("Showing the 10 longest-waiting of 12").
 * All copy arrives translated.
 */
export function AttentionTable({ rows, labels, footnote }: { rows: AttentionRow[]; labels: AttentionTableLabels; footnote?: ReactNode }) {
  return (
    <div className="min-w-0">
      <div className="max-h-[285px] touch-pan-y overflow-y-auto overflow-x-hidden">
        <Table className="table-fixed border-collapse">
          <TableHeader className="[&_tr]:border-b-0">
            <TableRow className="border-b-0 hover:bg-transparent">
              <TableHead scope="col" className={`${HEAD} w-[42%] @min-[40rem]:w-[34%]`}>{labels.patient}</TableHead>
              <TableHead scope="col" className={`${HEAD} w-[20%] @max-[39.9375rem]:hidden`}>{labels.lastActivity}</TableHead>
              <TableHead scope="col" className={`${HEAD} w-[17%] @max-[39.9375rem]:w-[36%]`}>{labels.days}</TableHead>
              <TableHead scope="col" className={`${HEAD_END} w-[15%] @max-[39.9375rem]:hidden`}>{labels.openCases}</TableHead>
              <TableHead scope="col" className={`${HEAD} w-[22%] @min-[40rem]:w-[14%]`}>
                <span className="sr-only">{labels.actions}</span>
              </TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 ? (
              <TableRow className="border-b-0 hover:bg-transparent">
                <TableCell colSpan={5} className="py-8 text-center align-middle whitespace-normal">
                  <CircleCheckIcon aria-hidden="true" className="mx-auto size-6 text-faint-foreground" />
                  <p className="m-0 mt-2 text-[13px] text-muted-foreground">{labels.empty}</p>
                </TableCell>
              </TableRow>
            ) : (
              rows.map((row) => (
                <TableRow key={row.key} className="border-b border-muted hover:bg-transparent">
                  <TableCell className={CELL}>
                    <IdentityCell name={row.name} initials={row.initials} to={row.to} />
                  </TableCell>
                  <TableCell className={`${CELL} @max-[39.9375rem]:hidden`}>
                    {row.lastActivity ? row.lastActivity : <span className="text-muted-foreground">{labels.noVisits}</span>}
                  </TableCell>
                  <TableCell className={CELL}>
                    <Badge tone={row.days > 35 ? 'danger' : 'warning'}>{row.daysText}</Badge>
                  </TableCell>
                  <TableCell className={`${CELL} text-end @max-[39.9375rem]:hidden`}>
                    <span className={row.openCases === 0 ? 'text-muted-foreground' : undefined}>{row.openText}</span>
                  </TableCell>
                  <TableCell className={`${CELL} text-end`}>
                    <SoftButton writes tone="neutral" size="compact" aria-label={row.bookLabel} onClick={row.onBook}>
                      {labels.book}
                    </SoftButton>
                  </TableCell>
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </div>
      {footnote ? <p className="m-0 mt-2.5 text-[13px] text-muted-foreground">{footnote}</p> : null}
    </div>
  );
}
