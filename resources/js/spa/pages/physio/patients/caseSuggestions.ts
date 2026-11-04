import { useQuery } from '@tanstack/react-query';
import { api } from '../../../lib/api/client';
import { queryKeys } from '../../../lib/api/queryKeys';

type CaseSuggestions = { titles: string[]; causes: string[]; injury_types: string[] };

/** Type-ahead lists for the case form. They never change at runtime, so one fetch per session is enough. */
export function useCaseSuggestions(enabled: boolean): CaseSuggestions | undefined {
  const query = useQuery({
    queryKey: queryKeys.physio.caseSuggestions,
    enabled,
    staleTime: Infinity,
    queryFn: async () => (await api.get<{ data: CaseSuggestions }>('/physio/case-suggestions')).data.data,
  });

  return query.data;
}
