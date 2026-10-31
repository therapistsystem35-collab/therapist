import { apiGet, apiPost } from '../api/client';
import { buildListQuery } from '../api/query';
import type { ListResponse } from '../lists/types';

export type AdminTherapistListItem = {
    id: string;
    name: string;
    email: string | null;
    phone: string | null;
    type: string | null;
    is_active: boolean;
    plan_name: string | null;
    subscription_active: boolean;
    subscription_ends_at: string | null;
};

export type AdminTherapistListQuery = {
    search?: string;
    status?: string;
    planId?: string;
    endingWithin?: string;
    page?: number;
};

export type PlanOption = { id: number; name: string };

export async function fetchAdminTherapists(
    query: AdminTherapistListQuery = {},
): Promise<ListResponse<AdminTherapistListItem>> {
    return apiGet(
        `/api/admin/therapists${buildListQuery({
            search: query.search,
            status: query.status,
            plan_id: query.planId,
            ending_within: query.endingWithin,
            page: query.page,
        })}`,
    );
}

export async function fetchAdminPlanOptions(): Promise<PlanOption[]> {
    const response = await apiGet<{ data: PlanOption[] }>('/api/admin/plans');

    return response.data;
}

export type CreateAdminTherapistPayload = {
    first_name: string;
    last_name: string;
    middle_name?: string;
    email?: string;
    phone: string;
    date_of_birth?: string;
    plan_id: number;
    duration_months: number;
    license_nb?: string;
    clinic_address?: string;
    password?: string;
};

export async function createAdminTherapist(
    payload: CreateAdminTherapistPayload,
): Promise<AdminTherapistListItem> {
    const response = await apiPost<{ data: AdminTherapistListItem }>(
        '/api/admin/therapists',
        payload,
    );

    return response.data;
}
