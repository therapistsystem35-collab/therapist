import { forwardRef, useMemo, type CSSProperties } from 'react';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';
import type { CalendarOptions, DayHeaderContentArg, EventContentArg, EventMountArg } from '@fullcalendar/core';
import './fullcalendar.css';

/**
 * Calendar — FullCalendar 6 wrapper with the shared defaults (Physio Appointments). Page-specific behavior (agendas, custom day headers, event rendering, drag
 * confirmation, event source) is passed by the page; anything passed overrides these defaults.
 *
 * Important default: timeZone 'UTC' is a wall-clock coercion — the server sends offset-less stored wall
 * clocks, so the grid shows exactly what the detail modal shows whatever the browser's zone is.
 * Styling comes from ./fullcalendar.css, scoped under the two wrappers rendered here.
 *
 * A page must pass a stable `events` function (useCallback): FullCalendar treats a new function as a
 * new event source, drops what it has and fetches again, so an inline one loops on every render.
 */
const phone = () => typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;
const narrow = () => typeof window !== 'undefined' && window.matchMedia('(max-width: 480px)').matches;

/** The grid fills the window below the page header, never shorter than a working day at a glance. */
const gridHeight = () => (typeof window === 'undefined' ? 720 : Math.max(600, window.innerHeight - 260));

/** During the working day the grid opens an hour before now, so the next appointments are in view; outside it, at 8 AM. */
const scrollTime = () => {
  const hour = new Date().getHours() - 1;
  return hour >= 7 && hour <= 17 ? `${String(hour).padStart(2, '0')}:00:00` : '08:00:00';
};

const locale = () => (typeof document !== 'undefined' && document.documentElement.lang !== '' ? document.documentElement.lang : 'en');

/**
 * Day header: month, the short weekday alone; week, the short weekday over "Nov 16"; day, the long weekday over "Nov 20".
 * Today's header is coloured by the CSS (no circle).
 */
function dayHeader(arg: DayHeaderContentArg) {
  const format = (options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat(locale(), { timeZone: 'UTC', ...options }).format(arg.date);
  if (arg.view.type.startsWith('dayGrid')) {
    return <span className="appt-day-head__weekday">{format({ weekday: 'short' })}</span>;
  }

  return (
    <span className="appt-day-head">
      <span className="appt-day-head__weekday">{format({ weekday: arg.view.type === 'timeGridDay' ? 'long' : 'short' })}</span>
      <span className="appt-day-head__number">{format({ month: 'short', day: 'numeric' })}</span>
    </span>
  );
}

/**
 * Event card. Month: time, then the patient (the location icon is drawn before the name by the CSS). Time grid: the patient,
 * then the time, then the appointment type when the detail carries one.
 */
function eventCard(arg: EventContentArg) {
  const detail = arg.event.extendedProps.detail as { typeLabel?: string } | undefined;
  const type = detail?.typeLabel;
  const month = arg.view.type.startsWith('dayGrid');
  const time = arg.timeText !== '' ? <span className="appt-ev__time">{arg.timeText}</span> : null;
  const title = <span className="fc-event-title appt-ev__title">{arg.event.title}</span>;

  return (
    <span className="appt-ev">
      {month ? time : null}
      {title}
      {month ? null : time}
      {type !== undefined && type !== '' && !month ? <span className="appt-ev__meta">{type}</span> : null}
    </span>
  );
}

/** The native tooltip: "9 AM · Ali Haddad", with the online-booked words added so a clipped badge is still readable. */
function eventTooltip(onlineLabel: string | undefined) {
  return (arg: EventMountArg) => {
    const online = onlineLabel !== undefined && arg.el.classList.contains('appt-fc-event--online') ? ` · ${onlineLabel}` : '';
    arg.el.title = `${arg.timeText !== '' ? `${arg.timeText} · ` : ''}${arg.event.title}${online}`;
  };
}

export function calendarDefaults(): CalendarOptions {
  return {
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
    initialView: 'timeGridWeek',
    timeZone: 'UTC',
    headerToolbar: false,
    firstDay: 0,
    showNonCurrentDates: !phone(),
    fixedWeekCount: !phone(),
    nowIndicator: true,
    allDaySlot: false,
    height: phone() ? 'auto' : gridHeight(),
    slotEventOverlap: false,
    slotMinTime: '06:00:00',
    slotMaxTime: '24:00:00',
    slotDuration: '00:30:00',
    slotLabelInterval: '01:00',
    scrollTime: scrollTime(),
    eventMinHeight: 26,
    eventDisplay: 'block',
    eventTimeFormat: { hour: 'numeric', minute: '2-digit', omitZeroMinute: true, meridiem: 'short' },
    slotLabelFormat: { hour: 'numeric', minute: '2-digit', omitZeroMinute: true, meridiem: 'short' },
    dayMaxEvents: narrow() ? 1 : 3,
    dayHeaderContent: dayHeader,
    eventContent: eventCard,
    editable: true,
    eventStartEditable: true,
    eventDurationEditable: true,
  };
}

/** `onlineLabel`: the badge on online-booked events, in the page language. Pass a ref to reach the FullCalendar API (`ref.current?.getApi()`), e.g. for prev/next/today buttons. */
export const Calendar = forwardRef<FullCalendar, CalendarOptions & { onlineLabel?: string }>(function Calendar({ onlineLabel, ...options }, ref) {
  const defaults = calendarDefaults();
  const tooltip = useMemo(() => eventTooltip(onlineLabel), [onlineLabel]);
  const isTimeGrid = String(options.initialView ?? defaults.initialView).startsWith('timeGrid');

  return (
    <div className="appointments-page" style={onlineLabel === undefined ? undefined : ({ '--appt-online-label': JSON.stringify(onlineLabel) } as CSSProperties)}>
      <div className="appt-fc-root">
        <FullCalendar ref={ref} {...defaults} eventDidMount={tooltip} expandRows={!isTimeGrid} {...options} />
      </div>
    </div>
  );
});
