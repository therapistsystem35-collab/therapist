import { apiDelete, apiGet, apiPatch, apiPost } from '../api/client';

export type AdminTherapistDetail = {
    id: string;
    name: string;
    email: string | null;
    phone: string | null;
    is_active: boolean;
    account_status: string | null;
    subscription_plan: string | null;
    subscription_status: string | null;
    license_nb: string | null;
    clinic_address: string | null;
    date_of_birth: string | null;
};

export async function fetchAdminTherapist(id: string): Promise<AdminTherapistDetail> {
    const response = await apiGet<{ data: AdminTherapistDetail }>(`/api/admin/therapists/${id}`);

    return response.data;
}

export async function updateAdminTherapist(
    id: string,
    payload: Record<string, unknown>,
): Promise<void> {
    await apiPatch(`/api/admin/therapists/${id}`, payload);
}

export async function toggleAdminTherapistStatus(id: string, isActive: boolean): Promise<void> {
    await apiPost(`/api/admin/therapists/${id}/status`, { is_active: isActive });
}

export async function deleteAdminTherapist(id: string): Promise<void> {
    await apiDelete(`/api/admin/therapists/${id}`);
}

export type AdminPatientDetail = {
    id: string;
    first_name: string;
    last_name: string;
    middle_name: string | null;
    email: string | null;
    phone: string | null;
    date_of_birth: string | null;
    gender: string | null;
    nationality: string | null;
    blood_type: string | null;
    address: string | null;
};

export async function fetchAdminPatient(id: string): Promise<AdminPatientDetail> {
    const response = await apiGet<{ data: AdminPatientDetail }>(`/api/admin/patients/${id}`);

    return response.data;
}

export async function updateAdminPatient(
    id: string,
    payload: Record<string, unknown>,
): Promise<AdminPatientDetail> {
    const response = await apiPatch<{ data: AdminPatientDetail }>(`/api/admin/patients/${id}`, payload);

    return response.data;
}

export async function unlinkAdminPatient(id: string): Promise<void> {
    await apiPost(`/api/admin/patients/${id}/unlink`);
}

export async function deleteAdminPatient(id: string): Promise<void> {
    await apiDelete(`/api/admin/patients/${id}`);
}
