import { apiGet, apiPost } from '../api/client';
import { buildListQuery } from '../api/query';
import type { ListResponse } from '../lists/types';

export type PhysioPatientListItem = {
    id: string;
    name: string;
    phone: string | null;
    email: string | null;
    portal_status: string;
    portal_label: string;
    has_open_case: boolean;
    is_pinned: boolean;
    next_appointment_at: string | null;
};

export type PhysioPatientListQuery = {
    search?: string;
    cursor?: string | null;
    case?: string;
    account?: string;
    practice?: string;
};

export async function fetchPhysioPatients(
    query: PhysioPatientListQuery = {},
): Promise<ListResponse<PhysioPatientListItem>> {
    return apiGet(
        `/api/physio/patients${buildListQuery({
            search:
                query.search && query.search.trim().length >= 2 ? query.search.trim() : undefined,
            cursor: query.cursor || undefined,
            with_total: query.cursor ? false : undefined,
            case: query.case,
            account: query.account,
            practice: query.practice,
        })}`,
    );
}

export type CreatePhysioPatientPayload = {
    first_name: string;
    last_name: string;
    middle_name?: string;
    phone: string;
    email?: string;
    date_of_birth?: string;
    gender?: string;
    is_clinic_patient?: boolean;
    is_private_patient?: boolean;
};

export async function createPhysioPatient(
    payload: CreatePhysioPatientPayload,
): Promise<PhysioPatientListItem> {
    const response = await apiPost<{ data: PhysioPatientListItem }>('/api/physio/patients', payload);

    return response.data;
}
