import { apiGet, apiPost } from '../api/client';
import type { AuthUser } from '../auth/types';

export type PortalTherapistSummary = {
    name: string;
    type: string | null;
};

export type PortalRelationship = {
    id: string;
    reports_access_status: string;
    is_active_care: boolean;
    injury_count: number;
    is_ward: boolean;
    pending_countdown: string | null;
    therapist: PortalTherapistSummary;
};

export type PortalCareNotice = {
    patient_id: string;
    title: string;
    message: string;
};

export type PatientPortalHome = {
    user: AuthUser;
    stats: {
        therapists: number;
        active_care: number;
        files: number;
    };
    guardian: {
        viewing_as_guardian: boolean;
        ward_first_name: string | null;
    };
    pending_access: PortalRelationship[];
    relationships: PortalRelationship[];
    care_team_notices: PortalCareNotice[];
};

export type PortalCaseListItem = {
    id: string;
    title: string;
    status: string;
    injury_date: string | null;
    end_date: string | null;
    session_count: number;
    latest_session_date: string | null;
};

export type PortalTherapistDetail = {
    id: string;
    therapist: {
        name: string;
        type: string | null;
        email: string | null;
        phone: string | null;
        phone_display: string | null;
    };
    has_active_case: boolean;
    cases: PortalCaseListItem[];
};

export type PortalSessionListItem = {
    id: string;
    session_date: string | null;
    duration_minutes: number | null;
    pain_level_before: number | null;
    pain_level_after: number | null;
    progression_evaluation: string | null;
    case_ordinal: number | null;
    exercise_count: number;
};

export type PortalCaseDetail = {
    id: string;
    patient_id: string;
    title: string;
    status: string;
    body_area: string | null;
    severity: string | null;
    injury_date: string | null;
    end_date: string | null;
    diagnose: string | null;
    session_count: number;
    therapist: { name: string };
    sessions: PortalSessionListItem[];
    pain_progression: {
        hasChart: boolean;
        points: Array<{
            label: string;
            ordinal: number;
            before: number | null;
            after: number | null;
            progression: string | null;
        }>;
        totalSessions: number;
        sessionsWithPainData: number;
    };
};

export type PortalSessionExercises = {
    session_id: string;
    session_date: string | null;
    exercises: Array<{
        id: string;
        name: string;
        sets: number | null;
        reps: number | null;
        weight: number | null;
        duration_seconds: number | null;
        times_per_day: number | null;
        days_per_week: number | null;
        side: string | null;
        notes: string | null;
        documents: Array<{ id: string; file_name: string; url: string }>;
    }>;
};

export async function fetchPatientPortalHome(): Promise<PatientPortalHome> {
    const response = await apiGet<{ data: PatientPortalHome }>('/api/patient/home');

    return response.data;
}

export async function approveReportsAccess(patientId: string): Promise<void> {
    await apiPost(`/api/patient/relationships/${patientId}/approve-access`);
}

export async function declineReportsAccess(patientId: string): Promise<void> {
    await apiPost(`/api/patient/relationships/${patientId}/decline-access`);
}

export async function dismissCareTeamNotice(patientId: string): Promise<void> {
    await apiPost(`/api/patient/relationships/${patientId}/dismiss-notice`);
}

export async function fetchPortalTherapist(patientId: string): Promise<PortalTherapistDetail> {
    const response = await apiGet<{ data: PortalTherapistDetail }>(
        `/api/patient/relationships/${patientId}`,
    );

    return response.data;
}

export async function fetchPortalCase(caseId: string): Promise<PortalCaseDetail> {
    const response = await apiGet<{ data: PortalCaseDetail }>(`/api/patient/cases/${caseId}`);

    return response.data;
}

export async function fetchPortalSessionExercises(
    caseId: string,
    sessionId: string,
): Promise<PortalSessionExercises> {
    const response = await apiGet<{ data: PortalSessionExercises }>(
        `/api/patient/cases/${caseId}/sessions/${sessionId}/exercises`,
    );

    return response.data;
}
