import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';

/**
 * A table row as a phone card, for DataTable's `mobile` slot on the record pages (the production case card): the
 * title over a muted subtitle with the status at the end, a row of details with `aside` pushed to the end (a date),
 * then the actions at the end. With `to` the title is a link stretched over the whole card, so a tap anywhere opens
 * the record while the actions stay their own buttons. `inactive` dims it (an on-hold or closed case).
 * It is a list item: DataTable puts it in its list.
 */
export interface RecordCardProps {
  title: ReactNode;
  subtitle?: ReactNode;
  /** A StatusDot (size="md"). */
  status?: ReactNode;
  /** Short facts in one wrapping row (body area, severity); empty ones are skipped. */
  details?: ReactNode[];
  /** The last fact, pushed to the end of the details row (a date). */
  aside?: ReactNode;
  /** RowActions variant="outlined". */
  actions?: ReactNode;
  /** A panel path the card opens. */
  to?: string;
  /** The link's accessible name ("View case Knee sprain"); defaults to the title. */
  label?: string;
  inactive?: boolean;
}

const LINKED =
  'hover:border-primary hover:bg-primary-tint has-[[data-card-link]:focus-visible]:border-primary has-[[data-card-link]:focus-visible]:bg-primary-tint has-[[data-card-link]:focus-visible]:outline-2 has-[[data-card-link]:focus-visible]:-outline-offset-2 has-[[data-card-link]:focus-visible]:outline-primary';

export function RecordCard({ title, subtitle, status, details = [], aside, actions, to, label, inactive = false }: RecordCardProps) {
  const shown = details.filter((detail) => detail !== null && detail !== undefined && detail !== false && detail !== '');

  return (
    // A list item for DataTable's phone list (a role="list" group), like ListRow.
    <div
      role="listitem"
      data-slot="record-card"
      data-inactive={inactive ? '' : undefined}
      className={cn(
        'relative flex flex-col gap-2 border-s-3 border-transparent p-4 transition-[background-color,border-color,opacity] duration-150 ease-[ease]',
        to !== undefined && LINKED,
        inactive && 'opacity-65 hover:opacity-85 has-[[data-card-link]:focus-visible]:opacity-85',
      )}
    >
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0 flex-1">
          <p className="m-0 truncate text-sm font-medium text-foreground">
            {to !== undefined ? (
              <PanelLink to={to} aria-label={label} data-card-link="" className="text-inherit no-underline outline-none after:absolute after:inset-0 after:content-['']">
                {title}
              </PanelLink>
            ) : (
              title
            )}
          </p>
          {subtitle !== undefined && subtitle !== null && subtitle !== '' ? <p className="m-0 mt-0.5 truncate text-xs text-faint-foreground">{subtitle}</p> : null}
        </div>
        {status !== undefined ? <span className="shrink-0">{status}</span> : null}
      </div>
      {shown.length > 0 || aside !== undefined ? (
        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
          {shown.map((detail, index) => (
            <span key={index}>{detail}</span>
          ))}
          {aside !== undefined ? <span className="ms-auto">{aside}</span> : null}
        </div>
      ) : null}
      {actions !== undefined ? <div className="relative z-[1] flex justify-end">{actions}</div> : null}
    </div>
  );
}
