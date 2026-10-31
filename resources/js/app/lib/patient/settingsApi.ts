import { apiGet, apiPatch, apiPost } from '../api/client';

export type PatientPortalSettings = {
    guardian_links: Array<{
        guardian_patient_id: string;
        patient_id: string | null;
        patient_name: string;
        can_transfer: boolean;
    }>;
    reminder_targets: Array<{
        patient_id: string;
        appointment_reminders_enabled: boolean;
        relationship: string;
    }>;
};

export async function fetchPatientPortalSettings(): Promise<PatientPortalSettings> {
    const response = await apiGet<{ data: PatientPortalSettings }>('/api/patient/settings/portal');

    return response.data;
}

export async function transferGuardian(payload: {
    guardian_patient_id: string;
    patient_phone: string;
}): Promise<void> {
    await apiPost('/api/patient/settings/guardian-transfer', payload);
}

export async function updatePatientReminders(payload: {
    patient_id: string;
    enabled: boolean;
}): Promise<void> {
    await apiPatch('/api/patient/settings/reminders', payload);
}
