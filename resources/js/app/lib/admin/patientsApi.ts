import { apiGet, apiPost } from '../api/client';
import { buildListQuery } from '../api/query';
import type { ListResponse } from '../lists/types';

export type AdminPatientListItem = {
    id: string | null;
    name: string;
    file_no: string | null;
    email: string | null;
    phone: string | null;
    is_active: boolean;
    has_open_case: boolean;
    therapist_name: string | null;
    relationship_count: number;
};

export type AdminPatientListQuery = {
    search?: string;
    therapistSearch?: string;
    case?: string;
    account?: string;
    page?: number;
};

export async function fetchAdminPatients(
    query: AdminPatientListQuery = {},
): Promise<ListResponse<AdminPatientListItem>> {
    return apiGet(
        `/api/admin/patients${buildListQuery({
            search: query.search,
            therapist_search: query.therapistSearch,
            case: query.case,
            account: query.account,
            page: query.page,
        })}`,
    );
}

export type TherapistOption = { id: string; name: string };

export async function fetchAdminTherapistOptions(): Promise<TherapistOption[]> {
    const response = await apiGet<{ data: TherapistOption[] }>('/api/admin/therapist-options');

    return response.data;
}

export type CreateAdminPatientPayload = {
    first_name: string;
    last_name: string;
    middle_name?: string;
    phone: string;
    email?: string;
    date_of_birth: string;
    gender: string;
    therapist_id: string;
    is_clinic_patient?: boolean;
    is_private_patient?: boolean;
};

export async function createAdminPatient(
    payload: CreateAdminPatientPayload,
): Promise<AdminPatientListItem> {
    const response = await apiPost<{ data: AdminPatientListItem }>('/api/admin/patients', payload);

    return response.data;
}
