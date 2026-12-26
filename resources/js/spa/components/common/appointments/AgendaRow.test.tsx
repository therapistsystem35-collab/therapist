// @vitest-environment jsdom
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import type { EventDisplayInfo } from '@fullcalendar/react';
import { eventCard } from '@/components/common/canvas/calendar/calendarDefaults';
import type { CalendarEvent } from '@/lib/api/physio/appointments';
import { AgendaRow } from './AgendaRow';
import { toAgendaItems } from './agendaModel';

const pending = (held: boolean): CalendarEvent => ({
  id: 'r1', title: 'Request: Rima', start: '2026-06-12T14:00:00', end: '2026-06-12T14:45:00',
  className: 'appt-fc-event appt-fc-event--pending', extendedProps: { status: 'pending', pending_request: true, held, request_id: 1 },
} as unknown as CalendarEvent);

const online: CalendarEvent = {
  id: 'a1', title: 'Rima', start: '2026-06-12T09:00:00', end: '2026-06-12T09:45:00',
  className: 'appt-fc-event appt-fc-event--scheduled appt-fc-event--online', extendedProps: { appointment_id: 5 },
} as unknown as CalendarEvent;

const markup = (event: CalendarEvent) => renderToStaticMarkup(<AgendaRow item={toAgendaItems([event], undefined)[0]} onOpen={() => undefined} onlineLabel="Online booked" />);

describe('held proposed time in the calendar', () => {
  it('styles a held request as held in the agenda rows, and a plain request not', () => {
    expect(markup(pending(true))).toContain('data-held="true"');
    expect(markup(pending(true))).toContain('repeating-linear-gradient');
    expect(markup(pending(false))).not.toContain('data-held');
  });

  it('styles the calendar chip as held, and keeps a confirmed online booking looking booked', () => {
    const arg = (event: CalendarEvent) => ({ event: { title: event.title, className: event.className, extendedProps: event.extendedProps }, timeText: '2:00 PM', view: { type: 'timeGridWeek' } }) as unknown as EventDisplayInfo;

    expect(renderToStaticMarkup(eventCard(arg(pending(true))))).toContain('data-appt-held="true"');
    expect(renderToStaticMarkup(eventCard(arg(online), 'Online booked'))).not.toContain('data-appt-held');
    expect(markup(online)).toContain('Online booked');
    expect(markup(online)).not.toContain('data-held');
  });
});
