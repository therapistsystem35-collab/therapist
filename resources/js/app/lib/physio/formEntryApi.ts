import { apiGet, apiPut } from '../api/client';

export type FormEntryFill = {
    id: string;
    name: string;
    status_label: string;
    filled_at: string | null;
    readonly: boolean;
    survey_schema: Record<string, unknown>;
    survey_data: Record<string, unknown>;
};

export async function fetchFormEntryFill(entryId: string): Promise<FormEntryFill> {
    const response = await apiGet<{ data: FormEntryFill }>(`/api/physio/form-entries/${entryId}`);

    return response.data;
}

export async function saveFormEntryAnswers(
    entryId: string,
    answers: Record<string, unknown>,
): Promise<FormEntryFill> {
    const response = await apiPut<{ data: FormEntryFill }>(
        `/api/physio/form-entries/${entryId}/answers`,
        { answers },
    );

    return response.data;
}
