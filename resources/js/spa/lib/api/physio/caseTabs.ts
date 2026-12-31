import { useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { CaseTabLayoutData } from '../generated/api';

/**
 * The case page's Customize layout: the tabs this therapist switched off, kept on their profile so the choice follows
 * them to every case and device (GET / PUT /api/physio/case-tabs, PhysioCaseTabsController). Every tab shows until
 * switched off; Overview always shows.
 */

export type CaseTabLayout = CaseTabLayoutData;

const text = (key: string): string => t(`physio.patients_case_detail_page.${key}`);

/** Read once per visit (only while `enabled`: the page has a case to show); a save writes its answer into the cache. */
export function useCaseTabLayout(enabled = true) {
  return useQuery({
    queryKey: queryKeys.physio.caseTabs,
    enabled,
    staleTime: Infinity,
    queryFn: async ({ signal }) => (await api.get<{ data: CaseTabLayout }>('/physio/case-tabs', { signal })).data.data,
  });
}

/** Saves the switched-off tabs; the answer (as stored) replaces the cache. */
export function useSaveCaseTabLayout() {
  const queryClient = useQueryClient();
  const mutation = useApiMutation<string[], CaseTabLayout>({
    mutationFn: async (hidden) => {
      const layout = (await api.put<{ data: CaseTabLayout }>('/physio/case-tabs', { hidden })).data.data;
      queryClient.setQueryData(queryKeys.physio.caseTabs, layout);
      return layout;
    },
    success: text('customize_layout_saved'),
    failure: text('customize_layout_failed'),
  });

  return mutation;
}
