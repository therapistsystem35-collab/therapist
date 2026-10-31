import { apiDelete, apiGet, apiPatch, apiPost } from '../api/client';

export type HistoryNamedRecord = {
    id: string;
    name: string;
    since: string | null;
    notes: string | null;
};

export type SurgicalRecord = {
    id: string;
    surgery_name: string;
    surgery_date: string | null;
    hospital: string | null;
    surgeon: string | null;
    notes: string | null;
};

export type RehabRecord = {
    id: string;
    condition: string;
    treatment_type: string | null;
    duration: string | null;
    clinic: string | null;
    notes: string | null;
};

export type MedicationRecord = {
    id: string;
    name: string;
    dosage: string | null;
    frequency: string | null;
    start_date: string | null;
    end_date: string | null;
};

export type MedicalHistoryBundle = {
    patient_id: string;
    sleep_pattern: string | null;
    counts: {
        chronic: number;
        allergy: number;
        surgical: number;
        rehab: number;
        medications: number;
    };
    chronic: HistoryNamedRecord[];
    allergies: HistoryNamedRecord[];
    surgical: SurgicalRecord[];
    rehab: RehabRecord[];
    medications: MedicationRecord[];
};

export type MedicalHistorySection =
    | 'chronic'
    | 'allergy'
    | 'surgical'
    | 'rehab'
    | 'medications';

function base(patientId: string): string {
    return `/api/physio/patients/${patientId}/medical-history`;
}

export async function fetchMedicalHistory(patientId: string): Promise<MedicalHistoryBundle> {
    const response = await apiGet<{ data: MedicalHistoryBundle }>(base(patientId));

    return response.data;
}

export async function updateSleepPattern(
    patientId: string,
    sleepPattern: string | null,
): Promise<string | null> {
    const response = await apiPatch<{ data: { sleep_pattern: string | null } }>(
        `${base(patientId)}/sleep-pattern`,
        { sleep_pattern: sleepPattern },
    );

    return response.data.sleep_pattern;
}

export async function createHistoryRecord(
    patientId: string,
    section: MedicalHistorySection,
    payload: Record<string, unknown>,
): Promise<Record<string, unknown>> {
    const response = await apiPost<{ data: Record<string, unknown> }>(
        `${base(patientId)}/${section}`,
        payload,
    );

    return response.data;
}

export async function updateHistoryRecord(
    patientId: string,
    section: MedicalHistorySection,
    recordId: string,
    payload: Record<string, unknown>,
): Promise<Record<string, unknown>> {
    const response = await apiPatch<{ data: Record<string, unknown> }>(
        `${base(patientId)}/${section}/${recordId}`,
        payload,
    );

    return response.data;
}

export async function deleteHistoryRecord(
    patientId: string,
    section: MedicalHistorySection,
    recordId: string,
): Promise<void> {
    await apiDelete(`${base(patientId)}/${section}/${recordId}`);
}
