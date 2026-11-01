import { useQuery } from '@tanstack/react-query';
import { api } from '../api/client';
import { queryKeys } from '../api/queryKeys';
import type { Panel } from '../spaConfig';
import type { ShellData } from './types';

/** Sidebar / header / search data of the current panel (one request per page load; navigation is static). */
export function useShell(panel: Panel) {
  return useQuery({
    queryKey: queryKeys.shell(panel),
    queryFn: async (): Promise<ShellData> => (await api.get<{ data: ShellData }>(`/${panel}/shell`)).data.data,
    staleTime: Infinity,
  });
}
