import { Calendar, type EventDropArg } from '@fullcalendar/core';
import type { EventResizeDoneArg } from '@fullcalendar/interaction';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import timeGridPlugin from '@fullcalendar/timegrid';
import { useEffect, useRef } from 'react';
import type { CalendarEvent } from '../../lib/physio/appointmentsApi';
import { wallClockParts } from '../../lib/physio/appointmentsApi';

type AppointmentsCalendarProps = {
    events: CalendarEvent[];
    loading?: boolean;
    onRangeChange: (startIso: string, endIso: string) => void;
    onSelectSlot?: (date: string, time: string) => void;
    onEventClick?: (appointmentId: string) => void;
    onEventMove?: (appointmentId: string, date: string, time: string, durationMinutes?: number) => Promise<void> | void;
};

export function AppointmentsCalendar({
    events,
    loading = false,
    onRangeChange,
    onSelectSlot,
    onEventClick,
    onEventMove,
}: AppointmentsCalendarProps) {
    const hostRef = useRef<HTMLDivElement | null>(null);
    const calendarRef = useRef<Calendar | null>(null);
    const onRangeChangeRef = useRef(onRangeChange);
    const onSelectSlotRef = useRef(onSelectSlot);
    const onEventClickRef = useRef(onEventClick);
    const onEventMoveRef = useRef(onEventMove);

    useEffect(() => {
        onRangeChangeRef.current = onRangeChange;
        onSelectSlotRef.current = onSelectSlot;
        onEventClickRef.current = onEventClick;
        onEventMoveRef.current = onEventMove;
    }, [onRangeChange, onSelectSlot, onEventClick, onEventMove]);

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
            editable: true,
            selectable: true,
            selectMirror: true,
            nowIndicator: true,
            slotMinTime: '06:00:00',
            slotMaxTime: '22:00:00',
            events: [],
            datesSet: (info) => {
                onRangeChangeRef.current(info.startStr, info.endStr);
            },
            select: (info) => {
                const parts = wallClockParts(info.startStr);
                onSelectSlotRef.current?.(parts.date, parts.time);
                calendar.unselect();
            },
            eventClick: (info) => {
                const id = String(
                    info.event.extendedProps.appointment_id ?? info.event.id ?? '',
                );
                if (id) {
                    onEventClickRef.current?.(id);
                }
            },
            eventDrop: (info: EventDropArg) => {
                void handleMove(info);
            },
            eventResize: (info: EventResizeDoneArg) => {
                void handleMove(info);
            },
        });

        async function handleMove(info: EventDropArg | EventResizeDoneArg) {
            const id = String(info.event.extendedProps.appointment_id ?? info.event.id ?? '');
            if (!id || !onEventMoveRef.current) {
                info.revert();

                return;
            }

            const start = info.event.start;
            if (!start) {
                info.revert();

                return;
            }

            const date = start.toISOString().slice(0, 10);
            const time = start.toISOString().slice(11, 16);
            let duration: number | undefined;
            if (info.event.start && info.event.end) {
                duration = Math.max(
                    1,
                    Math.round((info.event.end.getTime() - info.event.start.getTime()) / 60000),
                );
            }

            try {
                await onEventMoveRef.current(id, date, time, duration);
            } catch {
                info.revert();
            }
        }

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
