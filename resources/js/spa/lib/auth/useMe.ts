import { useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { api } from '../api/client';
import { queryKeys } from '../api/queryKeys';
import type { Panel } from '../spaConfig';
import type { MeData } from '../api/generated/api';

/** GET /api/me (MeData). No numeric id: IDs leave the API only as EncryptedId. */
export type Me = Omit<MeData, 'role' | 'panel' | 'theme'> & {
  role: 'admin' | 'therapist' | 'patient';
  /** null when the account cannot use any panel (inactive, non-physio therapist). */
  panel: Panel | null;
  theme: 'colored' | 'white' | 'dark' | null;
};

/** useMe() — current user + role from the API. */
export function useMe() {
  return useQuery({
    queryKey: queryKeys.me,
    queryFn: async ({ signal }): Promise<Me> => (await api.get<{ data: Me }>('/me', { signal })).data.data,
    staleTime: 60_000,
    // 401 means signed out: retrying cannot fix it.
    retry: (failureCount, error) => !(isAxiosError(error) && error.response?.status === 401) && failureCount < 2,
  });
}
