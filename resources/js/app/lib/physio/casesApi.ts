import { apiGet, apiPost } from '../api/client';
import type { PhysioPatientListItem } from './patientsApi';

export type CaseListItem = {
    id: string;
    title: string;
    body_area: string | null;
    severity: string | null;
    cause: string | null;
    injury_type: string | null;
    injury_date: string | null;
    end_date: string | null;
    status: string;
    created_at: string | null;
};

export type CaseOverview = CaseListItem & {
    diagnose: string | null;
    notes: string | null;
    updated_at: string | null;
};

export type CreateCasePayload = {
    title: string;
    body_area: string;
    injury_date: string;
    injury_type?: string | null;
    severity?: string | null;
    cause?: string | null;
    diagnose?: string | null;
    notes?: string | null;
};

export async function fetchPatient(patientId: string): Promise<PhysioPatientListItem> {
    const response = await apiGet<{ data: PhysioPatientListItem }>(
        `/api/physio/patients/${patientId}`,
    );

    return response.data;
}

export async function fetchPatientCases(patientId: string): Promise<CaseListItem[]> {
    const response = await apiGet<{ data: CaseListItem[] }>(
        `/api/physio/patients/${patientId}/cases`,
    );

    return response.data;
}

export async function createPatientCase(
    patientId: string,
    payload: CreateCasePayload,
): Promise<CaseListItem> {
    const response = await apiPost<{ data: CaseListItem }>(
        `/api/physio/patients/${patientId}/cases`,
        payload,
    );

    return response.data;
}

export async function fetchCaseOverview(
    patientId: string,
    caseId: string,
): Promise<CaseOverview> {
    const response = await apiGet<{ data: CaseOverview }>(
        `/api/physio/patients/${patientId}/cases/${caseId}`,
    );

    return response.data;
}

export const CASE_BODY_AREAS = [
    'Face',
    'Neck',
    'Shoulder',
    'Elbow',
    'Wrist',
    'Hand',
    'Upper Back',
    'Lower Back',
    'Hip',
    'Knee',
    'Ankle',
    'Foot',
    'Other',
] as const;
