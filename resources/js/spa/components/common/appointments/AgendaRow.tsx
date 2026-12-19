import { Building2Icon, GlobeIcon, HouseIcon, Icon } from '@/components/common/icons';
import { HELD_STRIPES, type AgendaItem, type AgendaStatus, startTime, timeRange } from './agendaModel';

/** The row's fill, text and start edge per status: the same tokens as the calendar chips, so light and dark match. */
const STATUS_ROW: Record<AgendaStatus, string> = {
  scheduled: 'border-transparent border-s-[color:var(--appt-status-scheduled-accent)] bg-[var(--appt-status-scheduled-bg)] text-[var(--appt-status-scheduled-text)]',
  completed: 'border-transparent border-s-[color:var(--appt-status-completed-accent)] bg-[var(--appt-status-completed-bg)] text-[var(--appt-status-completed-text)]',
  missed: 'border-transparent border-s-[color:var(--appt-status-missed-accent)] bg-[var(--appt-status-missed-bg)] text-[var(--appt-status-missed-text)]',
  cancelled: 'border-transparent border-s-[color:var(--appt-status-cancelled-accent)] bg-[var(--appt-status-cancelled-bg)] text-[var(--appt-status-cancelled-text)]',
  pending: 'border-dashed border-[color:var(--appt-pending-border)] bg-[var(--appt-pending-bg)] text-[var(--appt-pending-text)]',
};

/** Online booking keeps the teal edge on a scheduled or completed row; missed and cancelled keep their red and grey. */
const ONLINE_EDGE = 'border-s-[color:var(--appt-online-accent)]';

/** One appointment as a full-width button: time range, location icon, patient, type. It opens the same detail as clicking the calendar chip. */
export function AgendaRow({ item, onOpen, onlineLabel }: { item: AgendaItem; onOpen: (item: AgendaItem) => void; onlineLabel: string }) {
  const edge = item.online && (item.status === 'scheduled' || item.status === 'completed') ? ONLINE_EDGE : '';
  const name = [startTime(item), item.name, item.typeLabel, item.statusLabel].filter((part) => part !== '').join(', ');

  return (
    <button
      type="button"
      aria-label={item.online ? `${name}, ${onlineLabel}` : name}
      onClick={() => onOpen(item)}
      className={`grid min-h-11 w-full min-w-0 grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1 rounded-md border border-s-4 p-3 text-start text-[13px] sm:grid-cols-[8.5rem_1fr_auto] ${STATUS_ROW[item.status]} ${edge} ${item.held ? HELD_STRIPES : ''}`}
      data-held={item.held ? 'true' : undefined}
    >
      <span className="text-xs font-medium tabular-nums">{timeRange(item)}</span>
      <span className="order-last col-span-2 flex min-w-0 items-center gap-1.5 sm:order-none sm:col-span-1">
        <Icon icon={item.online ? GlobeIcon : item.privateLocation ? HouseIcon : Building2Icon} />
        <span className="truncate font-medium">{item.name}</span>
      </span>
      {item.typeLabel !== '' ? <span className="truncate text-xs opacity-80">{item.typeLabel}</span> : <span aria-hidden="true" />}
    </button>
  );
}

/** The rows of one day. */
export function AgendaDayList({ items, onOpen, onlineLabel }: { items: AgendaItem[]; onOpen: (item: AgendaItem) => void; onlineLabel: string }) {
  return (
    <ul className="flex flex-col gap-1.5">
      {items.map((item) => (
        <li key={item.id}>
          <AgendaRow item={item} onOpen={onOpen} onlineLabel={onlineLabel} />
        </li>
      ))}
    </ul>
  );
}
