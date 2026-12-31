import 'temporal-polyfill/global';
import type { CalendarOptions, DayHeaderInfo, EventDisplayInfo, PluginInput } from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/react/daygrid';
import interactionPlugin from '@fullcalendar/react/interaction';
import timeGridPlugin from '@fullcalendar/react/timegrid';
import arLocale from '@fullcalendar/react/locales/ar';
import frLocale from '@fullcalendar/react/locales/fr';
import { chainText, TYPE_KEYS } from '@/components/common/appointments/appointmentText';
import { HELD_STRIPES } from '@/components/common/appointments/agendaModel';
import { Tooltip } from '@/components/common/Tooltip';
import { intlLocale } from '@/lib/dates/format';
import { getActiveNumerals } from '@/lib/i18n/t';
import { directionOf, normalizeLocale, type Locale } from '@/lib/i18n/translator';

const phone = (): boolean => typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;

/**
 * FullCalendar's feed uses UTC as a wall-clock container. Give its now marker
 * the browser's local wall time encoded as UTC so it tracks the visible clock,
 * while event times remain in the clinic wall-clock format.
 */
export const localWallClockNow = (date: Date = new Date()): Date =>
  new Date(Date.UTC(
    date.getFullYear(), date.getMonth(), date.getDate(),
    date.getHours(), date.getMinutes(), date.getSeconds(), date.getMilliseconds(),
  ));

/**
 * During the working day the grid opens an hour before now; outside it, at 8 AM.
 * `now` is the clinic wall clock ('2026-11-20T10:30:00').
 */
export const scrollTime = (now?: string): string => {
  const clinicHour = now === undefined ? Number.NaN : Number.parseInt(now.slice(11, 13), 10);
  const hour = (Number.isNaN(clinicHour) ? new Date().getHours() : clinicHour) - 1;
  return hour >= 7 && hour <= 17 ? `${String(hour).padStart(2, '0')}:00:00` : '08:00:00';
};

const pageLocale = (): Locale => normalizeLocale(typeof document !== 'undefined' ? document.documentElement.lang : null);
const localeTag = (): string => intlLocale(pageLocale());

/** FullCalendar Arabic locale with Latin digits in physio (`ar-u-nu-latn`). */
const latinArabic = { ...arLocale, code: 'ar-u-nu-latn' };
const fullCalendarArabic = () => (getActiveNumerals() === 'latn' ? latinArabic : arLocale);

function dayHeader(arg: DayHeaderInfo) {
  if (arg.inPopover) return arg.text;

  const format = (options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat(localeTag(), { timeZone: 'UTC', ...options }).format(arg.date);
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

function eventTooltipLabel(arg: EventDisplayInfo, onlineLabel: string | undefined): string {
  const eventClass = arg.event.className;
  const classes = typeof eventClass === 'string' ? eventClass : '';
  const online = onlineLabel !== undefined && classes.includes('appt-fc-event--online') ? ` · ${onlineLabel}` : '';
  return `${arg.timeText !== '' ? `${arg.timeText} · ` : ''}${arg.event.title}${online}`;
}

/** Finds the event cards in tests: FullCalendar hashes its own `.fc-event` class. */
export const CALENDAR_EVENT_SELECTOR = '[data-appt-tip]';

/** Event card with kit Tooltip (same copy as the old native `title`). `data-appt-tip` keeps Vitest selectors stable. */
export function eventCard(arg: EventDisplayInfo, onlineLabel?: string) {
  const detail = arg.event.extendedProps.detail as { typeLabel?: string; typeClass?: string } | undefined;
  const type = detail?.typeLabel === undefined ? undefined : chainText(TYPE_KEYS, detail.typeClass ?? '', detail.typeLabel);
  const month = arg.view.type.startsWith('dayGrid');
  const time = arg.timeText !== '' ? <span className="appt-ev__time">{arg.timeText}</span> : null;
  const title = <span className="fc-event-title appt-ev__title">{arg.event.title}</span>;
  const tip = eventTooltipLabel(arg, onlineLabel);
  const held = arg.event.extendedProps.held === true;

  // Month: no Tooltip wrapper — FC measures chip height for dayMaxEvents / "+N more".
  const chip = (
    <span className={`appt-ev appt-fc-motion${month ? ' appt-ev--month' : ''}${held ? ` ${HELD_STRIPES}` : ''}`} data-appt-tip={tip} data-appt-held={held ? 'true' : undefined} title={month ? tip : undefined}>
      {month ? (
        <>
          {time}
          {title}
        </>
      ) : (
        <>
          {title}
          <span className="appt-ev__details">
            {time}
            {time !== null && type !== undefined && type !== '' ? <span aria-hidden="true">·</span> : null}
            {type !== undefined && type !== '' ? <span className="appt-ev__meta">{type}</span> : null}
          </span>
        </>
      )}
    </span>
  );

  return month ? chip : <Tooltip label={tip}>{chip}</Tooltip>;
}

/**
 * Shared FullCalendar 7 defaults for Physio Appointments.
 * `timeZone: 'UTC'` coerces offset-less wall clocks from the feed.
 * Pass a theme plugin (`classic` / `monarch`) — FC7 requires one.
 */
export function calendarDefaults(onlineLabel?: string, themePlugin?: PluginInput): CalendarOptions {
  const locale = pageLocale();
  return {
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin, ...(themePlugin === undefined ? [] : [themePlugin])],
    initialView: 'timeGridWeek',
    timeZone: 'UTC',
    headerToolbar: false,
    locale: locale === 'ar' ? fullCalendarArabic() : locale === 'fr' ? frLocale : 'en',
    direction: directionOf(locale),
    firstDay: 0,
    showNonCurrentDates: !phone(),
    fixedWeekCount: !phone(),
    nowIndicator: true,
    allDaySlot: false,
    height: phone() ? 'auto' : '100%',
    slotEventOverlap: false,
    slotMinTime: '06:00:00',
    slotMaxTime: '24:00:00',
    slotDuration: '00:30:00',
    scrollTime: scrollTime(),
    eventMinHeight: 26,
    eventDisplay: 'block',
    eventTimeFormat: { hour: 'numeric', minute: '2-digit', omitZeroMinute: true, meridiem: 'short' },
    // Month cells: show only what fits, then "+N more" (FC's own layout math).
    dayMaxEvents: phone() ? 1 : true,
    moreLinkClick: 'popover',
    // FullCalendar portals the dialog to <body>. Restore the grid's two styling scopes.
    popoverClass: 'appointments-page appt-fc-popover',
    dayCellInnerClass: ({ inPopover }) => inPopover ? 'appt-fc-root' : '',
    dayHeaderClass: ({ inPopover }) => inPopover ? 'appt-fc-popover-header' : '',
    dayHeaderContent: dayHeader,
    eventContent: (arg) => eventCard(arg, onlineLabel),
    editable: true,
    eventStartEditable: true,
    eventDurationEditable: true,
  };
}
