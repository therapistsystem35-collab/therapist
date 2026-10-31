import { apiDelete, apiGet, apiPatch, apiPost } from '../api/client';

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

export type AppointmentDetail = {
    id: string;
    patient_name: string;
    patient_id: string | null;
    is_guest: boolean;
    date: string;
    date_label: string;
    time: string;
    time_label: string;
    time_hour: string;
    time_minute: string;
    time_period: string;
    timezone_label: string;
    timezone_mismatch_note: string | null;
    duration_minutes: number;
    type: string;
    type_label: string;
    location_type: string;
    therapist_location_id: string | null;
    location_label: string;
    status: string;
    display_status: string;
    status_label: string;
    can_revert_to_scheduled: boolean;
    phone_display: string | null;
    notes: string;
    injury_title?: string | null;
};

export type AppointmentWritePayload = {
    date: string;
    time: string;
    duration: number;
    type: string;
    location_type: string;
    therapist_location_id?: string | null;
    notes?: string | null;
    patient_id?: string | null;
    guest_patient_name?: string | null;
    update_patient?: boolean;
};

export type TherapistLocationOption = {
    id: string;
    name: string;
    is_default: boolean;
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

export async function fetchAppointment(id: string): Promise<AppointmentDetail> {
    const response = await apiGet<{ data: AppointmentDetail }>(`/api/physio/appointments/${id}`);

    return response.data;
}

export async function createAppointment(
    payload: AppointmentWritePayload,
): Promise<AppointmentDetail> {
    const response = await apiPost<{ data: AppointmentDetail }>('/api/physio/appointments', payload);

    return response.data;
}

export async function updateAppointment(
    id: string,
    payload: AppointmentWritePayload,
): Promise<AppointmentDetail> {
    const response = await apiPatch<{ data: AppointmentDetail }>(
        `/api/physio/appointments/${id}`,
        payload,
    );

    return response.data;
}

export async function rescheduleAppointment(
    id: string,
    payload: { date: string; time: string; duration?: number },
): Promise<AppointmentDetail> {
    const response = await apiPatch<{ data: AppointmentDetail }>(
        `/api/physio/appointments/${id}/schedule`,
        payload,
    );

    return response.data;
}

export async function setAppointmentStatus(
    id: string,
    action: 'complete' | 'cancel' | 'miss' | 'revert-scheduled',
): Promise<AppointmentDetail> {
    const response = await apiPost<{ data: AppointmentDetail }>(
        `/api/physio/appointments/${id}/${action}`,
    );

    return response.data;
}

export async function deleteAppointment(id: string): Promise<void> {
    await apiDelete<{ ok: boolean }>(`/api/physio/appointments/${id}`);
}

export async function fetchTherapistLocations(): Promise<{
    data: TherapistLocationOption[];
    meta: { clinic_location_required: boolean; default_location_id: string | null };
}> {
    return apiGet('/api/physio/appointments/locations');
}

export async function fetchPatientAppointments(patientId: string): Promise<AppointmentDetail[]> {
    const response = await apiGet<{ data: AppointmentDetail[] }>(
        `/api/physio/patients/${patientId}/appointments`,
    );

    return response.data;
}

/** Parse FullCalendar wall-clock start (UTC-coerced) into Y-m-d + H:i. */
export function wallClockParts(isoLike: string): { date: string; time: string } {
    const normalized = isoLike.includes('T') ? isoLike : isoLike.replace(' ', 'T');
    const [date, rest = '00:00:00'] = normalized.split('T');
    const time = rest.slice(0, 5);

    return { date, time };
}
