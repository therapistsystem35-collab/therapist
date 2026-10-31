import { apiGet, apiPut } from '../api/client';

export type PainSeverity = 'mild' | 'moderate' | 'severe';

export type PainPoint = {
    x: number;
    y: number;
    severity: PainSeverity;
};

export type PainMapPayload = {
    status: string;
    readonly: boolean;
    points: PainPoint[];
};

function path(patientId: string, caseId: string): string {
    return `/api/physio/patients/${patientId}/cases/${caseId}/pain-map`;
}

export async function fetchPainMap(patientId: string, caseId: string): Promise<PainMapPayload> {
    const response = await apiGet<{ data: PainMapPayload }>(path(patientId, caseId));

    return response.data;
}

export async function savePainMap(
    patientId: string,
    caseId: string,
    points: PainPoint[],
): Promise<PainMapPayload> {
    const response = await apiPut<{ data: PainMapPayload }>(path(patientId, caseId), { points });

    return response.data;
}
