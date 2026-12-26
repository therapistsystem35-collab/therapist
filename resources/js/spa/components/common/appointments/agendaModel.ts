import { intlLocale } from '@/lib/dates/format';
import { normalizeLocale } from '@/lib/i18n/translator';
import { chainText, STATUS_KEYS, TYPE_KEYS } from './appointmentText';
import type { CalendarAppointmentDetail, CalendarEvent } from '@/lib/api/physio/appointments';

export type AgendaStatus = 'scheduled' | 'completed' | 'missed' | 'cancelled' | 'pending';

/** One appointment (or pending booking request) of the loaded feed, ready to list. Times are wall-clock strings, never shifted by the browser zone. */
export type AgendaItem = {
  id: string;
  /** `YYYY-MM-DD` of the start. */
  day: string;
  start: string;
  end: string;
  name: string;
  typeLabel: string;
  statusLabel: string;
  status: AgendaStatus;
  online: boolean;
  /** A proposed time held for a patient who has not answered: shown as held, never as booked. */
  held: boolean;
  privateLocation: boolean;
  detail: CalendarAppointmentDetail | null;
  /** The card a pending request opens. */
  requestKey: string | null;
};

export type AgendaLabels = { onlineBooked: string; requestStatus: string; requestHeld?: string };

/** A held proposed time: lighter and striped in the pending colours, so it never reads as booked. */
export const HELD_STRIPES = 'opacity-70 bg-[repeating-linear-gradient(135deg,transparent_0_6px,color-mix(in_oklab,currentColor_14%,transparent)_6px_12px)]';

const STATUSES: AgendaStatus[] = ['scheduled', 'completed', 'missed', 'cancelled', 'pending'];

/** The Intl tag of the page language (Arabic digits follow the panel). */
export const agendaLocale = (): string => intlLocale(normalizeLocale(typeof document !== 'undefined' ? document.documentElement.lang : null));

/** The feed's wall-clock string as a Date whose UTC parts are that wall clock. */
const wallDate = (value: string): Date => new Date(/(?:Z|[+-]\d\d:?\d\d)$/.test(value) ? value : `${value}Z`);

const classList = (event: CalendarEvent): string[] => {
  const value = event.className ?? (event as { classNames?: string | string[] }).classNames;
  return Array.isArray(value) ? value : typeof value === 'string' ? value.split(/\s+/).filter(Boolean) : [];
};

/** The events FullCalendar loaded for the visible range, as agenda items ordered by start. Events without a wall-clock start are skipped. */
export function toAgendaItems(events: CalendarEvent[], labels: AgendaLabels | undefined): AgendaItem[] {
  const items: AgendaItem[] = [];
  for (const event of events) {
    if (typeof event.start !== 'string') {
      continue;
    }
    const classes = classList(event);
    const status = STATUSES.find((candidate) => classes.includes(`appt-fc-event--${candidate}`)) ?? 'scheduled';
    const detail = event.extendedProps?.detail ?? null;
    items.push({
      id: String(event.extendedProps?.appointment_id ?? event.extendedProps?.request_id ?? event.id ?? `${event.start}-${event.title ?? ''}`),
      day: event.start.slice(0, 10),
      start: event.start,
      end: typeof event.end === 'string' ? event.end : event.start,
      name: event.title ?? '',
      typeLabel: detail === null ? '' : chainText(TYPE_KEYS, detail.typeClass, detail.typeLabel),
      statusLabel: status === 'pending' ? ((event.extendedProps?.held ? labels?.requestHeld : labels?.requestStatus) ?? '') : (detail === null ? '' : chainText(STATUS_KEYS, status, detail.statusLabel)),
      status,
      online: classes.includes('appt-fc-event--online'),
      held: status === 'pending' && event.extendedProps?.held === true,
      privateLocation: detail?.isPrivateLocation ?? classes.includes('appt-loc-fc-event--private'),
      detail,
      requestKey: event.extendedProps?.request_key ?? null,
    });
  }

  return items.sort((a, b) => a.start.localeCompare(b.start));
}

const clock = (value: string): string => new Intl.DateTimeFormat(agendaLocale(), { timeZone: 'UTC', hour: 'numeric', minute: '2-digit' }).format(wallDate(value)).replace(/[  ]/g, ' ');

/** "9:30 AM" */
export const startTime = (item: AgendaItem): string => clock(item.start);

/** "9:30 AM – 10:15 AM" */
export const timeRange = (item: AgendaItem): string => `${clock(item.start)} – ${clock(item.end)}`;

/** "Mon, Nov 16" */
export const dayHeading = (day: string): string => new Intl.DateTimeFormat(agendaLocale(), { timeZone: 'UTC', weekday: 'short', month: 'short', day: 'numeric' }).format(wallDate(`${day}T00:00:00`));

const isoDay = (date: Date): string => date.toISOString().slice(0, 10);

/** The seven days (`YYYY-MM-DD`) starting at the week's first day. */
export function weekDays(weekStart: Date): string[] {
  return Array.from({ length: 7 }, (_, index) => isoDay(new Date(weekStart.getTime() + index * 86_400_000)));
}

/** The days of the month that starts at `monthStart`, as `YYYY-MM-DD`. */
export function monthDays(monthStart: Date): string[] {
  const count = new Date(Date.UTC(monthStart.getUTCFullYear(), monthStart.getUTCMonth() + 1, 0)).getUTCDate();
  return Array.from({ length: count }, (_, index) => isoDay(new Date(Date.UTC(monthStart.getUTCFullYear(), monthStart.getUTCMonth(), index + 1))));
}

/** The chosen day while it is inside the visible month; otherwise today when it is, else the 1st. */
export function effectiveDay(chosen: string | null, days: string[], today: string): string {
  if (chosen !== null && days.includes(chosen)) {
    return chosen;
  }

  return days.includes(today) ? today : days[0];
}

export const itemsOn = (items: AgendaItem[], day: string): AgendaItem[] => items.filter((item) => item.day === day);
