import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import timeGridPlugin from '@fullcalendar/timegrid';
import { useEffect, useRef } from 'react';
import type { CalendarEvent } from '../../lib/physio/appointmentsApi';

type AppointmentsCalendarProps = {
    events: CalendarEvent[];
    loading?: boolean;
    onRangeChange: (startIso: string, endIso: string) => void;
};

/**
 * Read-only FullCalendar mount. timeZone UTC = wall-clock coercion (Filament parity).
 * Booking / drag-write land in a later Batch E sub-slice.
 */
export function AppointmentsCalendar({
    events,
    loading = false,
    onRangeChange,
}: AppointmentsCalendarProps) {
    const hostRef = useRef<HTMLDivElement | null>(null);
    const calendarRef = useRef<Calendar | null>(null);
    const onRangeChangeRef = useRef(onRangeChange);

    useEffect(() => {
        onRangeChangeRef.current = onRangeChange;
    }, [onRangeChange]);

    useEffect(() => {
        if (!hostRef.current || calendarRef.current) {
            return;
        }

        const calendar = new Calendar(hostRef.current, {
            plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
            initialView: 'timeGridWeek',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay',
            },
            height: 'auto',
            timeZone: 'UTC',
            editable: false,
            selectable: false,
            nowIndicator: true,
            slotMinTime: '06:00:00',
            slotMaxTime: '22:00:00',
            events: [],
            datesSet: (info) => {
                onRangeChangeRef.current(info.startStr, info.endStr);
            },
        });

        calendar.render();
        calendarRef.current = calendar;

        return () => {
            calendar.destroy();
            calendarRef.current = null;
        };
    }, []);

    useEffect(() => {
        const calendar = calendarRef.current;
        if (!calendar) {
            return;
        }

        calendar.removeAllEvents();
        calendar.addEventSource(events);
    }, [events]);

    return (
        <div className="relative overflow-hidden rounded-lg border border-zinc-200 bg-white p-2">
            {loading ? (
                <div className="pointer-events-none absolute inset-0 z-10 bg-white/50" aria-hidden />
            ) : null}
            <div ref={hostRef} className="tl-appointments-calendar min-h-[32rem]" />
        </div>
    );
}
