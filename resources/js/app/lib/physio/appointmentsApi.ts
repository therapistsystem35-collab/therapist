import { apiGet } from '../api/client';

export type CalendarEvent = {
    id: string;
    title: string;
    start: string;
    end: string;
    editable: boolean;
    startEditable: boolean;
    durationEditable: boolean;
    classNames: string[];
    extendedProps: {
        status: string;
        type: string;
        location_type: string;
        appointment_id: string;
        is_guest: boolean;
        injury_id: string | null;
        duration_minutes: number;
        continues_next_day: boolean;
    };
};

export type CalendarParams = {
    start: string;
    end: string;
    status?: string;
    location?: string;
};

export async function fetchCalendarEvents(params: CalendarParams): Promise<CalendarEvent[]> {
    const query = new URLSearchParams({
        start: params.start,
        end: params.end,
    });

    if (params.status && params.status !== 'all') {
        query.set('status', params.status);
    }
    if (params.location && params.location !== 'all') {
        query.set('location', params.location);
    }

    const response = await apiGet<{ data: CalendarEvent[] }>(
        `/api/physio/appointments/calendar?${query.toString()}`,
    );

    return response.data;
}
