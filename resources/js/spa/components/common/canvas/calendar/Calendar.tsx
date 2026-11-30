import { forwardRef, useCallback, useEffect, useMemo, useRef, type CSSProperties } from 'react';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';
import arLocale from '@fullcalendar/core/locales/ar';
import type { CalendarOptions, DatesSetArg, DayHeaderContentArg, EventContentArg, EventMountArg } from '@fullcalendar/core';
import { chainText, TYPE_KEYS } from '@/components/common/appointments/appointmentText';
import { intlLocale } from '@/lib/dates/format';
import { getActiveNumerals } from '@/lib/i18n/t';
import { normalizeLocale } from '@/lib/i18n/translator';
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

/** The grid's default height when the page does not fill its parent: the window below the page header, never shorter than a working day at a glance. */
const gridHeight = () => (typeof window === 'undefined' ? 720 : Math.max(600, window.innerHeight - 260));

/**
 * During the working day the grid opens an hour before now, so the next appointments are in view; outside it, at 8 AM.
 * `now` is the clinic wall clock the grid shows ('2026-11-20T10:30:00'); the browser clock is only the fallback until it is known.
 */
const scrollTime = (now?: string) => {
  const clinicHour = now === undefined ? Number.NaN : Number.parseInt(now.slice(11, 13), 10);
  const hour = (Number.isNaN(clinicHour) ? new Date().getHours() : clinicHour) - 1;
  return hour >= 7 && hour <= 17 ? `${String(hour).padStart(2, '0')}:00:00` : '08:00:00';
};

/** The page language for page code, and its Intl tag (Arabic digits follow the panel) for the header formatters. */
const pageLocale = () => normalizeLocale(typeof document !== 'undefined' ? document.documentElement.lang : null);
const locale = () => intlLocale(pageLocale());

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
  const detail = arg.event.extendedProps.detail as { typeLabel?: string; typeClass?: string } | undefined;
  const type = detail?.typeLabel === undefined ? undefined : chainText(TYPE_KEYS, detail.typeClass ?? '', detail.typeLabel);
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

/**
 * FullCalendar builds its Intl formatters from the locale code (`locale.codes`), so a copy of the Arabic strings with the
 * code 'ar-u-nu-latn' keeps "+N أخرى" and prints Latin digits (physio). Other panels keep the plain 'ar' locale as before.
 * Both objects are built once: FullCalendar compares options by identity, so a new locale object on every render rebuilds its
 * date environment and fires `datesSet` again, which loops when the page sets state from it (React error 185).
 */
const latinArabic = { ...arLocale, code: 'ar-u-nu-latn' };
const fullCalendarArabic = () => (getActiveNumerals() === 'latn' ? latinArabic : arLocale);

export function calendarDefaults(): CalendarOptions {
  const arabic = pageLocale() === 'ar';
  return {
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
    initialView: 'timeGridWeek',
    timeZone: 'UTC',
    headerToolbar: false,
    locale: arabic ? fullCalendarArabic() : 'en',
    direction: arabic ? 'rtl' : 'ltr',
    // Overrides the Arabic locale's Saturday start so the grid matches the English one.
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
    dayMaxEvents: narrow() ? 1 : true,
    dayHeaderContent: dayHeader,
    eventContent: eventCard,
    editable: true,
    eventStartEditable: true,
    eventDurationEditable: true,
  };
}

/**
 * `onlineLabel`: the badge on online-booked events, in the page language. Pass a ref to reach the FullCalendar API (`ref.current?.getApi()`), e.g. for prev/next/today buttons.
 * `fill`: the grid takes its parent's height (the parent must have one) instead of the window-based default.
 * `now` (a wall-clock string, passed through to FullCalendar) also sets the opening scroll once it is known.
 */
export const Calendar = forwardRef<FullCalendar, CalendarOptions & { onlineLabel?: string; fill?: boolean }>(function Calendar({ onlineLabel, fill = false, ...options }, ref) {
  const defaults = calendarDefaults();
  const tooltip = useMemo(() => eventTooltip(onlineLabel), [onlineLabel]);
  const isTimeGrid = String(options.initialView ?? defaults.initialView).startsWith('timeGrid');
  const calendar = useRef<FullCalendar | null>(null);
  const shownView = useRef<string | null>(null);
  const now = typeof options.now === 'string' ? options.now : undefined;

  const setRef = useCallback(
    (instance: FullCalendar | null) => {
      calendar.current = instance;
      if (typeof ref === 'function') {
        ref(instance);
      } else if (ref !== null) {
        ref.current = instance;
      }
    },
    [ref],
  );

  // scrollTime is an init option and the feed's clock arrives after mount, so scroll once when it is first known.
  const clockKnown = now !== undefined;
  useEffect(() => {
    if (clockKnown) {
      calendar.current?.getApi().scrollToTime(scrollTime(now));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- only when the clock first becomes known
  }, [clockKnown]);

  // Switching to another view (Week to Day, Month to Week…) opens a time grid at the same time again;
  // prev/next inside one view keeps the user's scroll.
  const datesSet = (arg: DatesSetArg) => {
    if (shownView.current !== null && shownView.current !== arg.view.type && arg.view.type.startsWith('timeGrid')) {
      arg.view.calendar.scrollToTime(scrollTime(now));
    }
    shownView.current = arg.view.type;
    options.datesSet?.(arg);
  };

  return (
    <div className={`appointments-page${fill ? ' h-full' : ''}`} style={onlineLabel === undefined ? undefined : ({ '--appt-online-label': JSON.stringify(onlineLabel) } as CSSProperties)}>
      <div className={`appt-fc-root${fill ? ' h-full' : ''}`}>
        <FullCalendar ref={setRef} {...defaults} height={fill ? '100%' : defaults.height} eventDidMount={tooltip} expandRows={!isTimeGrid} {...options} datesSet={datesSet} />
      </div>
    </div>
  );
});
