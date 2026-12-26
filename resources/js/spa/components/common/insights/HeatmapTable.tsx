import type { ReactNode } from 'react';

export interface HeatmapCell {
  /** 0 to 4: the heat step. */
  level: number;
  /** Fewer appointments than the sample threshold: drawn hatched. */
  sparse: boolean;
  /** The text in the cell ("12%"), or null for none. */
  text: string | null;
  /** The hover title ("3 missed of 12"), or undefined for an empty cell. */
  title?: string;
  /** The accessible name of the cell. */
  label: string;
}

export interface HeatmapRow {
  day: string;
  cells: HeatmapCell[];
  total: { text: string; sparse: boolean; title?: string; label: string };
}

const LEVEL = [
  'bg-(--chart-noshow-0) text-foreground',
  'bg-(--chart-noshow-1) text-(--chart-noshow-ink)',
  'bg-(--chart-noshow-2) text-(--chart-noshow-ink)',
  'bg-(--chart-noshow-3) text-(--chart-noshow-ink)',
  'bg-(--chart-noshow-4) text-(--chart-noshow-ink-strong)',
];
const SPARSE = 'bg-[repeating-linear-gradient(135deg,var(--chart-noshow-stripe-a)_0_3px,var(--chart-noshow-stripe-b)_3px_6px)] text-(--chart-noshow-sparse-ink)';
const CELL = 'h-7 min-w-7 rounded-[4px] text-center text-xs @min-[40rem]:min-w-[34px]';

/**
 * The no-show heatmap (weekday rows by start-hour columns, plus a "Day" total column) with its colour key.
 * Every string arrives translated: `caption` (screen readers), `dayHeading`, `legend` ({ label, low, high, aria }).
 * The table scrolls sideways with edge shadows when the card is narrow.
 */
export function HeatmapTable({
  caption,
  dayHeading,
  hours,
  rows,
  legend,
}: {
  caption: string;
  dayHeading: string;
  hours: string[];
  rows: HeatmapRow[];
  legend: { label: string; low: string; high: string; aria: string };
}) {
  return (
    <div className="flex min-w-0 flex-col">
      <div className="insight-scroll-shadow min-h-[250px] overflow-x-auto">
        <table className="w-full border-separate border-spacing-[3px] text-center text-xs">
          <caption className="sr-only">{caption}</caption>
          <thead>
            <tr>
              <th scope="col">
                <span className="sr-only">{dayHeading}</span>
              </th>
              {hours.map((hour) => (
                <th key={hour} scope="col" className="font-medium whitespace-nowrap text-muted-foreground">
                  {hour}
                </th>
              ))}
              <th scope="col" className="font-medium whitespace-nowrap text-muted-foreground">
                {dayHeading}
              </th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.day}>
                <th scope="row" className="pe-1.5 text-start font-medium whitespace-nowrap text-muted-foreground">
                  {row.day}
                </th>
                {row.cells.map((cell, index) => (
                  <td key={hours[index] ?? index} aria-label={cell.label} title={cell.title} className={`${CELL} ${cell.sparse ? SPARSE : LEVEL[cell.level] ?? LEVEL[0]}`}>
                    {cell.text}
                  </td>
                ))}
                <td aria-label={row.total.label} title={row.total.title} className={`${CELL} font-semibold ${row.total.sparse ? SPARSE : 'text-foreground'}`}>
                  {row.total.text}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <HeatmapLegend {...legend} />
    </div>
  );
}

function HeatmapLegend({ label, low, high, aria }: { label: ReactNode; low: ReactNode; high: ReactNode; aria: string }) {
  return (
    <div role="group" aria-label={aria} className="mt-2.5 flex flex-wrap items-center gap-x-2 gap-y-1.5 text-[11px] leading-snug text-muted-foreground">
      <span className="font-semibold text-foreground">{label}</span>
      <span aria-hidden="true" className="inline-flex items-center gap-[3px]">
        {LEVEL.map((level, index) => (
          <span key={index} className={`inline-block h-3 w-[18px] rounded-[3px] ${level}`} />
        ))}
      </span>
      <span>{low}</span>
      <span>{high}</span>
    </div>
  );
}
