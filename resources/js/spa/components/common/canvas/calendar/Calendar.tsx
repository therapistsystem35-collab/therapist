import { forwardRef, type CSSProperties } from 'react';
import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import interactionPlugin from '@fullcalendar/interaction';
import type { CalendarOptions } from '@fullcalendar/core';
import './fullcalendar.css';

/**
 * Calendar — FullCalendar 6 wrapper with the shared defaults (Physio Appointments). Page-specific behavior (agendas, custom day headers, event rendering, drag
 * confirmation, event source) is passed by the page; anything passed overrides these defaults.
 *
 * Important default: timeZone 'UTC' is a wall-clock coercion — the server sends offset-less stored wall
 * clocks, so the grid shows exactly what the detail modal shows whatever the browser's zone is.
 * Styling comes from ./fullcalendar.css, scoped under the two wrappers rendered here.
 */
const phone = () => typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches;
const narrow = () => typeof window !== 'undefined' && window.matchMedia('(max-width: 480px)').matches;

export function calendarDefaults(): CalendarOptions {
  return {
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
    initialView: 'timeGridDay',
    timeZone: 'UTC',
    headerToolbar: false,
    firstDay: 0,
    showNonCurrentDates: !phone(),
    fixedWeekCount: !phone(),
    nowIndicator: true,
    allDaySlot: false,
    height: phone() ? 'auto' : 'parent',
    slotEventOverlap: true,
    slotMinTime: '06:00:00',
    slotMaxTime: '24:00:00',
    scrollTime: '08:00:00',
    eventTimeFormat: { hour: 'numeric', minute: '2-digit', omitZeroMinute: true, meridiem: 'short' },
    slotLabelFormat: { hour: 'numeric', minute: '2-digit', omitZeroMinute: true, meridiem: 'short' },
    eventBackgroundColor: 'transparent',
    eventBorderColor: 'transparent',
    eventTextColor: 'inherit',
    dayMaxEvents: narrow() ? 1 : 3,
    editable: true,
    eventStartEditable: true,
    eventDurationEditable: true,
  };
}

/** `onlineLabel`: the badge on online-booked events, in the page language. Pass a ref to reach the FullCalendar API (`ref.current?.getApi()`), e.g. for prev/next/today buttons. */
export const Calendar = forwardRef<FullCalendar, CalendarOptions & { onlineLabel?: string }>(function Calendar({ onlineLabel, ...options }, ref) {
  const defaults = calendarDefaults();
  const isTimeGrid = String(options.initialView ?? defaults.initialView).startsWith('timeGrid');

  return (
    <div className="appointments-page" style={onlineLabel === undefined ? undefined : ({ '--appt-online-label': JSON.stringify(onlineLabel) } as CSSProperties)}>
      <div className="appt-fc-root">
        <FullCalendar ref={ref} {...defaults} expandRows={!isTimeGrid} {...options} />
      </div>
    </div>
  );
});
