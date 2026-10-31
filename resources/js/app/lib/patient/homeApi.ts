import { apiGet } from '../api/client';
import type { AuthUser } from '../auth/types';

export type PatientHomeResponse = {
    user: AuthUser;
    message: string;
};

export async function fetchPatientHome(): Promise<PatientHomeResponse> {
    return apiGet<PatientHomeResponse>('/api/patient/home');
}
