import { useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { api } from '../api/client';
import { queryKeys } from '../api/queryKeys';
import type { Panel } from '../spaConfig';

/** GET /api/me — App\Http\Resources\MeResource. No numeric id: IDs leave the API only as EncryptedId. */
export type Me = {
  name: string;
  first_name: string;
  initials: string;
  email: string | null;
  role: 'admin' | 'therapist' | 'patient';
  /** null when the account cannot use any panel (inactive, non-physio therapist). */
  panel: Panel | null;
  /** Physio and Patient only. */
  theme: 'colored' | 'white' | 'dark' | null;
  /** Private Echo channel for the notification inbox (routes/channels.php). */
  inbox_channel: string;
  /** Physio only (TherapistSubscriptionGuard). */
  subscription: {
    locked_out: boolean;
    in_grace: boolean;
    can_use_panel_features: boolean;
  } | null;
};

/** useMe() — current user + role from the API (Phase 1.4). */
export function useMe() {
  return useQuery({
    queryKey: queryKeys.me,
    queryFn: async (): Promise<Me> => (await api.get<{ data: Me }>('/me')).data.data,
    staleTime: 60_000,
    // 401 means signed out: retrying cannot fix it.
    retry: (failureCount, error) => !(isAxiosError(error) && error.response?.status === 401) && failureCount < 2,
  });
}
