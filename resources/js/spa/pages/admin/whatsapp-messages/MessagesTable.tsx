import type { ComponentType, SVGProps } from 'react';
import { BanIcon, CheckIcon, CircleCheckIcon, ArrowUpDownIcon, ClockIcon, MessagesSquareIcon, SendIcon, TriangleAlertIcon } from '@/components/common/icons';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import type { WhatsAppMessageRow } from '@/lib/api/admin/whatsappMessages';
import type { RangePageMeta } from '@/lib/api/types';
import { formatCount, pageWindow } from '../whatsappMessageDisplay';

const ROOT = 'whatsapp-reminders-page';

const STATUS_ICONS: Record<string, ComponentType<SVGProps<SVGSVGElement>>> = {
  queued: ClockIcon,
  not_sent: BanIcon,
  sent: SendIcon,
  delivered: CheckIcon,
  read: CircleCheckIcon,
  failed: TriangleAlertIcon,
};

/**
 * The Messages panel body: the heading ("Messages", Newest first, Messages per page), then the table (or skeleton rows,
 * the error with retry, or main's empty state) and the pagination summary with Previous, a five page window and Next.
 */
export function MessagesTable({
  rows,
  meta,
  loading,
  refetching,
  error,
  onRetry,
  perPage,
  perPageOptions,
  filtered,
  onView,
  onPage,
  onPerPage,
}: {
  rows: WhatsAppMessageRow[];
  meta: RangePageMeta | undefined;
  loading: boolean;
  refetching: boolean;
  error: boolean;
  onRetry: () => void;
  perPage: number;
  perPageOptions: number[];
  filtered: boolean;
  onView: (id: string) => void;
  onPage: (page: number) => void;
  onPerPage: (perPage: number) => void;
}) {
  return (
    <>
      <div className={`${ROOT}__table-heading`}>
        <h2>Messages</h2>
        <div className={`${ROOT}__table-controls`}>
          <span className={`${ROOT}__order`}><ArrowUpDownIcon aria-hidden="true" />Newest first</span>
          <label className={`${ROOT}__per-page`}>
            <span>Per page</span>
            <select value={perPage} onChange={(event) => onPerPage(Number(event.target.value))} aria-label="Messages per page">
              {perPageOptions.map((option) => (
                <option key={option} value={option}>{option}</option>
              ))}
            </select>
          </label>
        </div>
      </div>

      <div className={`${ROOT}__table-section${refetching ? ` ${ROOT}__table-section--busy` : ''}`} aria-busy={loading || refetching}>
        {loading ? (
          <div className={`${ROOT}__skeleton`} role="status" aria-label="Loading messages">
            {[0, 1, 2, 3, 4].map((index) => (
              <div key={index} className={`${ROOT}__skeleton-row`} />
            ))}
          </div>
        ) : error ? (
          <div className={`${ROOT}__state`}>
            <ErrorState kind="load" size="compact" onRetry={onRetry} />
          </div>
        ) : rows.length === 0 ? (
          filtered ? (
            <EmptyState icon={MessagesSquareIcon} title="No messages match these filters" description="Try another search, a longer period, or clear the filters." />
          ) : (
            <EmptyState icon={MessagesSquareIcon} title="No messages yet" description="WhatsApp messages sent in this period will appear here." />
          )
        ) : (
          <>
            <div className={`${ROOT}__table-wrap`} role="region" aria-label="Messages table" tabIndex={0}>
              <table className={`${ROOT}__table`}>
                <caption className={`${ROOT}__sr-only`}>WhatsApp messages, newest first. Open View for the details and timeline.</caption>
                <thead>
                  <tr>
                    <th scope="col">#</th>
                    <th scope="col">Sent</th>
                    <th scope="col">From</th>
                    <th scope="col">To</th>
                    <th scope="col">Type</th>
                    <th scope="col">About</th>
                    <th scope="col">Status</th>
                    <th scope="col">Last update</th>
                    <th scope="col"><span className={`${ROOT}__sr-only`}>Actions</span></th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((row, index) => (
                    <MessageRow key={row.id} row={row} number={(meta?.from ?? 1) + index} onView={onView} />
                  ))}
                </tbody>
              </table>
            </div>

            {meta !== undefined ? <Pagination meta={meta} onPage={onPage} /> : null}
          </>
        )}
      </div>
    </>
  );
}

function MessageRow({ row, number, onView }: { row: WhatsAppMessageRow; number: number; onView: (id: string) => void }) {
  const StatusIcon = STATUS_ICONS[row.status] ?? ClockIcon;

  return (
    <tr className={row.is_problem ? `${ROOT}__row--problem` : undefined}>
      <td data-label="#" className={`${ROOT}__row-number`}>{number}</td>
      <td data-label="Sent">
        <time dateTime={row.sent_iso} className={`${ROOT}__nowrap`} title={row.sent_label}>{row.sent_date}, {row.sent_time}</time>
        <small className={`${ROOT}__nowrap`}>{row.sent_relative}</small>
      </td>
      <td data-label="From">
        <span className={`${ROOT}__primary ${ROOT}__truncate`} title={row.from_name}>{row.from_name}</span>
        {row.from_note !== '' ? <small className={`${ROOT}__truncate`} title={row.from_note}>{row.from_note}</small> : null}
      </td>
      <td data-label="To">
        <span className={`${ROOT}__primary ${ROOT}__truncate`} title={row.to_name}>{row.to_name}</span>
        {row.to_note !== '' || row.is_guardian ? (
          <span className={`${ROOT}__subline`}>
            {row.to_note !== '' ? <small className={`${ROOT}__truncate`} title={row.to_note}>{row.to_note}</small> : null}
            {row.is_guardian ? <span className={`${ROOT}__tag`}>Guardian</span> : null}
          </span>
        ) : null}
      </td>
      <td data-label="Type">
        <span className={`${ROOT}__template${row.is_private ? ` ${ROOT}__template--private` : ''}`}>{row.type_label}</span>
      </td>
      <td data-label="About">
        {row.about_label !== null ? (
          <>
            <span className={`${ROOT}__primary ${ROOT}__nowrap`} title={row.about_title ?? undefined}>{row.about_label}</span>
            <small className={`${ROOT}__clamp`} dir="auto" title={row.about_note}>{row.about_note}</small>
          </>
        ) : (
          <span className={`${ROOT}__muted`}>—</span>
        )}
      </td>
      <td data-label="Status">
        <div className={`${ROOT}__status`}>
          <span className={`${ROOT}__badge ${ROOT}__badge--${row.status_tone}`} title={row.status_title}>
            <StatusIcon aria-hidden="true" />
            {row.status_label}
          </span>
          {row.reason !== null ? <small className={`${ROOT}__reason ${ROOT}__truncate`} title={row.reason}>{row.reason}</small> : null}
          {row.is_backfill ? <span className={`${ROOT}__tag ${ROOT}__tag--muted`} title="Recorded from older records by whatsapp:backfill-log">Older record</span> : null}
        </div>
      </td>
      <td data-label="Last update">
        {row.last_update_label !== null ? (
          <>
            <time dateTime={row.last_update_iso ?? undefined} className={`${ROOT}__nowrap`} title={row.last_update_title ?? undefined}>{row.last_update_label}</time>
            <small className={`${ROOT}__nowrap`}>{row.last_update_relative}</small>
          </>
        ) : (
          <span className={`${ROOT}__muted`}>Not recorded</span>
        )}
      </td>
      <td data-label="Details" className={`${ROOT}__row-action`}>
        <button type="button" className={`${ROOT}__button`} onClick={() => onView(row.id)} aria-label={`View message to ${row.to_name}`}>View</button>
      </td>
    </tr>
  );
}

function Pagination({ meta, onPage }: { meta: RangePageMeta; onPage: (page: number) => void }) {
  const current = meta.current_page;
  const last = meta.last_page;
  const first = meta.from ?? 0;
  const lastItem = meta.to ?? 0;

  return (
    <nav className={`${ROOT}__pagination`} aria-label="Messages pagination">
      <p aria-live="polite">Showing {formatCount(first)} to {formatCount(lastItem)} of {formatCount(meta.total)} messages</p>
      {last > 1 ? (
        <div className={`${ROOT}__pagination-controls`}>
          <button type="button" onClick={() => onPage(Math.max(1, current - 1))} disabled={current <= 1} aria-label="Previous page">Previous</button>
          {pageWindow(current, last).map((page) => (
            <button key={page} type="button" onClick={() => onPage(page)} aria-current={page === current ? 'page' : undefined}>{page}</button>
          ))}
          <button type="button" onClick={() => onPage(Math.min(last, current + 1))} disabled={current >= last} aria-label="Next page">Next</button>
        </div>
      ) : null}
    </nav>
  );
}
