import { apiDelete, apiGet, apiPatch, apiPost } from '../api/client';

export type ExerciseLibraryItem = {
    id: string;
    name?: string;
    title?: string;
    is_pinned?: boolean;
    [key: string]: unknown;
};

export async function fetchExercises(page = 1): Promise<{
    data: ExerciseLibraryItem[];
    meta?: { current_page?: number; last_page?: number };
}> {
    return apiGet(`/api/physio/exercises?page=${page}`);
}

export async function pinExercise(id: string): Promise<void> {
    await apiPost(`/api/physio/exercises/${id}/pin`);
}

export async function unpinExercise(id: string): Promise<void> {
    await apiDelete(`/api/physio/exercises/${id}/pin`);
}

export type TemplateLibraryItem = {
    id: string;
    name: string;
    is_active: boolean;
    owner_user_id: string | null;
};

export async function fetchTemplates(): Promise<TemplateLibraryItem[]> {
    const response = await apiGet<{ data: TemplateLibraryItem[] }>('/api/physio/templates');

    return response.data;
}

export type PatientProfile = {
    id: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    phone: string;
    email: string | null;
    date_of_birth: string | null;
    gender: string;
    file_no: string;
    profession: string | null;
    note: string | null;
    mother_name: string | null;
    father_name: string | null;
    pmh: string | null;
    family_history: string | null;
    clinical_note: string | null;
};

export async function fetchPatientProfile(id: string): Promise<PatientProfile> {
    const response = await apiGet<{ data: PatientProfile }>(`/api/physio/patients/${id}/profile`);

    return response.data;
}

export async function updatePatientProfile(
    id: string,
    payload: Record<string, unknown>,
): Promise<PatientProfile> {
    const response = await apiPatch<{ data: PatientProfile }>(
        `/api/physio/patients/${id}/profile`,
        payload,
    );

    return response.data;
}

export type CaseAgentBrief = {
    id: string;
    status: string;
    updated_at: string | null;
};

export async function fetchCaseAgentBrief(
    patientId: string,
    caseId: string,
): Promise<CaseAgentBrief | null> {
    const response = await apiGet<{ data: CaseAgentBrief | null }>(
        `/api/physio/patients/${patientId}/cases/${caseId}/agent-brief`,
    );

    return response.data;
}

export async function queueCaseAgentBrief(
    patientId: string,
    caseId: string,
): Promise<CaseAgentBrief> {
    const response = await apiPost<{ data: CaseAgentBrief }>(
        `/api/physio/patients/${patientId}/cases/${caseId}/agent-brief`,
    );

    return response.data;
}
