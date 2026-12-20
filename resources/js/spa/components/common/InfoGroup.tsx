import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/*
 * The physio patient profile's information block (Filament .pp-info-groups): titled boxes of label / value rows,
 * then a column of shortcut tiles (InfoActions). The grid reflows on its own width, not the viewport:
 * three columns (two boxes and the tiles), then two with the tiles below (at 960px), then one (at 560px);
 * at 380px a row stacks its label over its value.
 */

/**
 * `details` (Filament .pp-info-groups:has(> .pp-info-group--details), Subjective Info): room for a third box
 * (an InfoGroup with `details`): four columns, then two with the details box and the tiles on full rows (at 960px),
 * then one (at 720px).
 */
const GROUPS = 'grid grid-cols-[repeat(2,minmax(11rem,1fr))_minmax(12rem,16rem)] items-stretch gap-3 pt-0.5 @max-[961px]/info:grid-cols-2 @max-[561px]/info:grid-cols-1';
const GROUPS_DETAILS = 'grid grid-cols-[repeat(3,minmax(11rem,1fr))_minmax(12rem,16rem)] items-stretch gap-3 pt-0.5 @max-[961px]/info:grid-cols-2 @max-[721px]/info:grid-cols-1';

/** Lays out InfoGroup boxes and one InfoActions column. */
export function InfoGroups({ details = false, children }: { /** Three boxes before the tiles (see GROUPS_DETAILS). */ details?: boolean; children?: ReactNode }) {
  return (
    <div className="@container/info">
      <div className={details ? GROUPS_DETAILS : GROUPS}>
        {children}
      </div>
    </div>
  );
}

export interface InfoRow {
  label: ReactNode;
  /** Empty (null, undefined or '') renders a muted "—". */
  value?: ReactNode;
}

function isEmpty(value: ReactNode): boolean {
  return value === null || value === undefined || value === false || value === '';
}

/**
 * A titled box of label / value rows (Identity, Contact). Values can be links (InlineLink variant="info").
 * `details`: the third box of `InfoGroups details` ("Additional details", .pp-info-group--details): the darker
 * tile fill, a full row from 960px down, and values that keep their line breaks (an address).
 */
export function InfoGroup({ title, rows, details = false }: { title: ReactNode; rows: InfoRow[]; details?: boolean }) {
  return (
    <div
      className={
        details
          ? 'min-w-0 rounded-lg border bg-tile px-4 py-3.5 @max-[961px]/info:col-span-full @max-[721px]/info:col-auto'
          : 'min-w-0 rounded-lg border bg-subtle px-4 py-3.5'
      }
    >
      <h3 className="m-0 mb-2.5 text-[10px] leading-[1.3] font-bold tracking-[0.06em] text-foreground uppercase">{title}</h3>
      <dl className="m-0 flex flex-col gap-2">
        {rows.map((row, index) => {
          const empty = isEmpty(row.value);

          return (
            <div key={index} className="grid grid-cols-[minmax(5rem,6.875rem)_minmax(0,1fr)] items-start gap-x-3 gap-y-2 @max-[381px]/info:grid-cols-1 @max-[381px]/info:gap-0.5">
              <dt className="m-0 text-xs leading-[1.4] font-semibold text-muted-foreground">{row.label}</dt>
              <dd
                data-empty={empty ? '' : undefined}
                className={cn(
                  'm-0 text-[13px] leading-[1.4] tabular-nums wrap-anywhere',
                  details && 'whitespace-pre-line',
                  empty ? 'font-normal text-empty-foreground' : 'font-semibold text-foreground',
                )}
              >
                {empty ? '—' : row.value}
              </dd>
            </div>
          );
        })}
      </dl>
    </div>
  );
}

const ACTIONS =
  'grid min-w-0 auto-rows-fr grid-cols-[1fr_1fr] gap-2 self-stretch @max-[961px]/info:col-span-full @max-[961px]/info:auto-rows-auto @max-[961px]/info:grid-cols-[repeat(2,minmax(10rem,1fr))] @max-[561px]/info:col-auto @max-[561px]/info:grid-cols-1';
/** `stacked` (Subjective Info's .si-page .pp-info-actions): one column of tiles at their own height, from the top. */
const ACTIONS_STACKED =
  'grid min-w-0 auto-rows-auto grid-cols-1 content-start gap-2 self-stretch @max-[961px]/info:col-span-full @max-[561px]/info:col-auto';

/** The shortcut tiles beside the boxes (InfoChip, FolderTile): a 2-column grid of equal-height tiles. */
export function InfoActions({ label, stacked = false, children }: { /** Names the group for a screen reader ("Patient shortcuts"). */ label?: string; /** One column, tiles stacked (see ACTIONS_STACKED). */ stacked?: boolean; children?: ReactNode }) {
  return (
    <div
      role={label !== undefined ? 'group' : undefined}
      aria-label={label}
      className={stacked ? ACTIONS_STACKED : ACTIONS}
    >
      {children}
    </div>
  );
}
