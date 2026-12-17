import type { WhatsAppSummary } from '@/lib/api/admin/whatsappMessages';
import { formatCount, formatRate, messageCount } from '../whatsappMessageDisplay';

const ROOT = 'whatsapp-reminders-page';

function cardClass(accent: string | null, active: boolean, isStatic = false): string {
  return [`${ROOT}__card`, accent !== null ? `${ROOT}__card--${accent}` : '', active ? `${ROOT}__card--active` : '', isStatic ? `${ROOT}__card--static` : ''].filter(Boolean).join(' ');
}

/** The six summary cards. A click always sets the filter (no toggle), as main's filterByCard and filterByReason do. */
export function SummaryCards({
  summary,
  periodLabel,
  status,
  reason,
  onStatus,
  onReason,
}: {
  summary: WhatsAppSummary | undefined;
  periodLabel: string;
  status: string;
  reason: string;
  onStatus: (status: string) => void;
  onReason: (reason: string) => void;
}) {
  const count = (value: number | undefined) => (value !== undefined ? formatCount(value) : '…');
  const top = summary?.top_reason ?? null;

  return (
    <section className={`${ROOT}__summary`} aria-label={`Summary for ${periodLabel}`}>
      <p className={`${ROOT}__summary-caption`}>{periodLabel}</p>
      <div className={`${ROOT}__cards`}>
        <button type="button" className={cardClass(null, status === 'sent')} onClick={() => onStatus('sent')} data-card="sent">
          <span className={`${ROOT}__card-label`}>Sent</span>
          <strong className={`${ROOT}__card-value`}>{count(summary?.sent)}</strong>
          <span className={`${ROOT}__card-note`}>Accepted by Meta</span>
        </button>
        <button type="button" className={cardClass('teal', status === 'delivered')} onClick={() => onStatus('delivered')} data-card="delivered">
          <span className={`${ROOT}__card-label`}>Delivered</span>
          <strong className={`${ROOT}__card-value`}>{count(summary?.delivered)}</strong>
          <span className={`${ROOT}__card-note`}>Reached the phone</span>
        </button>
        <button type="button" className={cardClass('green', status === 'read')} onClick={() => onStatus('read')} data-card="read">
          <span className={`${ROOT}__card-label`}>Read (reported)</span>
          <strong className={`${ROOT}__card-value`}>{count(summary?.read)}</strong>
          <span className={`${ROOT}__card-note`}>
            {summary === undefined ? '' : summary.read_percent !== null ? `At least ${summary.read_percent}% of delivered` : 'Nothing delivered yet'}
          </span>
        </button>
        <button type="button" className={cardClass('red', status === 'problems')} onClick={() => onStatus('problems')} data-card="failed">
          <span className={`${ROOT}__card-label`}>Failed</span>
          <strong className={`${ROOT}__card-value`}>{count(summary?.problems)}</strong>
          <span className={`${ROOT}__card-split`}>
            <span>Not sent: {count(summary?.not_sent)}</span>
            <span>Failed after sending: {count(summary?.failed)}</span>
          </span>
        </button>
        <button type="button" className={cardClass('red', false)} onClick={() => onStatus('problems')} data-card="failure-rate">
          <span className={`${ROOT}__card-label`}>Failure rate</span>
          <strong className={`${ROOT}__card-value`}>{summary === undefined ? '…' : summary.failure_rate !== null ? formatRate(summary.failure_rate) : 'None yet'}</strong>
          <span className={`${ROOT}__card-note`}>Of messages sent or refused</span>
        </button>
        {top !== null ? (
          <button type="button" className={cardClass('navy', reason === top.reason)} onClick={() => onReason(top.reason)} data-card="top-reason">
            <span className={`${ROOT}__card-label`}>Top failure reason</span>
            <strong className={`${ROOT}__card-value ${ROOT}__card-value--text`}>{top.label}</strong>
            <span className={`${ROOT}__card-note`}>{messageCount(top.count)}</span>
          </button>
        ) : (
          <div className={cardClass('navy', false, true)} data-card="top-reason">
            <span className={`${ROOT}__card-label`}>Top failure reason</span>
            <strong className={`${ROOT}__card-value ${ROOT}__card-value--text`}>{summary === undefined ? '…' : 'No failures'}</strong>
            <span className={`${ROOT}__card-note`}>In this period</span>
          </div>
        )}
      </div>
    </section>
  );
}
