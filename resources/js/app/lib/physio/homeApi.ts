import { apiGet } from '../api/client';

export type PhysioHomeResponse = {
    open_cases: number;
    appointments: {
        today: number;
        remaining_week: number;
        missed_week: number;
    };
};

export async function fetchPhysioHome(): Promise<PhysioHomeResponse> {
    return apiGet<PhysioHomeResponse>('/api/physio/home');
}
