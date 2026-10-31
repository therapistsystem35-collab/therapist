import { apiDelete, apiGet, apiPatch, apiPost, apiUpload } from '../api/client';

export type SessionListItem = {
    id: string;
    session_date: string;
    duration_minutes: number | null;
    pain_level_before: number | null;
    pain_level_after: number | null;
    progression_evaluation: string | null;
    case_ordinal: number | null;
};

export type SessionDetail = SessionListItem & {
    notes: string | null;
    feedback: string | null;
    treatment: string | null;
    payment: { total: number; count: number };
};

export type CaseDocument = {
    id: string;
    category: string | null;
    file_name: string;
    created_at: string | null;
};

export type AssignedTemplate = {
    id: string;
    template_id: string;
    name: string;
    status: string;
    filled_at: string | null;
    assigned_at: string | null;
};

export type TemplateOption = {
    id: string;
    name: string;
    type: string;
};

export type SessionExercise = {
    id: string;
    exercise_id: string;
    name: string;
    sets: number | null;
    reps: number | null;
    weight: number | null;
    duration_seconds: number | null;
    times_per_day: number | null;
    days_per_week: number | null;
    side: string | null;
    equipment: string | null;
    notes: string | null;
};

export type ExercisePickerItem = {
    id: string;
    name: string;
    body_area: string | null;
};

export type UpdateCasePayload = {
    title?: string | null;
    diagnose?: string | null;
    injury_type?: string | null;
    body_area?: string | null;
    severity?: string | null;
    cause?: string | null;
    injury_date?: string | null;
    notes?: string | null;
    discharge_summary?: string | null;
    status?: string | null;
};

export type SessionWritePayload = {
    session_date: string;
    duration_minutes?: number | null;
    pain_level_before?: number | null;
    pain_level_after?: number | null;
    progression_evaluation?: string | null;
    notes?: string | null;
    feedback?: string | null;
    treatment?: string | null;
};

function caseBase(patientId: string, caseId: string): string {
    return `/api/physio/patients/${patientId}/cases/${caseId}`;
}

function sessionBase(patientId: string, caseId: string, sessionId: string): string {
    return `${caseBase(patientId, caseId)}/sessions/${sessionId}`;
}

export async function updateCase(
    patientId: string,
    caseId: string,
    payload: UpdateCasePayload,
) {
    const response = await apiPatch<{ data: unknown }>(caseBase(patientId, caseId), payload);
    return response.data;
}

export async function closeCase(patientId: string, caseId: string, endDate: string) {
    const response = await apiPost<{ data: unknown }>(`${caseBase(patientId, caseId)}/close`, {
        end_date: endDate,
    });
    return response.data;
}

export async function reopenCase(patientId: string, caseId: string) {
    const response = await apiPost<{ data: unknown }>(`${caseBase(patientId, caseId)}/reopen`);
    return response.data;
}

export async function deleteCase(patientId: string, caseId: string) {
    return apiDelete<{ ok: boolean }>(caseBase(patientId, caseId), { confirm: 'DELETE' });
}

export async function fetchCaseSessions(
    patientId: string,
    caseId: string,
): Promise<SessionListItem[]> {
    const response = await apiGet<{ data: SessionListItem[] }>(
        `${caseBase(patientId, caseId)}/sessions`,
    );
    return response.data;
}

export async function createCaseSession(
    patientId: string,
    caseId: string,
    payload: SessionWritePayload,
): Promise<SessionDetail> {
    const response = await apiPost<{ data: SessionDetail }>(
        `${caseBase(patientId, caseId)}/sessions`,
        payload,
    );
    return response.data;
}

export async function fetchSessionDetail(
    patientId: string,
    caseId: string,
    sessionId: string,
): Promise<SessionDetail> {
    const response = await apiGet<{ data: SessionDetail }>(
        sessionBase(patientId, caseId, sessionId),
    );
    return response.data;
}

export async function updateSession(
    patientId: string,
    caseId: string,
    sessionId: string,
    payload: SessionWritePayload,
): Promise<SessionDetail> {
    const response = await apiPatch<{ data: SessionDetail }>(
        sessionBase(patientId, caseId, sessionId),
        payload,
    );
    return response.data;
}

export async function deleteSession(
    patientId: string,
    caseId: string,
    sessionId: string,
): Promise<void> {
    await apiDelete(sessionBase(patientId, caseId, sessionId), { confirm: 'DELETE' });
}

export async function recordSessionPayment(
    patientId: string,
    caseId: string,
    sessionId: string,
    amount: number,
    transactionDate?: string,
) {
    const response = await apiPost<{ data: { id: number; amount: number } }>(
        `${sessionBase(patientId, caseId, sessionId)}/payments`,
        {
            amount,
            transaction_date: transactionDate,
        },
    );
    return response.data;
}

export async function fetchCaseDocuments(
    patientId: string,
    caseId: string,
): Promise<CaseDocument[]> {
    const response = await apiGet<{ data: CaseDocument[] }>(
        `${caseBase(patientId, caseId)}/documents`,
    );
    return response.data;
}

export async function uploadCaseDocument(
    patientId: string,
    caseId: string,
    file: File,
    category?: string,
): Promise<CaseDocument> {
    const form = new FormData();
    form.append('file', file);
    if (category) {
        form.append('category', category);
    }
    const response = await apiUpload<{ data: CaseDocument }>(
        `${caseBase(patientId, caseId)}/documents`,
        form,
    );
    return response.data;
}

export async function deleteCaseDocument(
    patientId: string,
    caseId: string,
    documentId: string,
): Promise<void> {
    await apiDelete(`${caseBase(patientId, caseId)}/documents/${documentId}`);
}

export async function fetchAssignableTemplates(
    context: 'case' | 'session',
): Promise<TemplateOption[]> {
    const response = await apiGet<{ data: TemplateOption[] }>(
        `/api/physio/templates/assignable?context=${context}`,
    );
    return response.data;
}

export async function fetchCaseTemplates(
    patientId: string,
    caseId: string,
): Promise<AssignedTemplate[]> {
    const response = await apiGet<{ data: AssignedTemplate[] }>(
        `${caseBase(patientId, caseId)}/templates`,
    );
    return response.data;
}

export async function assignCaseTemplate(
    patientId: string,
    caseId: string,
    templateId: string,
): Promise<AssignedTemplate> {
    const response = await apiPost<{ data: AssignedTemplate }>(
        `${caseBase(patientId, caseId)}/templates`,
        { template_id: templateId },
    );
    return response.data;
}

export async function removeCaseTemplate(
    patientId: string,
    caseId: string,
    entryId: string,
): Promise<void> {
    await apiDelete(`${caseBase(patientId, caseId)}/templates/${entryId}`);
}

export async function fetchSessionTemplates(
    patientId: string,
    caseId: string,
    sessionId: string,
): Promise<AssignedTemplate[]> {
    const response = await apiGet<{ data: AssignedTemplate[] }>(
        `${sessionBase(patientId, caseId, sessionId)}/templates`,
    );
    return response.data;
}

export async function assignSessionTemplate(
    patientId: string,
    caseId: string,
    sessionId: string,
    templateId: string,
): Promise<AssignedTemplate> {
    const response = await apiPost<{ data: AssignedTemplate }>(
        `${sessionBase(patientId, caseId, sessionId)}/templates`,
        { template_id: templateId },
    );
    return response.data;
}

export async function removeSessionTemplate(
    patientId: string,
    caseId: string,
    sessionId: string,
    entryId: string,
): Promise<void> {
    await apiDelete(`${sessionBase(patientId, caseId, sessionId)}/templates/${entryId}`);
}

export async function fetchSessionExercises(
    patientId: string,
    caseId: string,
    sessionId: string,
): Promise<SessionExercise[]> {
    const response = await apiGet<{ data: SessionExercise[] }>(
        `${sessionBase(patientId, caseId, sessionId)}/exercises`,
    );
    return response.data;
}

export async function fetchExercisePicker(search = ''): Promise<ExercisePickerItem[]> {
    const q = search.trim() !== '' ? `?search=${encodeURIComponent(search)}` : '';
    const response = await apiGet<{ data: ExercisePickerItem[] }>(
        `/api/physio/exercises/session-picker${q}`,
    );
    return response.data;
}

export async function addSessionExercise(
    patientId: string,
    caseId: string,
    sessionId: string,
    payload: {
        exercise_id: string;
        sets?: number | null;
        reps?: number | null;
        weight?: number | null;
        notes?: string | null;
        side?: string | null;
    },
): Promise<SessionExercise> {
    const response = await apiPost<{ data: SessionExercise }>(
        `${sessionBase(patientId, caseId, sessionId)}/exercises`,
        payload,
    );
    return response.data;
}

export async function removeSessionExercise(
    patientId: string,
    caseId: string,
    sessionId: string,
    assignmentId: string,
): Promise<void> {
    await apiDelete(`${sessionBase(patientId, caseId, sessionId)}/exercises/${assignmentId}`);
}

export const PROGRESSION_OPTIONS = [
    'Improving',
    'Stable',
    'Worsening',
    'Fluctuating',
    'Plateaued',
    'Excellent progress',
    'Slow progress',
    'No change',
    'Not assessed',
] as const;
